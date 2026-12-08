<?php
declare(strict_types=1);

final class AdminRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function dashboard(int $adminId): array
    {
        $counts = [
            'pending_requests' => $this->scalar("SELECT COUNT(*) AS n FROM hauling_requests WHERE status = 'pending'"),
            'schedules_today' => $this->scalar("SELECT COUNT(*) AS n FROM hauling_schedules WHERE hauling_date = CURDATE() AND status <> 'cancelled'"),
            'active_deliveries' => $this->scalar("SELECT COUNT(*) AS n FROM deliveries WHERE delivery_status IN ('scheduled', 'in_transit', 'arrived', 'delivered')"),
            'available_drivers' => $this->scalar("SELECT COUNT(*) AS n FROM drivers d JOIN users u ON u.user_id = d.user_id WHERE d.availability_status = 'available' AND u.account_status = 'active'"),
            'available_trucks' => $this->scalar("SELECT COUNT(*) AS n FROM trucks WHERE availability_status = 'available'"),
            'completed_month' => $this->scalar("SELECT COUNT(*) AS n FROM hauling_schedules WHERE status = 'completed' AND YEAR(hauling_date) = YEAR(CURDATE()) AND MONTH(hauling_date) = MONTH(CURDATE())"),
            'unread_notifications' => $this->scalar("SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND status = 'unread'", 'i', [$adminId]),
            'farmers' => $this->scalar("SELECT COUNT(*) AS n FROM farmers WHERE status = 'active'"),
            'trucks_maintenance' => $this->scalar("SELECT COUNT(*) AS n FROM trucks WHERE availability_status = 'under_maintenance'"),
        ];

        $recentRequests = $this->db->fetchAll(
            "SELECT hr.request_id, f.fullname, hr.preferred_date, hr.preferred_time, hr.estimated_ffb_weight, hr.status
             FROM hauling_requests hr
             JOIN farmers f ON f.farmer_id = hr.farmer_id
             ORDER BY hr.request_id DESC
             LIMIT 8"
        );
        $recentSchedules = $this->db->fetchAll(
            "SELECT hs.schedule_id, f.fullname AS farmer_name, d.fullname AS driver_name, t.plate_number,
                    hs.hauling_date, hs.hauling_time, hs.status
             FROM hauling_schedules hs
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             ORDER BY hs.schedule_id DESC
             LIMIT 8"
        );

        return compact('counts', 'recentRequests', 'recentSchedules');
    }

    public function listUsers(): array
    {
        return $this->db->fetchAll(
            'SELECT user_id, full_name, email, role, contact_no, account_status, created_at
             FROM users ORDER BY user_id DESC'
        );
    }

    public function getUser(int $id): array
    {
        $user = $this->db->fetchOne(
            'SELECT user_id, full_name, email, role, contact_no, account_status FROM users WHERE user_id = ?',
            'i',
            [$id]
        );
        if (!$user) {
            throw new InvalidArgumentException('User not found.');
        }
        if ($user['role'] === 'farmer') {
            $farmer = $this->db->fetchOne(
                'SELECT farmer_id, status FROM farmers WHERE user_id = ?',
                'i',
                [$id]
            );
            $user['farmer'] = $farmer;
        }
        return $user;
    }

    public function saveUser(int $actorId): array
    {
        $id = (int) ($_POST['user_id'] ?? 0);
        $name = post_string('full_name', 100);
        $email = valid_email(post_string('email', 100));
        $contact = valid_contact(post_string('contact_no', 20));
        $role = enum_value(post_string('role', 20), ['admin', 'farmer', 'driver', 'weighbridge'], 'role');
        $status = enum_value(post_string('account_status', 20), ['pending', 'active', 'inactive'], 'account status');
        require_fields(['full_name', 'email', 'contact_no']);

        if ($id === $actorId && $status !== 'active') {
            throw new InvalidArgumentException('You cannot deactivate your own account.');
        }

        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        if ($id === 0 || $password !== '') {
            if (strlen($password) < 8) {
                throw new InvalidArgumentException('Password must be at least 8 characters.');
            }
            if ($password !== $confirm) {
                throw new InvalidArgumentException('Password confirmation does not match.');
            }
        }

        $duplicate = $this->db->fetchOne(
            'SELECT user_id FROM users WHERE email = ? AND user_id <> ?',
            'si',
            [$email, $id]
        );
        if ($duplicate) {
            throw new InvalidArgumentException('That email is already registered.');
        }

        $this->db->begin();
        try {
            if ($id === 0) {
                $this->db->execute(
                    'INSERT INTO users (full_name, email, password, role, contact_no, account_status)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    'ssssss',
                    [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $contact, $status]
                );
                $id = $this->db->lastId();
                $this->createProfile($id, $role, $name, $contact, $status);
            } else {
                $existing = $this->getUser($id);
                if ($existing['role'] !== $role) {
                    throw new InvalidArgumentException('Role cannot be changed after the account is created.');
                }
                if ($password !== '') {
                    $this->db->execute(
                        'UPDATE users SET full_name = ?, email = ?, contact_no = ?, account_status = ?, password = ? WHERE user_id = ?',
                        'sssssi',
                        [$name, $email, $contact, $status, password_hash($password, PASSWORD_DEFAULT), $id]
                    );
                } else {
                    $this->db->execute(
                        'UPDATE users SET full_name = ?, email = ?, contact_no = ?, account_status = ? WHERE user_id = ?',
                        'ssssi',
                        [$name, $email, $contact, $status, $id]
                    );
                }
                $this->syncProfile($id, $role, $name, $contact, $status);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            if ($e instanceof InvalidArgumentException) {
                throw $e;
            }
            error_log('Save user failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The user could not be saved.');
        }

        return ['message' => 'User saved.'];
    }

    public function listFarmers(): array
    {
        return $this->db->fetchAll(
            "SELECT f.farmer_id, f.user_id, f.fullname, u.email, f.contact_no, f.status, u.account_status,
                    (SELECT COUNT(*) FROM farms fm WHERE fm.farmer_id = f.farmer_id) AS farm_count
             FROM farmers f
             JOIN users u ON u.user_id = f.user_id
             ORDER BY f.farmer_id DESC"
        );
    }

    public function saveFarmer(): array
    {
        $id = (int) ($_POST['farmer_id'] ?? 0);
        $farmer = $this->db->fetchOne('SELECT farmer_id, user_id FROM farmers WHERE farmer_id = ?', 'i', [$id]);
        if (!$farmer) {
            throw new InvalidArgumentException('Farmer not found.');
        }
        $name = post_string('fullname', 100);
        $contact = valid_contact(post_string('contact_no', 20));
        $status = enum_value(post_string('status', 20), ['active', 'inactive', 'pending'], 'status');
        require_fields(['fullname']);

        $this->db->begin();
        try {
            $this->db->execute(
                'UPDATE farmers SET fullname = ?, contact_no = ?, status = ? WHERE farmer_id = ?',
                'sssi',
                [$name, $contact, $status, $id]
            );
            $account = $status === 'active' ? 'active' : ($status === 'pending' ? 'pending' : 'inactive');
            $this->db->execute(
                'UPDATE users SET full_name = ?, contact_no = ?, account_status = ? WHERE user_id = ?',
                'sssi',
                [$name, $contact, $account, (int) $farmer['user_id']]
            );
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Save farmer failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The farm record could not be saved.');
        }
        return ['message' => 'Farmer record saved.'];
    }

    public function listFarms(int $farmerId): array
    {
        $farmer = $this->db->fetchOne('SELECT farmer_id FROM farmers WHERE farmer_id = ?', 'i', [$farmerId]);
        if (!$farmer) {
            throw new InvalidArgumentException('Farmer not found.');
        }
        return $this->db->fetchAll(
            "SELECT fm.farm_id, fm.farmer_id, fm.farm_name, fm.farm_location, fm.distance_to_mill, fm.estimated_tons,
                    fm.last_harvest_date, fm.status,
                    (SELECT hc.next_harvest_date FROM harvest_cycles hc
                     WHERE hc.farm_id = fm.farm_id
                     ORDER BY hc.harvest_cycle_id DESC LIMIT 1) AS next_harvest_date
             FROM farms fm
             WHERE fm.farmer_id = ?
             ORDER BY fm.farm_name",
            'i',
            [$farmerId]
        );
    }

    public function saveFarm(): array
    {
        $farmerId = (int) ($_POST['farmer_id'] ?? 0);
        $farmId = (int) ($_POST['farm_id'] ?? 0);
        $farmer = $this->db->fetchOne('SELECT farmer_id FROM farmers WHERE farmer_id = ?', 'i', [$farmerId]);
        if (!$farmer) {
            throw new InvalidArgumentException('Farmer not found.');
        }
        $fields = farm_fields();
        $status = enum_value(post_string('status', 20), ['active', 'inactive'], 'status');
        $duplicate = $this->db->fetchOne(
            'SELECT farm_id FROM farms WHERE farmer_id = ? AND farm_name = ? AND farm_id <> ?',
            'isi',
            [$farmerId, $fields['farm_name'], $farmId]
        );
        if ($duplicate) {
            throw new InvalidArgumentException('This farmer already has a farm with that name.');
        }
        if ($farmId > 0) {
            $owned = $this->db->fetchOne('SELECT farm_id FROM farms WHERE farm_id = ? AND farmer_id = ?', 'ii', [$farmId, $farmerId]);
            if (!$owned) {
                throw new InvalidArgumentException('That farm does not belong to this farmer.');
            }
            $this->db->execute(
                'UPDATE farms SET farm_name = ?, farm_location = ?, distance_to_mill = ?, estimated_tons = ?, last_harvest_date = NULLIF(?, \'\'), status = ? WHERE farm_id = ? AND farmer_id = ?',
                'ssssssii',
                [$fields['farm_name'], $fields['farm_location'], $fields['distance_to_mill'], $fields['estimated_tons'], $fields['last_harvest_date'], $status, $farmId, $farmerId]
            );
            return ['message' => 'Farm saved.'];
        }
        $this->db->execute(
            'INSERT INTO farms (farmer_id, farm_name, farm_location, distance_to_mill, estimated_tons, last_harvest_date, status)
             VALUES (?, ?, ?, ?, ?, NULLIF(?, \'\'), ?)',
            'issssss',
            [$farmerId, $fields['farm_name'], $fields['farm_location'], $fields['distance_to_mill'], $fields['estimated_tons'], $fields['last_harvest_date'], $status]
        );
        return ['message' => 'Farm added.'];
    }

    public function listDrivers(): array
    {
        return $this->db->fetchAll(
            "SELECT d.driver_id, d.fullname, u.email, d.contact_no, d.availability_status, u.account_status,
                    (SELECT COUNT(*) FROM hauling_schedules hs
                     WHERE hs.driver_id = d.driver_id AND hs.status = 'completed'
                       AND YEAR(hs.hauling_date) = YEAR(CURDATE())
                       AND MONTH(hs.hauling_date) = MONTH(CURDATE())) AS trips_this_month
             FROM drivers d
             JOIN users u ON u.user_id = d.user_id
             ORDER BY d.fullname"
        );
    }

    public function saveDriverAvailability(): array
    {
        $id = (int) ($_POST['driver_id'] ?? 0);
        $status = enum_value(post_string('availability_status', 30), ['available', 'assigned', 'unavailable', 'inactive'], 'availability');
        $driver = $this->db->fetchOne('SELECT driver_id, fullname FROM drivers WHERE driver_id = ?', 'i', [$id]);
        if (!$driver) {
            throw new InvalidArgumentException('Driver not found.');
        }
        $this->db->execute('UPDATE drivers SET availability_status = ? WHERE driver_id = ?', 'si', [$status, $id]);
        $open = $this->db->fetchOne(
            "SELECT COUNT(*) AS n FROM hauling_schedules WHERE driver_id = ? AND status IN ('scheduled','in_transit','arrived','delivered')",
            'i',
            [$id]
        );
        $message = $driver['fullname'] . ' is now ' . status_label($status) . '.';
        if ((int) $open['n'] > 0 && $status === 'available') {
            $message .= ' This driver still has an open schedule. Same date and time will still be blocked.';
        }
        return ['message' => $message];
    }

    public function listTrucks(): array
    {
        return $this->db->fetchAll(
            'SELECT truck_id, plate_number, truck_type, capacity_tons, last_maintenance, total_trips, availability_status
             FROM trucks ORDER BY plate_number'
        );
    }

    public function saveTruck(): array
    {
        $id = (int) ($_POST['truck_id'] ?? 0);
        $plate = strtoupper(post_string('plate_number', 20));
        $type = post_string('truck_type', 50);
        $capacity = valid_decimal(post_string('capacity_tons', 20), 'Capacity', 0.01);
        $status = enum_value(post_string('availability_status', 30), ['available', 'assigned', 'under_maintenance'], 'truck status');
        $maintenance = trim((string) ($_POST['last_maintenance'] ?? ''));
        $maintenanceDate = $maintenance === '' ? null : valid_date($maintenance);
        require_fields(['plate_number', 'truck_type']);
        if (!preg_match('/^[A-Z0-9 \-]{3,20}$/', $plate)) {
            throw new InvalidArgumentException('Enter a valid plate number.');
        }
        $duplicate = $this->db->fetchOne('SELECT truck_id FROM trucks WHERE plate_number = ? AND truck_id <> ?', 'si', [$plate, $id]);
        if ($duplicate) {
            throw new InvalidArgumentException('That plate number is already recorded.');
        }

        if ($id === 0) {
            $this->db->execute(
                'INSERT INTO trucks (plate_number, truck_type, capacity_tons, last_maintenance, availability_status)
                 VALUES (?, ?, ?, NULLIF(?, \'\'), ?)',
                'sssss',
                [$plate, $type, $capacity, (string) ($maintenanceDate ?? ''), $status]
            );
        } else {
            $this->db->execute(
                'UPDATE trucks SET plate_number = ?, truck_type = ?, capacity_tons = ?, last_maintenance = NULLIF(?, \'\'), availability_status = ? WHERE truck_id = ?',
                'sssssi',
                [$plate, $type, $capacity, (string) ($maintenanceDate ?? ''), $status, $id]
            );
        }
        return ['message' => 'Truck saved.'];
    }

    public function listMaintenance(int $truckId): array
    {
        return $this->db->fetchAll(
            'SELECT m.maintenance_id, m.maintenance_date, m.description, u.full_name AS recorded_by
             FROM truck_maintenance m
             LEFT JOIN users u ON u.user_id = m.recorded_by
             WHERE m.truck_id = ?
             ORDER BY m.maintenance_date DESC, m.maintenance_id DESC',
            'i',
            [$truckId]
        );
    }

    public function saveMaintenance(int $adminId): array
    {
        $truckId = (int) ($_POST['truck_id'] ?? 0);
        $date = valid_date(post_string('maintenance_date', 10));
        $description = post_string('description', 255);
        require_fields(['description']);
        $truck = $this->db->fetchOne('SELECT truck_id FROM trucks WHERE truck_id = ?', 'i', [$truckId]);
        if (!$truck) {
            throw new InvalidArgumentException('Truck not found.');
        }
        $this->db->begin();
        try {
            $this->db->execute(
                'INSERT INTO truck_maintenance (truck_id, maintenance_date, description, recorded_by) VALUES (?, ?, ?, ?)',
                'issi',
                [$truckId, $date, $description, $adminId]
            );
            $this->db->execute('UPDATE trucks SET last_maintenance = ? WHERE truck_id = ?', 'si', [$date, $truckId]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Maintenance save failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The maintenance record could not be saved.');
        }
        return ['message' => 'Maintenance record saved.'];
    }

    public function listRequests(): array
    {
        return $this->db->fetchAll(
            "SELECT hr.request_id, hr.farmer_id, f.fullname AS farmer_name, f.contact_no, hr.preferred_date, hr.preferred_time,
                    hr.farm_location, hr.estimated_ffb_weight, hr.requested_truck_type, hr.distance_to_mill, hr.notes,
                    hr.status, hr.review_remarks, hr.created_at, fm.farm_name, fm.last_harvest_date
             FROM hauling_requests hr
             JOIN farmers f ON f.farmer_id = hr.farmer_id
             JOIN farms fm ON fm.farm_id = hr.farm_id
             ORDER BY hr.request_id DESC"
        );
    }

    public function listSchedules(): array
    {
        return $this->db->fetchAll(
            "SELECT hs.schedule_id, hs.request_id, f.fullname AS farmer_name, d.fullname AS driver_name, d.driver_id,
                    t.truck_id, t.plate_number, t.truck_type, t.capacity_tons, hr.requested_truck_type,
                    hs.harvest_date, hs.hauling_date, hs.hauling_time, hs.farm_location, hs.estimated_volume,
                    hs.distance_to_mill, hs.delivery_instructions, hs.status, hs.conflict_remarks, dv.delivery_status
             FROM hauling_schedules hs
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             JOIN hauling_requests hr ON hr.request_id = hs.request_id
             LEFT JOIN deliveries dv ON dv.schedule_id = hs.schedule_id
             ORDER BY hs.hauling_date DESC, hs.hauling_time DESC"
        );
    }

    public function listDeliveries(): array
    {
        return $this->db->fetchAll(
            "SELECT dv.delivery_id, dv.schedule_id, f.fullname AS farmer_name, d.fullname AS driver_name,
                    t.plate_number, hs.farm_location, hs.hauling_date, hs.hauling_time,
                    dv.departure_time, dv.estimated_arrival, dv.actual_arrival, dv.delivery_status, dv.driver_remarks
             FROM deliveries dv
             JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             ORDER BY dv.delivery_id DESC"
        );
    }

    public function tracking(int $scheduleId): array
    {
        return $this->db->fetchAll(
            'SELECT tr.status, tr.remarks, tr.updated_at, u.full_name AS updated_by
             FROM tracking tr
             LEFT JOIN users u ON u.user_id = tr.updated_by
             WHERE tr.schedule_id = ?
             ORDER BY tr.tracking_id ASC',
            'i',
            [$scheduleId]
        );
    }

    public function listTickets(): array
    {
        return $this->db->fetchAll(
            "SELECT st.ticket_id, st.ticket_number, st.date_time_registered, f.fullname AS farmer_name,
                    st.plate_number, st.truck_type, st.farm_location, st.date_harvested, st.grade_class,
                    st.gross_weight, st.tare_weight, st.net_weight, st.distance, st.status,
                    pc.ffb_price_per_kg, pc.gross_payment, pc.loyalty_bonus, pc.quality_bonus, pc.total_incentives,
                    pc.haulage_deduction, pc.total_deductions, pc.net_payable
             FROM scale_tickets st
             JOIN farmers f ON f.farmer_id = st.farmer_id
             LEFT JOIN payment_computations pc ON pc.ticket_id = st.ticket_id
             ORDER BY st.ticket_id DESC"
        );
    }

    public function listNotifications(): array
    {
        return $this->db->fetchAll(
            "SELECT n.notification_id, u.full_name AS recipient, u.role, n.notif_type, n.message, n.status, n.created_at
             FROM notifications n
             JOIN users u ON u.user_id = n.user_id
             ORDER BY n.notification_id DESC
             LIMIT 500"
        );
    }

    public function markNotification(int $id, int $adminId): array
    {
        $this->db->execute(
            "UPDATE notifications SET status = 'read' WHERE notification_id = ? AND user_id = ?",
            'ii',
            [$id, $adminId]
        );
        return ['message' => 'Notification marked as read.', 'unread' => Notifier::unreadCount($adminId)];
    }

    public function markAllRead(int $adminId): array
    {
        $this->db->execute(
            "UPDATE notifications SET status = 'read' WHERE user_id = ? AND status = 'unread'",
            'i',
            [$adminId]
        );
        return ['message' => 'All of your notifications are marked as read.', 'unread' => 0];
    }

    public function deleteNotification(int $id): array
    {
        $this->db->execute('DELETE FROM notifications WHERE notification_id = ?', 'i', [$id]);
        return ['message' => 'Notification deleted.', 'unread' => Notifier::unreadCount(Auth::id())];
    }

    public function settings(): array
    {
        $settings = [];
        foreach ($this->db->fetchAll('SELECT setting_key, setting_value, description FROM system_settings ORDER BY setting_key') as $row) {
            $settings[$row['setting_key']] = $row;
        }
        $grades = $this->db->fetchAll('SELECT grade_class, price_per_kg, quality_bonus FROM grade_rates ORDER BY grade_class');
        return ['settings' => $settings, 'grades' => $grades];
    }

    public function saveSettings(): array
    {
        $cycle = (int) post_string('harvest_cycle_days', 3);
        if ($cycle < 1 || $cycle > 60) {
            throw new InvalidArgumentException('Harvest cycle days must be between 1 and 60.');
        }
        $loyalty = valid_decimal(post_string('loyalty_bonus', 20), 'Loyalty bonus');
        $haulage = valid_decimal(post_string('haulage_rate_per_ton_per_km', 20), 'Haulage rate');

        $grades = [];
        foreach (['A', 'B', 'C'] as $grade) {
            $grades[$grade] = [
                'price' => valid_decimal(post_string('price_' . $grade, 20), 'Grade ' . $grade . ' price'),
                'bonus' => valid_decimal(post_string('bonus_' . $grade, 20), 'Grade ' . $grade . ' quality bonus'),
            ];
        }

        $this->db->begin();
        try {
            $this->upsertSetting('harvest_cycle_days', (string) $cycle, 'Days added to the last harvest date');
            $this->upsertSetting('loyalty_bonus', $loyalty, 'Loyalty incentive in pesos per ticket');
            $this->upsertSetting('haulage_rate_per_ton_per_km', $haulage, 'Pesos charged per ton per kilometer');
            foreach ($grades as $grade => $rate) {
                $this->db->execute(
                    'INSERT INTO grade_rates (grade_class, price_per_kg, quality_bonus) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE price_per_kg = VALUES(price_per_kg), quality_bonus = VALUES(quality_bonus)',
                    'sss',
                    [$grade, $rate['price'], $rate['bonus']]
                );
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Settings save failed: ' . $e->getMessage());
            throw new InvalidArgumentException('Rates could not be saved.');
        }
        return ['message' => 'Rates saved. New scale tickets will use these values.'];
    }

    public function report(string $type, string $from, string $to): array
    {
        $allowed = ['farmers', 'hauling', 'assignments', 'tickets', 'drivers', 'trucks'];
        if (!in_array($type, $allowed, true)) {
            throw new InvalidArgumentException('Unknown report.');
        }
        if ($from !== '') {
            $from = valid_date($from);
        }
        if ($to !== '') {
            $to = valid_date($to);
        }
        if ($from !== '' && $to !== '' && $from > $to) {
            throw new InvalidArgumentException('The start date must be on or before the end date.');
        }

        return match ($type) {
            'farmers' => $this->reportFarmers($from, $to),
            'hauling' => $this->reportHauling($from, $to),
            'assignments' => $this->reportAssignments($from, $to),
            'tickets' => $this->reportTickets($from, $to),
            'drivers' => $this->reportDrivers($from, $to),
            'trucks' => $this->reportTrucks($from, $to),
        };
    }

    private function reportFarmers(string $from, string $to): array
    {
        [$clause, $types, $params] = $this->dateClause('fm.created_at', $from, $to);
        return $this->db->fetchAll(
            "SELECT f.fullname, u.email, f.contact_no, fm.farm_name, fm.farm_location, fm.distance_to_mill, fm.estimated_tons,
                    fm.last_harvest_date, fm.status AS farm_status, f.status,
                    (SELECT hc.next_harvest_date FROM harvest_cycles hc WHERE hc.farm_id = fm.farm_id ORDER BY hc.harvest_cycle_id DESC LIMIT 1) AS next_harvest_date
             FROM farms fm
             JOIN farmers f ON f.farmer_id = fm.farmer_id
             JOIN users u ON u.user_id = f.user_id
             WHERE 1=1 {$clause}
             ORDER BY f.fullname, fm.farm_name",
            $types,
            $params
        );
    }

    private function reportHauling(string $from, string $to): array
    {
        [$clause, $types, $params] = $this->dateClause('hs.hauling_date', $from, $to);
        return $this->db->fetchAll(
            "SELECT hs.schedule_id, hr.request_id, f.fullname AS farmer_name, hs.farm_location, hs.hauling_date, hs.hauling_time,
                    hs.estimated_volume, hs.distance_to_mill, d.fullname AS driver_name, t.plate_number, t.truck_type,
                    hs.status AS schedule_status, dv.departure_time, dv.estimated_arrival, dv.actual_arrival, dv.delivery_status
             FROM hauling_schedules hs
             JOIN hauling_requests hr ON hr.request_id = hs.request_id
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             LEFT JOIN deliveries dv ON dv.schedule_id = hs.schedule_id
             WHERE 1=1 {$clause}
             ORDER BY hs.hauling_date DESC, hs.hauling_time DESC",
            $types,
            $params
        );
    }

    private function reportAssignments(string $from, string $to): array
    {
        [$clause, $types, $params] = $this->dateClause('ds.trip_date', $from, $to);
        return $this->db->fetchAll(
            "SELECT d.fullname AS driver_name, d.contact_no, d.availability_status, hs.hauling_date, hs.hauling_time,
                    f.fullname AS farmer_name, hs.farm_location, t.plate_number, ds.assignment_status
             FROM driver_schedules ds
             JOIN drivers d ON d.driver_id = ds.driver_id
             JOIN hauling_schedules hs ON hs.schedule_id = ds.schedule_id
             JOIN farmers f ON f.farmer_id = hs.farmer_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             WHERE 1=1 {$clause}
             ORDER BY hs.hauling_date DESC",
            $types,
            $params
        );
    }

    private function reportTickets(string $from, string $to): array
    {
        [$clause, $types, $params] = $this->dateClause('st.date_time_registered', $from, $to);
        return $this->db->fetchAll(
            "SELECT st.ticket_number, st.date_time_registered, f.fullname AS farmer_name, st.plate_number, st.truck_type,
                    st.farm_location, st.date_harvested, st.grade_class, st.gross_weight, st.tare_weight, st.net_weight,
                    st.distance, pc.ffb_price_per_kg, pc.gross_payment, pc.total_incentives, pc.total_deductions, pc.net_payable, st.status
             FROM scale_tickets st
             JOIN farmers f ON f.farmer_id = st.farmer_id
             LEFT JOIN payment_computations pc ON pc.ticket_id = st.ticket_id
             WHERE 1=1 {$clause}
             ORDER BY st.date_time_registered DESC",
            $types,
            $params
        );
    }

    private function reportDrivers(string $from, string $to): array
    {
        [$clause, $types, $params] = $this->dateClause('d.created_at', $from, $to);
        return $this->db->fetchAll(
            "SELECT d.fullname, u.email, d.contact_no, d.availability_status, u.account_status,
                    (SELECT COUNT(*) FROM hauling_schedules hs
                     WHERE hs.driver_id = d.driver_id AND hs.status = 'completed'
                       AND YEAR(hs.hauling_date) = YEAR(CURDATE())
                       AND MONTH(hs.hauling_date) = MONTH(CURDATE())) AS trips_this_month
             FROM drivers d
             JOIN users u ON u.user_id = d.user_id
             WHERE 1=1 {$clause}
             ORDER BY d.fullname",
            $types,
            $params
        );
    }

    private function reportTrucks(string $from, string $to): array
    {
        [$clause, $types, $params] = $this->dateClause('t.created_at', $from, $to);
        return $this->db->fetchAll(
            'SELECT t.plate_number, t.truck_type, t.capacity_tons, t.last_maintenance, t.total_trips, t.availability_status
             FROM trucks t
             WHERE 1=1 ' . $clause . '
             ORDER BY t.plate_number',
            $types,
            $params
        );
    }

    private function dateClause(string $column, string $from, string $to): array
    {
        $allowed = [
            'fm.created_at',
            'hs.hauling_date',
            'ds.trip_date',
            'st.date_time_registered',
            'd.created_at',
            't.created_at',
        ];
        if (!in_array($column, $allowed, true)) {
            throw new InvalidArgumentException('Invalid report date.');
        }
        $clause = '';
        $types = '';
        $params = [];
        if ($from !== '') {
            $clause .= " AND DATE({$column}) >= ?";
            $types .= 's';
            $params[] = $from;
        }
        if ($to !== '') {
            $clause .= " AND DATE({$column}) <= ?";
            $types .= 's';
            $params[] = $to;
        }
        return [$clause, $types, $params];
    }

    private function upsertSetting(string $key, string $value, string $description): void
    {
        $this->db->execute(
            'INSERT INTO system_settings (setting_key, setting_value, description) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            'sss',
            [$key, $value, $description]
        );
    }

    private function createProfile(int $userId, string $role, string $name, string $contact, string $status): void
    {
        if ($role === 'farmer') {
            $fields = farm_fields();
            $farmerStatus = $status === 'active' ? 'active' : ($status === 'pending' ? 'pending' : 'inactive');
            $this->db->execute(
                'INSERT INTO farmers (user_id, fullname, contact_no, status) VALUES (?, ?, ?, ?)',
                'isss',
                [$userId, $name, $contact, $farmerStatus]
            );
            $farmerId = $this->db->lastId();
            $this->db->execute(
                'INSERT INTO farms (farmer_id, farm_name, farm_location, distance_to_mill, estimated_tons, last_harvest_date, status)
                 VALUES (?, ?, ?, ?, ?, NULLIF(?, \'\'), \'active\')',
                'isssss',
                [$farmerId, $fields['farm_name'], $fields['farm_location'], $fields['distance_to_mill'], $fields['estimated_tons'], $fields['last_harvest_date']]
            );
        }
        if ($role === 'driver') {
            $availability = $status === 'active' ? 'available' : 'inactive';
            $this->db->execute(
                'INSERT INTO drivers (user_id, fullname, contact_no, availability_status) VALUES (?, ?, ?, ?)',
                'isss',
                [$userId, $name, $contact, $availability]
            );
        }
    }

    private function syncProfile(int $userId, string $role, string $name, string $contact, string $status): void
    {
        if ($role === 'farmer') {
            $farmerStatus = $status === 'active' ? 'active' : ($status === 'pending' ? 'pending' : 'inactive');
            $this->db->execute(
                'UPDATE farmers SET fullname = ?, contact_no = ?, status = ? WHERE user_id = ?',
                'sssi',
                [$name, $contact, $farmerStatus, $userId]
            );
        }
        if ($role === 'driver' && $status !== 'active') {
            $this->db->execute(
                "UPDATE drivers SET fullname = ?, contact_no = ?, availability_status = 'inactive' WHERE user_id = ?",
                'ssi',
                [$name, $contact, $userId]
            );
        } elseif ($role === 'driver') {
            $this->db->execute(
                'UPDATE drivers SET fullname = ?, contact_no = ? WHERE user_id = ?',
                'ssi',
                [$name, $contact, $userId]
            );
        }
    }

    private function scalar(string $sql, string $types = '', array $params = []): int
    {
        $row = $this->db->fetchOne($sql, $types, $params);
        return (int) ($row['n'] ?? 0);
    }
}
