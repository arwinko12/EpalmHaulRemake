<?php
declare(strict_types=1);

final class WeighbridgeRepository
{
    private Database $db;
    private Notifier $notifier;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->notifier = new Notifier();
    }

    public function dashboard(): array
    {
        return [
            'waiting' => $this->scalar(
                "SELECT COUNT(*) AS n FROM deliveries dv
                 WHERE dv.actual_arrival IS NULL
                   AND dv.delivery_status <> 'cancelled'
                   AND NOT EXISTS (SELECT 1 FROM scale_tickets st WHERE st.delivery_id = dv.delivery_id AND st.status = 'sent')"
            ),
            'ready' => $this->scalar(
                "SELECT COUNT(*) AS n FROM deliveries dv
                 WHERE dv.actual_arrival IS NOT NULL
                   AND dv.delivery_status <> 'cancelled'
                   AND NOT EXISTS (SELECT 1 FROM scale_tickets st WHERE st.delivery_id = dv.delivery_id AND st.status = 'sent')"
            ),
            'sent_today' => $this->scalar("SELECT COUNT(*) AS n FROM scale_tickets WHERE status = 'sent' AND DATE(date_recorded) = CURDATE()"),
        ];
    }

    public function openDeliveries(): array
    {
        return $this->db->fetchAll(
            "SELECT dv.delivery_id, dv.schedule_id, dv.departure_time, dv.actual_arrival, dv.delivery_status, dv.net_weight_kg,
                    hs.hauling_date, hs.hauling_time, hs.harvest_date, hs.farm_location, hs.estimated_volume, hs.distance_to_mill,
                    f.farmer_id, f.fullname AS farmer_name, f.contact_no,
                    fm.farm_name,
                    d.fullname AS driver_name, t.plate_number, t.truck_type,
                    st.ticket_id, st.ticket_number, st.status AS ticket_status, st.date_harvested, st.grade_class,
                    st.gross_weight, st.tare_weight, st.net_weight, st.date_recorded,
                    enc.full_name AS weighed_by
             FROM deliveries dv
             JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN farms fm ON fm.farm_id = hs.farm_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             LEFT JOIN scale_tickets st ON st.delivery_id = dv.delivery_id
             LEFT JOIN users enc ON enc.user_id = st.encoded_by
             WHERE dv.delivery_status <> 'cancelled'
               AND (st.ticket_id IS NULL OR st.status <> 'sent')
             ORDER BY hs.hauling_date, hs.hauling_time"
        );
    }

    public function recordArrival(int $deliveryId): array
    {
        $this->db->begin();
        try {
            $row = $this->lockDelivery($deliveryId);
            if ($row['actual_arrival']) {
                throw new InvalidArgumentException('Arrival is already recorded for this delivery.');
            }
            if ($row['delivery_status'] === 'cancelled') {
                throw new InvalidArgumentException('A cancelled delivery cannot arrive.');
            }
            $status = in_array($row['delivery_status'], ['completed', 'arrived'], true) ? $row['delivery_status'] : 'arrived';
            $this->db->execute(
                'UPDATE deliveries SET actual_arrival = NOW(), arrival_recorded_by = ?, delivery_status = ? WHERE delivery_id = ?',
                'isi',
                [Auth::id(), $status, $deliveryId]
            );
            if ($status === 'arrived') {
                $this->db->execute(
                    "UPDATE hauling_schedules SET status = 'arrived' WHERE schedule_id = ? AND status IN ('scheduled','in_transit')",
                    'i',
                    [(int) $row['schedule_id']]
                );
            }
            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, ?, ?, ?)',
                'issi',
                [(int) $row['schedule_id'], $status, 'Weighbridge recorded truck arrival.', Auth::id()]
            );
            $this->notifier->send(
                (int) $row['farmer_user_id'],
                'delivery_update',
                'Your truck ' . $row['plate_number'] . ' has been logged at the mill.',
                'deliveries',
                $deliveryId
            );
            $this->notifier->send(
                (int) $row['driver_user_id'],
                'delivery_update',
                'Arrival for schedule #' . $row['schedule_id'] . ' was recorded at the weighbridge.',
                'deliveries',
                $deliveryId
            );
            $this->db->commit();
            return ['message' => 'Arrival recorded for ' . $row['plate_number'] . '.'];
        } catch (InvalidArgumentException $e) {
            $this->db->rollback();
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Arrival record failed: ' . $e->getMessage());
            throw new InvalidArgumentException('Arrival could not be recorded.');
        }
    }

    public function listTickets(): array
    {
        return $this->db->fetchAll(
            "SELECT st.ticket_id, st.delivery_id, st.farmer_id, st.ticket_number, st.date_time_registered, st.date_recorded,
                    st.date_harvested, st.grade_class, st.gross_weight, st.tare_weight, st.net_weight, st.distance, st.status,
                    f.fullname AS farmer_name, fm.farm_name, st.farm_location, st.plate_number, st.truck_type,
                    d.fullname AS driver_name, enc.full_name AS weighed_by,
                    dv.schedule_id, dv.delivery_status, dv.actual_arrival, dv.departure_time, dv.net_weight_kg,
                    hs.hauling_date, hs.hauling_time,
                    pc.ffb_price_per_kg, pc.gross_payment, pc.loyalty_bonus, pc.quality_bonus, pc.total_incentives,
                    pc.haulage_rate_per_ton_per_km, pc.delivery_tons, pc.haulage_deduction, pc.total_deductions, pc.net_payable
             FROM scale_tickets st
             JOIN farmers f ON f.farmer_id = st.farmer_id
             JOIN farms fm ON fm.farm_id = st.farm_id
             JOIN deliveries dv ON dv.delivery_id = st.delivery_id
             JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             LEFT JOIN users enc ON enc.user_id = st.encoded_by
             LEFT JOIN payment_computations pc ON pc.ticket_id = st.ticket_id
             ORDER BY st.ticket_id DESC"
        );
    }

    public function history(): array
    {
        return [
            'deliveries' => $this->db->fetchAll(
                "SELECT dv.delivery_id, dv.schedule_id, hs.hauling_date, hs.hauling_time, f.fullname AS farmer_name,
                        fm.farm_name, hs.farm_location, d.fullname AS driver_name,
                        t.plate_number, t.truck_type, dv.departure_time, dv.actual_arrival, dv.delivery_status, dv.net_weight_kg,
                        st.ticket_id, st.ticket_number, st.date_harvested, st.grade_class, st.gross_weight, st.tare_weight,
                        st.net_weight, st.date_recorded, st.status AS ticket_status, enc.full_name AS weighed_by
                 FROM deliveries dv
                 JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
                 JOIN farmers f ON f.farmer_id = hs.farmer_id
                 JOIN farms fm ON fm.farm_id = hs.farm_id
                 JOIN drivers d ON d.driver_id = hs.driver_id
                 JOIN trucks t ON t.truck_id = hs.truck_id
                 LEFT JOIN scale_tickets st ON st.delivery_id = dv.delivery_id
                 LEFT JOIN users enc ON enc.user_id = st.encoded_by
                 WHERE dv.delivery_status IN ('arrived','completed','cancelled')
                 ORDER BY dv.delivery_id DESC"
            ),
            'tickets' => $this->listTickets(),
        ];
    }

    public function nextTicketNumber(): array
    {
        return ['ticket_number' => $this->peekTicketNumber()];
    }

    public function preview(): array
    {
        $input = $this->ticketInput();
        $distance = $this->distanceForDelivery((int) ($_POST['delivery_id'] ?? 0), $input['distance']);
        return ['breakdown' => $this->calculate($input['gross'], $input['tare'], $input['grade'], $distance)];
    }

    public function saveTicket(): array
    {
        $input = $this->ticketInput();
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $deliveryId = (int) ($_POST['delivery_id'] ?? 0);

        $this->db->begin();
        try {
            if ($ticketId > 0) {
                $existing = $this->db->fetchOne(
                    'SELECT ticket_id, delivery_id, ticket_number, status FROM scale_tickets WHERE ticket_id = ? FOR UPDATE',
                    'i',
                    [$ticketId]
                );
                if (!$existing) {
                    throw new InvalidArgumentException('Scale ticket not found.');
                }
                if ($existing['status'] === 'sent') {
                    throw new InvalidArgumentException('A sent ticket cannot be changed.');
                }
                $deliveryId = (int) $existing['delivery_id'];
            }

            $delivery = $this->lockDelivery($deliveryId);
            if ($delivery['delivery_status'] === 'cancelled') {
                throw new InvalidArgumentException('A cancelled delivery cannot have a scale ticket.');
            }
            if (!$delivery['actual_arrival']) {
                throw new InvalidArgumentException('Record the truck arrival before creating the scale ticket.');
            }
            $input['distance'] = number_format((float) $delivery['distance_to_mill'], 2, '.', '');
            $breakdown = $this->paymentFor($input['gross'], $input['tare'], $input['grade'], $input['distance']);
            $status = $breakdown ? 'computed' : 'draft';

            if ($ticketId === 0) {
                $taken = $this->db->fetchOne('SELECT ticket_id FROM scale_tickets WHERE delivery_id = ?', 'i', [$deliveryId]);
                if ($taken) {
                    throw new InvalidArgumentException('This delivery already has a scale ticket.');
                }
                $created = $this->insertTicket($delivery, $input, $status);
                $ticketId = $created['ticket_id'];
                $number = $created['ticket_number'];
            } else {
                $number = (string) $existing['ticket_number'];
                $this->db->execute(
                    'UPDATE scale_tickets
                     SET date_harvested = ?, grade_class = ?, gross_weight = ?, tare_weight = ?,
                         status = ?, encoded_by = ?, date_recorded = NOW()
                     WHERE ticket_id = ?',
                    'ssddsii',
                    [$input['date_harvested'], $input['grade'], (float) $input['gross'], (float) $input['tare'], $status, Auth::id(), $ticketId]
                );
            }
            $this->db->execute(
                'UPDATE deliveries SET net_weight_kg = ? WHERE delivery_id = ?',
                'di',
                [(float) $input['net'], $deliveryId]
            );
            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, ?, ?, ?)',
                'issi',
                [
                    (int) $delivery['schedule_id'],
                    (string) $delivery['delivery_status'],
                    'Scale ticket ' . $number . ' recorded. Net weight ' . $input['net'] . ' kg.',
                    Auth::id(),
                ]
            );
            if ($breakdown) {
                $this->storePayment($ticketId, $breakdown);
            }
            $this->db->commit();
            $message = 'Scale ticket ' . $number . ' saved. Net weight is ' . $input['net'] . ' kg.';
            if ($breakdown) {
                $message .= ' Net payable is ' . $breakdown['net_payable'] . '.';
            } else {
                $message .= ' Payment will be computed after the admin saves the grade rates and haulage settings.';
            }
            return [
                'message' => $message,
                'breakdown' => $breakdown,
                'ticket_id' => $ticketId,
                'ticket_number' => $number,
                'net_weight' => $input['net'],
                'status' => $status,
            ];
        } catch (InvalidArgumentException $e) {
            $this->db->rollback();
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Scale ticket save failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The scale ticket could not be saved.');
        }
    }

    public function sendTicket(int $ticketId): array
    {
        $this->db->begin();
        try {
            $ticket = $this->db->fetchOne(
                'SELECT st.*, pc.gross_payment, pc.total_incentives, pc.total_deductions, pc.net_payable,
                        dv.schedule_id, hs.driver_id, hs.truck_id, hs.farm_id, u.user_id AS farmer_user_id, du.user_id AS driver_user_id
                 FROM scale_tickets st
                 JOIN payment_computations pc ON pc.ticket_id = st.ticket_id
                 JOIN deliveries dv ON dv.delivery_id = st.delivery_id
                 JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
                 JOIN farmers f ON f.farmer_id = st.farmer_id
                 JOIN users u ON u.user_id = f.user_id
                 JOIN drivers d ON d.driver_id = hs.driver_id
                 JOIN users du ON du.user_id = d.user_id
                 WHERE st.ticket_id = ? FOR UPDATE',
                'i',
                [$ticketId]
            );
            if (!$ticket) {
                throw new InvalidArgumentException('Save the ticket computation before sending it.');
            }
            if ($ticket['status'] === 'sent') {
                throw new InvalidArgumentException('This ticket was already sent.');
            }
            if ($ticket['status'] !== 'computed') {
                throw new InvalidArgumentException('Compute the payment before sending the ticket.');
            }
            if ((float) $ticket['gross_weight'] <= (float) $ticket['tare_weight'] || (float) $ticket['net_weight'] <= 0) {
                throw new InvalidArgumentException('This scale ticket is incomplete, so the delivery cannot be completed.');
            }

            $this->db->execute("UPDATE scale_tickets SET status = 'sent' WHERE ticket_id = ?", 'i', [$ticketId]);
            $this->db->execute(
                "UPDATE deliveries SET delivery_status = 'completed' WHERE delivery_id = ?",
                'i',
                [(int) $ticket['delivery_id']]
            );
            $this->db->execute(
                "UPDATE hauling_schedules SET status = 'completed' WHERE schedule_id = ?",
                'i',
                [(int) $ticket['schedule_id']]
            );
            $this->db->execute(
                "UPDATE hauling_requests hr
                 JOIN hauling_schedules hs ON hs.request_id = hr.request_id
                 SET hr.status = 'completed'
                 WHERE hs.schedule_id = ?",
                'i',
                [(int) $ticket['schedule_id']]
            );
            $this->finishAssignment((int) $ticket['schedule_id'], (int) $ticket['driver_id'], (int) $ticket['truck_id']);
            $this->advanceHarvest((int) $ticket['farmer_id'], (int) $ticket['farm_id'], (string) $ticket['date_harvested'], (int) $ticket['schedule_id'], (int) $ticket['farmer_user_id']);
            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, \'completed\', ?, ?)',
                'isi',
                [(int) $ticket['schedule_id'], 'Scale ticket ' . $ticket['ticket_number'] . ' sent. Net payable ' . $ticket['net_payable'] . '.', Auth::id()]
            );

            $this->notifier->send(
                (int) $ticket['farmer_user_id'],
                'scale_ticket',
                'Scale ticket ' . $ticket['ticket_number'] . ' is complete. Net weight ' . $ticket['net_weight']
                . ' kg. Gross payment ' . $ticket['gross_payment'] . '. Incentives ' . $ticket['total_incentives']
                . '. Deductions ' . $ticket['total_deductions'] . '. Net payable ' . $ticket['net_payable'] . '.',
                'scale_tickets',
                $ticketId
            );
            $this->notifier->send(
                (int) $ticket['driver_user_id'],
                'delivery_update',
                'Schedule #' . $ticket['schedule_id'] . ' is complete after scale ticket ' . $ticket['ticket_number'] . '.',
                'hauling_schedules',
                (int) $ticket['schedule_id']
            );
            $this->db->commit();
            return ['message' => 'Ticket ' . $ticket['ticket_number'] . ' was sent to the farmer. Net payable is ' . $ticket['net_payable'] . '.'];
        } catch (InvalidArgumentException $e) {
            $this->db->rollback();
            throw $e;
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Send ticket failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The ticket could not be sent.');
        }
    }

    public function listNotifications(): array
    {
        return $this->db->fetchAll(
            'SELECT notification_id, notif_type, message, status, created_at FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 200',
            'i',
            [Auth::id()]
        );
    }

    public function markNotification(int $id): array
    {
        $this->db->execute("UPDATE notifications SET status = 'read' WHERE notification_id = ? AND user_id = ?", 'ii', [$id, Auth::id()]);
        return ['message' => 'Notification marked as read.', 'unread' => Notifier::unreadCount(Auth::id())];
    }

    public function markAllRead(): array
    {
        $this->db->execute("UPDATE notifications SET status = 'read' WHERE user_id = ? AND status = 'unread'", 'i', [Auth::id()]);
        return ['message' => 'All notifications are marked as read.', 'unread' => 0];
    }

    private function ticketInput(): array
    {
        unset($_POST['net_weight']);
        $gross = valid_decimal(post_string('gross_weight', 20), 'Gross weight', 0.01);
        $tare = valid_decimal(post_string('tare_weight', 20), 'Tare weight', 0.01);
        if ($this->cents($gross) > 9999999999 || $this->cents($tare) > 9999999999) {
            throw new InvalidArgumentException('Weight must be 99,999,999.99 kg or less.');
        }
        if ($this->cents($tare) >= $this->cents($gross)) {
            throw new InvalidArgumentException('Tare weight must be less than gross weight.');
        }
        $net = $this->netWeight($gross, $tare);
        $grade = enum_value(post_string('grade_class', 1), ['A', 'B', 'C'], 'grade');
        $harvest = valid_date(post_string('date_harvested', 10));
        $distanceRaw = trim((string) ($_POST['distance'] ?? ''));
        $distance = $distanceRaw === '' ? '0.00' : valid_decimal($distanceRaw, 'Distance');
        require_fields(['date_harvested', 'grade_class', 'gross_weight', 'tare_weight']);
        return [
            'gross' => $gross,
            'tare' => $tare,
            'net' => $net,
            'grade' => $grade,
            'date_harvested' => $harvest,
            'distance' => $distance,
        ];
    }

    private function calculate(string $gross, string $tare, string $grade, string $distance): array
    {
        $rate = $this->db->fetchOne('SELECT price_per_kg, quality_bonus FROM grade_rates WHERE grade_class = ?', 's', [$grade]);
        $loyalty = $this->db->setting('loyalty_bonus');
        $haulageRate = $this->db->setting('haulage_rate_per_ton_per_km');
        if (!$rate || $loyalty === null || $haulageRate === null || $loyalty === '' || $haulageRate === '') {
            throw new InvalidArgumentException('Ask the admin to save FFB prices, the loyalty bonus, and the haulage rate before computing a ticket.');
        }
        $net = (float) $this->netWeight($gross, $tare);
        $tons = $net / 1000;
        $grossPay = $net * (float) $rate['price_per_kg'];
        $loyaltyAmount = (float) $loyalty;
        $quality = (float) $rate['quality_bonus'];
        $incentives = $loyaltyAmount + $quality;
        $haulage = $tons * (float) $distance * (float) $haulageRate;
        $netPayable = $grossPay + $incentives - $haulage;
        return [
            'net_weight' => $this->money($net),
            'ffb_price_per_kg' => $this->money((float) $rate['price_per_kg']),
            'gross_payment' => $this->money($grossPay),
            'loyalty_bonus' => $this->money($loyaltyAmount),
            'quality_bonus' => $this->money($quality),
            'total_incentives' => $this->money($incentives),
            'haulage_rate_per_ton_per_km' => $this->money((float) $haulageRate),
            'delivery_tons' => number_format($tons, 3, '.', ''),
            'distance_km' => $this->money((float) $distance),
            'haulage_deduction' => $this->money($haulage),
            'total_deductions' => $this->money($haulage),
            'net_payable' => $this->money($netPayable),
        ];
    }

    private function storePayment(int $ticketId, array $pay): void
    {
        $this->db->execute(
            'INSERT INTO payment_computations
             (ticket_id, ffb_price_per_kg, gross_payment, loyalty_bonus, quality_bonus, total_incentives,
              haulage_rate_per_ton_per_km, delivery_tons, distance_km, haulage_deduction, total_deductions, net_payable, computed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
              ffb_price_per_kg = VALUES(ffb_price_per_kg), gross_payment = VALUES(gross_payment),
              loyalty_bonus = VALUES(loyalty_bonus), quality_bonus = VALUES(quality_bonus),
              total_incentives = VALUES(total_incentives), haulage_rate_per_ton_per_km = VALUES(haulage_rate_per_ton_per_km),
              delivery_tons = VALUES(delivery_tons), distance_km = VALUES(distance_km),
              haulage_deduction = VALUES(haulage_deduction), total_deductions = VALUES(total_deductions),
              net_payable = VALUES(net_payable), computed_by = VALUES(computed_by), computed_at = CURRENT_TIMESTAMP',
            'i' . str_repeat('s', 11) . 'i',
            [
                $ticketId,
                $pay['ffb_price_per_kg'],
                $pay['gross_payment'],
                $pay['loyalty_bonus'],
                $pay['quality_bonus'],
                $pay['total_incentives'],
                $pay['haulage_rate_per_ton_per_km'],
                $pay['delivery_tons'],
                $pay['distance_km'],
                $pay['haulage_deduction'],
                $pay['total_deductions'],
                $pay['net_payable'],
                Auth::id(),
            ]
        );
    }

    private function finishAssignment(int $scheduleId, int $driverId, int $truckId): void
    {
        $driverRow = $this->db->fetchOne(
            'SELECT assignment_status FROM driver_schedules WHERE schedule_id = ?',
            'i',
            [$scheduleId]
        );
        if ($driverRow && $driverRow['assignment_status'] !== 'completed') {
            $this->db->execute(
                "UPDATE driver_schedules SET assignment_status = 'completed', assignment_status_date = CURDATE() WHERE schedule_id = ?",
                'i',
                [$scheduleId]
            );
            $this->db->execute('UPDATE drivers SET total_monthly_trips = total_monthly_trips + 1 WHERE driver_id = ?', 'i', [$driverId]);
        }
        $truckRow = $this->db->fetchOne('SELECT assignment_status FROM truck_schedules WHERE schedule_id = ?', 'i', [$scheduleId]);
        if ($truckRow && $truckRow['assignment_status'] !== 'completed') {
            $this->db->execute(
                "UPDATE truck_schedules SET assignment_status = 'completed', assignment_status_date = CURDATE() WHERE schedule_id = ?",
                'i',
                [$scheduleId]
            );
            $this->db->execute('UPDATE trucks SET total_trips = total_trips + 1 WHERE truck_id = ?', 'i', [$truckId]);
        }
        $this->release('drivers', 'driver_id', $driverId);
        $this->release('trucks', 'truck_id', $truckId);
    }

    private function release(string $table, string $column, int $id): void
    {
        if (!in_array($table, ['drivers', 'trucks'], true) || !in_array($column, ['driver_id', 'truck_id'], true)) {
            return;
        }
        $open = $this->db->fetchOne(
            "SELECT schedule_id FROM hauling_schedules WHERE {$column} = ? AND status IN ('scheduled','in_transit','arrived','delivered') LIMIT 1",
            'i',
            [$id]
        );
        if ($open) {
            return;
        }
        $available = $table === 'drivers' ? 'available' : 'available';
        $assigned = 'assigned';
        $this->db->execute(
            "UPDATE {$table} SET availability_status = '{$available}' WHERE {$column} = ? AND availability_status = '{$assigned}'",
            'i',
            [$id]
        );
    }

    private function advanceHarvest(int $farmerId, int $farmId, string $harvestDate, int $scheduleId, int $farmerUserId): void
    {
        $days = (int) ($this->db->setting('harvest_cycle_days', '20') ?? '20');
        if ($days < 1 || $days > 60) {
            $days = 20;
        }
        $farm = $this->db->fetchOne(
            'SELECT farm_name FROM farms WHERE farm_id = ? AND farmer_id = ?',
            'ii',
            [$farmId, $farmerId]
        );
        if (!$farm) {
            throw new InvalidArgumentException('The farm for this delivery could not be found.');
        }
        $next = (new DateTime($harvestDate))->modify('+' . $days . ' days')->format('Y-m-d');
        $this->db->execute('UPDATE farms SET last_harvest_date = ? WHERE farm_id = ? AND farmer_id = ?', 'sii', [$harvestDate, $farmId, $farmerId]);
        $this->db->execute(
            'INSERT INTO harvest_cycles (farmer_id, farm_id, schedule_id, last_harvest_date, next_harvest_date, cycle_days) VALUES (?, ?, ?, ?, ?, ?)',
            'iiissi',
            [$farmerId, $farmId, $scheduleId, $harvestDate, $next, $days]
        );
        $this->notifier->send(
            $farmerUserId,
            'next_harvest',
            'Harvest on ' . $harvestDate . ' is recorded for ' . $farm['farm_name'] . '. The next harvest date is ' . $next . ' (' . $days . ' days).',
            'harvest_cycles',
            $scheduleId
        );
    }

    private function lockDelivery(int $deliveryId): array
    {
        $row = $this->db->fetchOne(
            'SELECT dv.*, hs.farmer_id, hs.farm_id, hs.farm_location, hs.distance_to_mill, hs.schedule_id,
                    t.plate_number, t.truck_type, fu.user_id AS farmer_user_id, du.user_id AS driver_user_id
             FROM deliveries dv
             JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN users fu ON fu.user_id = f.user_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN users du ON du.user_id = d.user_id
             WHERE dv.delivery_id = ? FOR UPDATE',
            'i',
            [$deliveryId]
        );
        if (!$row) {
            throw new InvalidArgumentException('Delivery not found.');
        }
        return $row;
    }

    private function paymentFor(string $gross, string $tare, string $grade, string $distance): ?array
    {
        try {
            return $this->calculate($gross, $tare, $grade, $distance);
        } catch (InvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'Ask the admin')) {
                return null;
            }
            throw $e;
        }
    }

    private function insertTicket(array $delivery, array $input, string $status): array
    {
        $deliveryId = (int) $delivery['delivery_id'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = $this->peekTicketNumber();
            try {
                $this->db->execute(
                    'INSERT INTO scale_tickets
                     (delivery_id, farmer_id, farm_id, ticket_number, plate_number, truck_type, farm_location, date_harvested,
                      grade_class, gross_weight, tare_weight, distance, status, encoded_by, date_recorded)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                    'iiissssssdddsi',
                    [
                        $deliveryId,
                        (int) $delivery['farmer_id'],
                        (int) $delivery['farm_id'],
                        $number,
                        $delivery['plate_number'],
                        $delivery['truck_type'],
                        $delivery['farm_location'],
                        $input['date_harvested'],
                        $input['grade'],
                        (float) $input['gross'],
                        (float) $input['tare'],
                        (float) $input['distance'],
                        $status,
                        Auth::id(),
                    ]
                );
                return ['ticket_id' => $this->db->lastId(), 'ticket_number' => $number];
            } catch (mysqli_sql_exception $e) {
                $duplicateNumber = (int) $e->getCode() === 1062 && str_contains($e->getMessage(), 'ticket_number');
                if (!$duplicateNumber) {
                    throw $e;
                }
            }
        }
        throw new InvalidArgumentException('A ticket number could not be reserved. Try again.');
    }

    private function peekTicketNumber(): string
    {
        $row = $this->db->fetchOne(
            "SELECT ticket_number
             FROM scale_tickets
             WHERE ticket_number REGEXP '^KPII-[0-9]+$'
             ORDER BY CAST(SUBSTRING(ticket_number, 6) AS UNSIGNED) DESC
             LIMIT 1"
        );
        $next = 1001;
        if ($row && preg_match('/^KPII-(\d+)$/', (string) $row['ticket_number'], $matches)) {
            $next = (int) $matches[1] + 1;
        }
        return 'KPII-' . $next;
    }

    private function distanceForDelivery(int $deliveryId, string $fallback): string
    {
        if ($deliveryId < 1) {
            return $fallback;
        }
        $delivery = $this->db->fetchOne(
            'SELECT hs.distance_to_mill
             FROM deliveries dv
             JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
             WHERE dv.delivery_id = ?',
            'i',
            [$deliveryId]
        );
        if (!$delivery) {
            throw new InvalidArgumentException('Delivery not found.');
        }
        return number_format((float) $delivery['distance_to_mill'], 2, '.', '');
    }

    private function netWeight(string $gross, string $tare): string
    {
        $netCents = $this->cents($gross) - $this->cents($tare);
        if ($netCents <= 0) {
            throw new InvalidArgumentException('Net weight must be greater than zero.');
        }
        return number_format($netCents / 100, 2, '.', '');
    }

    private function cents(string $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function scalar(string $sql): int
    {
        $row = $this->db->fetchOne($sql);
        return (int) ($row['n'] ?? 0);
    }
}
