<?php
declare(strict_types=1);

final class AssignmentException extends RuntimeException
{
}

final class Scheduler
{
    private Database $db;
    private Notifier $notifier;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->notifier = new Notifier();
    }

    public function approve(int $requestId, int $adminId): array
    {
        $this->db->begin();
        try {
            $request = $this->lockRequest($requestId);
            if ($request['status'] !== 'pending') {
                throw new AssignmentException('Only a pending request can be approved.');
            }
            if ($this->db->fetchOne('SELECT schedule_id FROM hauling_schedules WHERE request_id = ?', 'i', [$requestId])) {
                throw new AssignmentException('This request already has a schedule.');
            }

            $farmer = $this->db->fetchOne(
                "SELECT f.*, u.user_id AS account_id, u.account_status
                 FROM farmers f
                 JOIN users u ON u.user_id = f.user_id
                 WHERE f.farmer_id = ? FOR UPDATE",
                'i',
                [(int) $request['farmer_id']]
            );
            if (!$farmer || $farmer['account_status'] !== 'active' || $farmer['status'] !== 'active') {
                throw new AssignmentException('The farmer account must be active before a schedule can be created.');
            }

            $farm = $this->db->fetchOne(
                'SELECT farm_id, farm_name, last_harvest_date, status FROM farms WHERE farm_id = ? AND farmer_id = ? FOR UPDATE',
                'ii',
                [(int) $request['farm_id'], (int) $request['farmer_id']]
            );
            if (!$farm || $farm['status'] !== 'active') {
                throw new AssignmentException('The farm on this request must be active before a schedule can be created.');
            }

            $cycleDays = $this->cycleDays();
            $plan = $this->planDates($farm['last_harvest_date'], $request['preferred_date'], $cycleDays);
            $plan['farmer_message'] = $farm['farm_name'] . ': ' . $plan['farmer_message'];
            $time = valid_time(substr((string) $request['preferred_time'], 0, 8));
            $tons = (string) $request['estimated_ffb_weight'];
            $truckType = (string) $request['requested_truck_type'];

            $driver = $this->pickDriver($plan['hauling_date'], $time);
            $truck = $this->pickTruck($plan['hauling_date'], $time, $tons, $truckType);

            $note = (string) ($plan['note'] ?? '');
            $instructions = trim((string) ($request['notes'] ?? ''));
            if ($instructions === '') {
                $instructions = 'Collect the fresh fruit bunches and deliver them to the KPII mill.';
            }

            $this->db->execute(
                'INSERT INTO hauling_schedules
                 (request_id, farmer_id, farm_id, driver_id, truck_id, approval_date, harvest_date, hauling_date, hauling_time,
                  farm_location, estimated_volume, distance_to_mill, delivery_instructions, status, conflict_remarks, assigned_by)
                 VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, \'scheduled\', ?, ?)',
                'iiiiissssssssi',
                [
                    $requestId,
                    (int) $request['farmer_id'],
                    (int) $farm['farm_id'],
                    (int) $driver['driver_id'],
                    (int) $truck['truck_id'],
                    $plan['harvest_date'],
                    $plan['hauling_date'],
                    $time,
                    $request['farm_location'],
                    $tons,
                    (string) $request['distance_to_mill'],
                    $instructions,
                    $note,
                    $adminId,
                ]
            );
            $scheduleId = $this->db->lastId();

            $this->db->execute(
                'INSERT INTO driver_schedules (driver_id, schedule_id, assignment_status, assignment_status_date, trip_date)
                 VALUES (?, ?, \'assigned\', CURDATE(), ?)',
                'iis',
                [(int) $driver['driver_id'], $scheduleId, $plan['hauling_date']]
            );
            $this->db->execute(
                'INSERT INTO truck_schedules (truck_id, schedule_id, assignment_status, assignment_status_date, trip_date)
                 VALUES (?, ?, \'assigned\', CURDATE(), ?)',
                'iis',
                [(int) $truck['truck_id'], $scheduleId, $plan['hauling_date']]
            );
            $this->db->execute(
                'INSERT INTO deliveries (schedule_id, delivery_status) VALUES (?, \'scheduled\')',
                'i',
                [$scheduleId]
            );
            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, \'scheduled\', ?, ?)',
                'isi',
                [$scheduleId, 'Hauling schedule created and resources assigned.', $adminId]
            );
            $this->db->execute(
                'INSERT INTO harvest_cycles (farmer_id, farm_id, schedule_id, last_harvest_date, next_harvest_date, cycle_days)
                 VALUES (?, ?, ?, NULLIF(?, \'\'), ?, ?)',
                'iiissi',
                [
                    (int) $request['farmer_id'],
                    (int) $farm['farm_id'],
                    $scheduleId,
                    (string) ($farm['last_harvest_date'] ?? ''),
                    $plan['hauling_date'],
                    $cycleDays,
                ]
            );
            $this->db->execute(
                "UPDATE hauling_requests
                 SET status = 'scheduled', reviewed_by = ?, review_remarks = ?
                 WHERE request_id = ?",
                'isi',
                [$adminId, 'Approved and scheduled automatically.', $requestId]
            );
            $this->db->execute(
                "UPDATE drivers SET availability_status = 'assigned' WHERE driver_id = ?",
                'i',
                [(int) $driver['driver_id']]
            );
            $this->db->execute(
                "UPDATE trucks SET availability_status = 'assigned' WHERE truck_id = ?",
                'i',
                [(int) $truck['truck_id']]
            );

            $when = $plan['hauling_date'] . ' ' . substr($time, 0, 5);
            $this->notifier->send(
                (int) $farmer['account_id'],
                'hauling_schedule',
                'Your hauling request was approved. Harvest and hauling are scheduled on ' . $when
                . '. Driver: ' . $driver['fullname'] . '. Truck: ' . $truck['plate_number'] . ' (' . $truck['truck_type'] . ').',
                'hauling_schedules',
                $scheduleId
            );
            $this->notifier->send(
                (int) $farmer['account_id'],
                'next_harvest',
                $plan['farmer_message'],
                'harvest_cycles',
                $scheduleId
            );
            $this->notifier->send(
                (int) $driver['user_id'],
                'hauling_schedule',
                'New hauling assignment on ' . $when . ' for ' . $farmer['fullname']
                . ' at ' . $request['farm_location'] . '. Truck: ' . $truck['plate_number'] . '.',
                'hauling_schedules',
                $scheduleId
            );

            $this->db->commit();

            return [
                'success' => true,
                'message' => 'Schedule #' . $scheduleId . ' created for ' . $when
                    . '. Driver ' . $driver['fullname'] . ', truck ' . $truck['plate_number']
                    . ' (' . $truck['capacity_tons'] . ' t).',
                'schedule_id' => $scheduleId,
            ];
        } catch (AssignmentException $e) {
            $this->db->rollback();
            $this->notifier->send($adminId, 'schedule_conflict', $e->getMessage(), 'hauling_requests', $requestId);
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Schedule approval failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The schedule could not be saved. Nothing was assigned.'];
        }
    }

    public function reject(int $requestId, int $adminId, string $remarks): array
    {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw new InvalidArgumentException('A reason is required to reject a request.');
        }
        if (mb_strlen($remarks) > 255) {
            throw new InvalidArgumentException('The rejection reason is too long.');
        }

        $this->db->begin();
        try {
            $request = $this->lockRequest($requestId);
            if ($request['status'] !== 'pending') {
                throw new AssignmentException('Only a pending request can be rejected.');
            }
            $farmer = $this->db->fetchOne(
                'SELECT f.fullname, u.user_id FROM farmers f JOIN users u ON u.user_id = f.user_id WHERE f.farmer_id = ?',
                'i',
                [(int) $request['farmer_id']]
            );
            $this->db->execute(
                "UPDATE hauling_requests SET status = 'rejected', reviewed_by = ?, review_remarks = ? WHERE request_id = ?",
                'isi',
                [$adminId, $remarks, $requestId]
            );
            if ($farmer) {
                $this->notifier->send(
                    (int) $farmer['user_id'],
                    'hauling_schedule',
                    'Your hauling request for ' . $request['preferred_date'] . ' was rejected. Reason: ' . $remarks,
                    'hauling_requests',
                    $requestId
                );
            }
            $this->db->commit();
            return ['success' => true, 'message' => 'The hauling request was rejected.'];
        } catch (AssignmentException $e) {
            $this->db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Request rejection failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The request could not be rejected.'];
        }
    }

    public function reassign(int $scheduleId, int $driverId, int $truckId, int $adminId): array
    {
        $this->db->begin();
        try {
            $schedule = $this->db->fetchOne(
                'SELECT hs.*, hr.requested_truck_type
                 FROM hauling_schedules hs
                 JOIN hauling_requests hr ON hr.request_id = hs.request_id
                 WHERE hs.schedule_id = ? FOR UPDATE',
                'i',
                [$scheduleId]
            );
            if (!$schedule) {
                throw new AssignmentException('Schedule not found.');
            }
            if (!in_array($schedule['status'], ['scheduled', 'in_transit'], true)) {
                throw new AssignmentException('Only a scheduled or in-transit haul can be reassigned.');
            }

            $driver = $this->assertDriverFree($driverId, $schedule['hauling_date'], substr((string) $schedule['hauling_time'], 0, 8), $scheduleId);
            $truck = $this->assertTruckFree(
                $truckId,
                $schedule['hauling_date'],
                substr((string) $schedule['hauling_time'], 0, 8),
                (string) $schedule['estimated_volume'],
                $scheduleId
            );

            $oldDriver = (int) $schedule['driver_id'];
            $oldTruck = (int) $schedule['truck_id'];
            $typeNote = strcasecmp((string) $truck['truck_type'], (string) $schedule['requested_truck_type']) === 0
                ? ''
                : 'Manual assignment uses truck type ' . $truck['truck_type'] . ' instead of requested ' . $schedule['requested_truck_type'] . '.';

            $this->db->execute(
                'UPDATE hauling_schedules SET driver_id = ?, truck_id = ?, conflict_remarks = ?, assigned_by = ? WHERE schedule_id = ?',
                'iisii',
                [$driverId, $truckId, $typeNote, $adminId, $scheduleId]
            );
            $this->db->execute(
                "UPDATE driver_schedules SET driver_id = ?, assignment_status = 'assigned', assignment_status_date = CURDATE(), trip_date = ? WHERE schedule_id = ?",
                'isi',
                [$driverId, $schedule['hauling_date'], $scheduleId]
            );
            $this->db->execute(
                "UPDATE truck_schedules SET truck_id = ?, assignment_status = 'assigned', assignment_status_date = CURDATE(), trip_date = ? WHERE schedule_id = ?",
                'isi',
                [$truckId, $schedule['hauling_date'], $scheduleId]
            );
            $this->markAssignedDriver($driverId);
            $this->markAssignedTruck($truckId);
            $this->releaseDriver($oldDriver);
            $this->releaseTruck($oldTruck);

            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, ?, ?, ?)',
                'issi',
                [$scheduleId, $schedule['status'], 'Driver and truck assignment updated.', $adminId]
            );

            $farmerUser = $this->db->fetchOne(
                'SELECT u.user_id, f.fullname FROM farmers f JOIN users u ON u.user_id = f.user_id WHERE f.farmer_id = ?',
                'i',
                [(int) $schedule['farmer_id']]
            );
            $when = $schedule['hauling_date'] . ' ' . substr((string) $schedule['hauling_time'], 0, 5);
            if ($farmerUser) {
                $this->notifier->send(
                    (int) $farmerUser['user_id'],
                    'hauling_schedule',
                    'Schedule #' . $scheduleId . ' on ' . $when . ' now uses driver ' . $driver['fullname']
                    . ' and truck ' . $truck['plate_number'] . '.',
                    'hauling_schedules',
                    $scheduleId
                );
            }
            $this->notifier->send(
                (int) $driver['user_id'],
                'hauling_schedule',
                'You were assigned to schedule #' . $scheduleId . ' on ' . $when . ' at ' . $schedule['farm_location'] . '.',
                'hauling_schedules',
                $scheduleId
            );
            if ($oldDriver !== $driverId) {
                $old = $this->db->fetchOne('SELECT user_id, fullname FROM drivers WHERE driver_id = ?', 'i', [$oldDriver]);
                if ($old) {
                    $this->notifier->send(
                        (int) $old['user_id'],
                        'delivery_update',
                        'You were removed from schedule #' . $scheduleId . ' on ' . $when . '.',
                        'hauling_schedules',
                        $scheduleId
                    );
                }
            }

            $this->db->commit();
            $message = 'Schedule #' . $scheduleId . ' now uses ' . $driver['fullname'] . ' and truck ' . $truck['plate_number'] . '.';
            if ($typeNote) {
                $message .= ' ' . $typeNote;
            }
            return ['success' => true, 'message' => $message];
        } catch (AssignmentException $e) {
            $this->db->rollback();
            $this->notifier->send($adminId, 'schedule_conflict', $e->getMessage(), 'hauling_schedules', $scheduleId);
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Reassignment failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The assignment could not be changed.'];
        }
    }

    public function cancel(int $scheduleId, int $adminId, string $remarks): array
    {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw new InvalidArgumentException('A reason is required to cancel a schedule.');
        }

        $this->db->begin();
        try {
            $schedule = $this->db->fetchOne(
                'SELECT * FROM hauling_schedules WHERE schedule_id = ? FOR UPDATE',
                'i',
                [$scheduleId]
            );
            if (!$schedule) {
                throw new AssignmentException('Schedule not found.');
            }
            if (in_array($schedule['status'], ['completed', 'cancelled'], true)) {
                throw new AssignmentException('This schedule can no longer be cancelled.');
            }

            $this->db->execute(
                "UPDATE hauling_schedules SET status = 'cancelled', conflict_remarks = ? WHERE schedule_id = ?",
                'si',
                [$remarks, $scheduleId]
            );
            $this->db->execute(
                "UPDATE deliveries SET delivery_status = 'cancelled' WHERE schedule_id = ?",
                'i',
                [$scheduleId]
            );
            $this->db->execute(
                "UPDATE driver_schedules SET assignment_status = 'cancelled', assignment_status_date = CURDATE() WHERE schedule_id = ?",
                'i',
                [$scheduleId]
            );
            $this->db->execute(
                "UPDATE truck_schedules SET assignment_status = 'cancelled', assignment_status_date = CURDATE() WHERE schedule_id = ?",
                'i',
                [$scheduleId]
            );
            $this->db->execute(
                "UPDATE hauling_requests SET status = 'cancelled', review_remarks = ? WHERE request_id = ?",
                'si',
                [$remarks, (int) $schedule['request_id']]
            );
            $this->db->execute(
                'INSERT INTO tracking (schedule_id, status, remarks, updated_by) VALUES (?, \'cancelled\', ?, ?)',
                'isi',
                [$scheduleId, $remarks, $adminId]
            );
            $this->releaseDriver((int) $schedule['driver_id']);
            $this->releaseTruck((int) $schedule['truck_id']);

            $farmer = $this->db->fetchOne(
                'SELECT u.user_id FROM farmers f JOIN users u ON u.user_id = f.user_id WHERE f.farmer_id = ?',
                'i',
                [(int) $schedule['farmer_id']]
            );
            $driver = $this->db->fetchOne('SELECT user_id FROM drivers WHERE driver_id = ?', 'i', [(int) $schedule['driver_id']]);
            $text = 'Schedule #' . $scheduleId . ' on ' . $schedule['hauling_date'] . ' was cancelled. Reason: ' . $remarks;
            if ($farmer) {
                $this->notifier->send((int) $farmer['user_id'], 'hauling_schedule', $text, 'hauling_schedules', $scheduleId);
            }
            if ($driver) {
                $this->notifier->send((int) $driver['user_id'], 'delivery_update', $text, 'hauling_schedules', $scheduleId);
            }

            $this->db->commit();
            return ['success' => true, 'message' => 'Schedule #' . $scheduleId . ' was cancelled and the driver and truck were released when they had no other open trip.'];
        } catch (AssignmentException $e) {
            $this->db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Schedule cancel failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'The schedule could not be cancelled.'];
        }
    }

    public function assignmentOptions(int $scheduleId): array
    {
        $schedule = $this->db->fetchOne(
            'SELECT hs.schedule_id, hs.hauling_date, hs.hauling_time, hs.estimated_volume, hs.driver_id, hs.truck_id, hr.requested_truck_type
             FROM hauling_schedules hs
             JOIN hauling_requests hr ON hr.request_id = hs.request_id
             WHERE hs.schedule_id = ?',
            'i',
            [$scheduleId]
        );
        if (!$schedule) {
            throw new InvalidArgumentException('Schedule not found.');
        }
        $date = $schedule['hauling_date'];
        $time = substr((string) $schedule['hauling_time'], 0, 8);

        return [
            'schedule' => $schedule,
            'drivers' => $this->freeDrivers($schedule, $date, $time),
            'trucks' => $this->freeTrucks($schedule, $date, $time),
        ];
    }

    private function freeDrivers(array $schedule, string $date, string $time): array
    {
        return $this->db->fetchAll(
            "SELECT d.driver_id, d.fullname, d.availability_status, d.contact_no
             FROM drivers d
             JOIN users u ON u.user_id = d.user_id
             WHERE u.account_status = 'active'
               AND d.availability_status IN ('available', 'assigned')
               AND (
                    d.driver_id = ?
                    OR NOT EXISTS (
                        SELECT 1 FROM hauling_schedules hs
                        WHERE hs.driver_id = d.driver_id
                          AND hs.hauling_date = ?
                          AND hs.hauling_time = ?
                          AND hs.schedule_id <> ?
                          AND hs.status NOT IN ('cancelled', 'completed')
                    )
               )
             ORDER BY d.fullname",
            'isii',
            [(int) $schedule['driver_id'], $date, $time, (int) $schedule['schedule_id']]
        );
    }

    private function freeTrucks(array $schedule, string $date, string $time): array
    {
        return $this->db->fetchAll(
            "SELECT t.truck_id, t.plate_number, t.truck_type, t.capacity_tons, t.availability_status
             FROM trucks t
             WHERE t.availability_status IN ('available', 'assigned')
               AND t.capacity_tons >= ?
               AND (
                    t.truck_id = ?
                    OR NOT EXISTS (
                        SELECT 1 FROM hauling_schedules hs
                        WHERE hs.truck_id = t.truck_id
                          AND hs.hauling_date = ?
                          AND hs.hauling_time = ?
                          AND hs.schedule_id <> ?
                          AND hs.status NOT IN ('cancelled', 'completed')
                    )
               )
             ORDER BY t.truck_type, t.capacity_tons",
            'sissi',
            [
                (string) $schedule['estimated_volume'],
                (int) $schedule['truck_id'],
                $date,
                $time,
                (int) $schedule['schedule_id'],
            ]
        );
    }

    private function lockRequest(int $requestId): array
    {
        $request = $this->db->fetchOne(
            'SELECT * FROM hauling_requests WHERE request_id = ? FOR UPDATE',
            'i',
            [$requestId]
        );
        if (!$request) {
            throw new AssignmentException('Hauling request not found.');
        }
        return $request;
    }

    private function cycleDays(): int
    {
        $days = (int) ($this->db->setting('harvest_cycle_days', '20') ?? '20');
        if ($days < 1 || $days > 60) {
            return 20;
        }
        return $days;
    }

    private function planDates(?string $lastHarvest, string $preferredDate, int $cycleDays): array
    {
        if ($lastHarvest) {
            $harvest = (new DateTime($lastHarvest))->modify('+' . $cycleDays . ' days')->format('Y-m-d');
            $note = $harvest === $preferredDate
                ? null
                : 'Hauling date follows the ' . $cycleDays . '-day cycle from the last harvest on ' . $lastHarvest . '. Preferred date was ' . $preferredDate . '.';
            $farmerMessage = 'Your next harvest date is ' . $harvest . ', ' . $cycleDays . ' days after the last harvest on ' . $lastHarvest . '.';
        } else {
            $harvest = $preferredDate;
            $note = 'No last harvest date is on file, so the preferred hauling date was used.';
            $farmerMessage = 'No last harvest date is on file. This haul is scheduled on your preferred date, ' . $preferredDate . '.';
        }

        return [
            'harvest_date' => $harvest,
            'hauling_date' => $harvest,
            'note' => $note,
            'farmer_message' => $farmerMessage,
        ];
    }

    private function pickDriver(string $date, string $time): array
    {
        $available = $this->db->fetchAll(
            "SELECT d.driver_id, d.user_id, d.fullname
             FROM drivers d
             JOIN users u ON u.user_id = d.user_id
             WHERE d.availability_status = 'available' AND u.account_status = 'active'
             ORDER BY d.total_monthly_trips ASC, d.driver_id ASC
             FOR UPDATE",
        );
        if (!$available) {
            throw new AssignmentException('No available driver. Set a driver to Available, then approve the request again.');
        }

        foreach ($available as $driver) {
            if (!$this->slotTaken('driver_id', (int) $driver['driver_id'], $date, $time, 0)) {
                return $driver;
            }
        }
        throw new AssignmentException('Every available driver is already assigned on ' . $date . ' at ' . substr($time, 0, 5) . '.');
    }

    private function pickTruck(string $date, string $time, string $tons, string $truckType): array
    {
        $typed = $this->db->fetchAll(
            "SELECT truck_id, plate_number, truck_type, capacity_tons, availability_status
             FROM trucks
             WHERE availability_status = 'available' AND LOWER(truck_type) = LOWER(?)
             ORDER BY capacity_tons ASC
             FOR UPDATE",
            's',
            [$truckType]
        );
        if (!$typed) {
            throw new AssignmentException('No available ' . $truckType . ' truck. Add one or mark one Available, then try again.');
        }

        $fits = array_values(array_filter(
            $typed,
            static fn (array $truck): bool => (float) $truck['capacity_tons'] >= (float) $tons
        ));
        if (!$fits) {
            throw new AssignmentException('No available ' . $truckType . ' truck can carry ' . $tons . ' t. The estimated harvest is above every matching truck capacity.');
        }

        foreach ($fits as $truck) {
            if (!$this->slotTaken('truck_id', (int) $truck['truck_id'], $date, $time, 0)) {
                return $truck;
            }
        }
        throw new AssignmentException('Every ' . $truckType . ' truck with enough capacity is already assigned on ' . $date . ' at ' . substr($time, 0, 5) . '.');
    }

    private function slotTaken(string $column, int $id, string $date, string $time, int $exceptSchedule): bool
    {
        if (!in_array($column, ['driver_id', 'truck_id'], true)) {
            throw new InvalidArgumentException('Invalid schedule column.');
        }
        $row = $this->db->fetchOne(
            "SELECT schedule_id FROM hauling_schedules
             WHERE {$column} = ? AND hauling_date = ? AND hauling_time = ?
               AND schedule_id <> ? AND status NOT IN ('cancelled', 'completed')
             LIMIT 1",
            'isii',
            [$id, $date, $time, $exceptSchedule]
        );
        return $row !== null;
    }

    private function assertDriverFree(int $driverId, string $date, string $time, int $scheduleId): array
    {
        $driver = $this->db->fetchOne(
            "SELECT d.driver_id, d.user_id, d.fullname, d.availability_status, u.account_status
             FROM drivers d JOIN users u ON u.user_id = d.user_id
             WHERE d.driver_id = ? FOR UPDATE",
            'i',
            [$driverId]
        );
        if (!$driver || $driver['account_status'] !== 'active') {
            throw new AssignmentException('That driver account is not active.');
        }
        if (in_array($driver['availability_status'], ['unavailable', 'inactive'], true)) {
            throw new AssignmentException($driver['fullname'] . ' is ' . status_label($driver['availability_status']) . ' and cannot be assigned.');
        }
        if ($this->slotTaken('driver_id', $driverId, $date, $time, $scheduleId)) {
            throw new AssignmentException($driver['fullname'] . ' is already assigned on ' . $date . ' at ' . substr($time, 0, 5) . '.');
        }
        return $driver;
    }

    private function assertTruckFree(int $truckId, string $date, string $time, string $tons, int $scheduleId): array
    {
        $truck = $this->db->fetchOne(
            'SELECT truck_id, plate_number, truck_type, capacity_tons, availability_status FROM trucks WHERE truck_id = ? FOR UPDATE',
            'i',
            [$truckId]
        );
        if (!$truck) {
            throw new AssignmentException('Truck not found.');
        }
        if ($truck['availability_status'] === 'under_maintenance') {
            throw new AssignmentException('Truck ' . $truck['plate_number'] . ' is under maintenance.');
        }
        if ((float) $truck['capacity_tons'] < (float) $tons) {
            throw new AssignmentException('Truck ' . $truck['plate_number'] . ' carries ' . $truck['capacity_tons'] . ' t, which is below the ' . $tons . ' t harvest.');
        }
        if ($this->slotTaken('truck_id', $truckId, $date, $time, $scheduleId)) {
            throw new AssignmentException('Truck ' . $truck['plate_number'] . ' is already assigned on ' . $date . ' at ' . substr($time, 0, 5) . '.');
        }
        return $truck;
    }

    private function markAssignedDriver(int $driverId): void
    {
        $this->db->execute(
            "UPDATE drivers SET availability_status = 'assigned' WHERE driver_id = ? AND availability_status = 'available'",
            'i',
            [$driverId]
        );
    }

    private function markAssignedTruck(int $truckId): void
    {
        $this->db->execute(
            "UPDATE trucks SET availability_status = 'assigned' WHERE truck_id = ? AND availability_status = 'available'",
            'i',
            [$truckId]
        );
    }

    private function releaseDriver(int $driverId): void
    {
        $open = $this->db->fetchOne(
            "SELECT schedule_id FROM hauling_schedules
             WHERE driver_id = ? AND status IN ('scheduled', 'in_transit', 'arrived', 'delivered') LIMIT 1",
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

    private function releaseTruck(int $truckId): void
    {
        $open = $this->db->fetchOne(
            "SELECT schedule_id FROM hauling_schedules
             WHERE truck_id = ? AND status IN ('scheduled', 'in_transit', 'arrived', 'delivered') LIMIT 1",
            'i',
            [$truckId]
        );
        if (!$open) {
            $this->db->execute(
                "UPDATE trucks SET availability_status = 'available' WHERE truck_id = ? AND availability_status = 'assigned'",
                'i',
                [$truckId]
            );
        }
    }
}
