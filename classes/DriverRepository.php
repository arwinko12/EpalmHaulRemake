<?php
declare(strict_types=1);

final class DriverRepository
{
    private const NEXT_STATUS = [
        'scheduled' => 'in_transit',
        'in_transit' => 'arrived',
        'arrived' => 'completed',
    ];

    private Database $db;
    private Notifier $notifier;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->notifier = new Notifier();
    }

    public function dashboard(): array
    {
        $driver = $this->driver();
        $id = (int) $driver['driver_id'];
        $next = $this->db->fetchOne(
            "SELECT hs.schedule_id, hs.hauling_date, hs.hauling_time, hs.farm_location, hs.status,
                    f.fullname AS farmer_name, t.plate_number
             FROM hauling_schedules hs
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             WHERE hs.driver_id = ? AND hs.status IN ('scheduled','in_transit','arrived')
             ORDER BY hs.hauling_date, hs.hauling_time
             LIMIT 1",
            'i',
            [$id]
        );
        return [
            'driver' => $driver,
            'next' => $next,
            'counts' => [
                'open' => $this->count("SELECT COUNT(*) AS n FROM hauling_schedules WHERE driver_id = ? AND status IN ('scheduled','in_transit','arrived')", $id),
                'today' => $this->count("SELECT COUNT(*) AS n FROM hauling_schedules WHERE driver_id = ? AND hauling_date = CURDATE() AND status <> 'cancelled'", $id),
                'completed_month' => $this->count("SELECT COUNT(*) AS n FROM hauling_schedules WHERE driver_id = ? AND status = 'completed' AND YEAR(hauling_date) = YEAR(CURDATE()) AND MONTH(hauling_date) = MONTH(CURDATE())", $id),
                'unread' => Notifier::unreadCount(Auth::id()),
            ],
        ];
    }

    public function assignments(): array
    {
        return $this->trips("hs.status IN ('scheduled','in_transit','arrived')");
    }

    public function history(): array
    {
        return $this->trips("hs.status IN ('completed','cancelled')");
    }

    public function updateStatus(int $scheduleId, string $status, string $remarks): array
    {
        $status = enum_value($status, ['scheduled', 'in_transit', 'arrived', 'completed'], 'delivery status');
        $remarks = trim($remarks);
        if (mb_strlen($remarks) > 255) {
            throw new InvalidArgumentException('Remarks are too long.');
        }

        $this->db->begin();
        try {
            $driver = $this->driver(true);
            $trip = $this->db->fetchOne(
                'SELECT hs.*, f.fullname AS farmer_name, u.user_id AS farmer_user_id, dv.delivery_id
                 FROM hauling_schedules hs
                 JOIN farmers f ON f.farmer_id = hs.farmer_id
                 JOIN users u ON u.user_id = f.user_id
                 JOIN deliveries dv ON dv.schedule_id = hs.schedule_id
                 WHERE hs.schedule_id = ? AND hs.driver_id = ?
                 FOR UPDATE',
                'ii',
                [$scheduleId, (int) $driver['driver_id']]
            );
            if (!$trip) {
                throw new InvalidArgumentException('That assignment is not yours.');
            }
            $expected = self::NEXT_STATUS[$trip['status']] ?? null;
            if ($expected !== $status) {
                throw new InvalidArgumentException('Move the trip from ' . status_label($trip['status']) . ' to the next status.');
            }

            $this->db->execute(
                'UPDATE hauling_schedules SET status = ? WHERE schedule_id = ?',
                'si',
                [$status, $scheduleId]
            );
            if ($status === 'in_transit') {
                $this->db->execute(
                    "UPDATE deliveries SET delivery_status = 'in_transit', departure_time = IFNULL(departure_time, NOW()), driver_remarks = NULLIF(?, '') WHERE schedule_id = ?",
                    'si',
                    [$remarks, $scheduleId]
                );
            } else {
                $this->db->execute(
                    'UPDATE deliveries SET delivery_status = ?, driver_remarks = NULLIF(?, \'\') WHERE schedule_id = ?',
                    'ssi',
                    [$status, $remarks, $scheduleId]
                );
            }
            $note = $remarks !== '' ? $remarks : 'Driver updated the trip to ' . status_label($status) . '.';
            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, ?, ?, ?)',
                'issi',
                [$scheduleId, $status, $note, Auth::id()]
            );

            if ($status === 'completed') {
                $ticket = $this->db->fetchOne(
                    'SELECT st.net_weight, st.gross_weight, st.tare_weight, st.status
                     FROM scale_tickets st
                     JOIN deliveries dv ON dv.delivery_id = st.delivery_id
                     WHERE dv.schedule_id = ?',
                    'i',
                    [$scheduleId]
                );
                if (
                    !$ticket
                    || !in_array($ticket['status'], ['computed', 'sent'], true)
                    || (float) $ticket['gross_weight'] <= (float) $ticket['tare_weight']
                    || (float) $ticket['net_weight'] <= 0
                ) {
                    throw new InvalidArgumentException('A valid scale ticket is required before this delivery can be completed.');
                }
                $this->db->execute(
                    "UPDATE driver_schedules SET assignment_status = 'completed', assignment_status_date = CURDATE() WHERE schedule_id = ?",
                    'i',
                    [$scheduleId]
                );
                $this->db->execute(
                    'UPDATE drivers SET total_monthly_trips = total_monthly_trips + 1 WHERE driver_id = ?',
                    'i',
                    [(int) $driver['driver_id']]
                );
                $this->releaseDriver((int) $driver['driver_id']);
            }

            $when = $trip['hauling_date'] . ' ' . substr((string) $trip['hauling_time'], 0, 5);
            $this->notifier->send(
                (int) $trip['farmer_user_id'],
                'delivery_update',
                'Trip #' . $scheduleId . ' on ' . $when . ' is now ' . status_label($status) . '.',
                'hauling_schedules',
                $scheduleId
            );
            if ($status === 'arrived') {
                $this->notifier->notifyRole(
                    'weighbridge',
                    'delivery_update',
                    'Truck for ' . $trip['farmer_name'] . ' was marked arrived by the driver. Record the scale arrival for schedule #' . $scheduleId . '.',
                    'hauling_schedules',
                    $scheduleId
                );
            }

            $this->db->commit();
            return ['message' => 'Trip #' . $scheduleId . ' is now ' . status_label($status) . '.'];
        } catch (InvalidArgumentException $e) {
            $this->db->rollback();
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Driver status update failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The delivery status could not be updated.');
        }
    }

    public function listNotifications(): array
    {
        return $this->db->fetchAll(
            'SELECT notification_id, notif_type, message, status, created_at
             FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 200',
            'i',
            [Auth::id()]
        );
    }

    public function markNotification(int $id): array
    {
        $this->db->execute(
            "UPDATE notifications SET status = 'read' WHERE notification_id = ? AND user_id = ?",
            'ii',
            [$id, Auth::id()]
        );
        return ['message' => 'Notification marked as read.', 'unread' => Notifier::unreadCount(Auth::id())];
    }

    public function markAllRead(): array
    {
        $this->db->execute(
            "UPDATE notifications SET status = 'read' WHERE user_id = ? AND status = 'unread'",
            'i',
            [Auth::id()]
        );
        return ['message' => 'All notifications are marked as read.', 'unread' => 0];
    }

    private function trips(string $where): array
    {
        $driver = $this->driver();
        return $this->db->fetchAll(
            "SELECT hs.schedule_id, hs.hauling_date, hs.hauling_time, hs.harvest_date, hs.farm_location,
                    hs.estimated_volume, hs.distance_to_mill, hs.delivery_instructions, hs.status,
                    f.fullname AS farmer_name, f.contact_no AS farmer_contact,
                    t.plate_number, t.truck_type, t.capacity_tons,
                    dv.departure_time, dv.actual_arrival, dv.delivery_status
             FROM hauling_schedules hs
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             JOIN deliveries dv ON dv.schedule_id = hs.schedule_id
             WHERE hs.driver_id = ? AND {$where}
             ORDER BY hs.hauling_date DESC, hs.hauling_time DESC",
            'i',
            [(int) $driver['driver_id']]
        );
    }

    private function driver(bool $lock = false): array
    {
        $sql = "SELECT d.driver_id, d.fullname, d.contact_no, d.availability_status, d.total_monthly_trips, u.account_status
                FROM drivers d
                JOIN users u ON u.user_id = d.user_id
                WHERE d.user_id = ? AND u.role = 'driver'";
        if ($lock) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetchOne($sql, 'i', [Auth::id()]);
        if (!$row) {
            throw new InvalidArgumentException('Driver profile not found.');
        }
        return $row;
    }

    private function releaseDriver(int $driverId): void
    {
        $open = $this->db->fetchOne(
            "SELECT schedule_id FROM hauling_schedules
             WHERE driver_id = ? AND status IN ('scheduled','in_transit','arrived','delivered') LIMIT 1",
            'i',
            [$driverId]
        );
        if (!$open) {
            $this->db->execute(
                "UPDATE drivers SET availability_status = 'available' WHERE driver_id = ? AND availability_status = 'assigned'",
                'i',
                [$driverId]
            );
        }
    }

    private function count(string $sql, int $driverId): int
    {
        $row = $this->db->fetchOne($sql, 'i', [$driverId]);
        return (int) ($row['n'] ?? 0);
    }
}
