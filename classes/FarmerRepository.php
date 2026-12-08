<?php
declare(strict_types=1);

final class FarmerRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function register(): array
    {
        $name = post_string('full_name', 100);
        $email = valid_email(post_string('email', 100));
        $contact = valid_contact(post_string('contact_no', 20));
        $farm = farm_fields();
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        require_fields(['full_name', 'email', 'contact_no']);
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Password must be at least 8 characters.');
        }
        if ($password !== $confirm) {
            throw new InvalidArgumentException('Password confirmation does not match.');
        }
        if ($this->db->fetchOne('SELECT user_id FROM users WHERE email = ?', 's', [$email])) {
            throw new InvalidArgumentException('That email is already registered.');
        }

        $this->db->begin();
        try {
            $this->db->execute(
                'INSERT INTO users (full_name, email, password, role, contact_no, account_status)
                 VALUES (?, ?, ?, \'farmer\', ?, \'pending\')',
                'ssss',
                [$name, $email, password_hash($password, PASSWORD_DEFAULT), $contact]
            );
            $userId = $this->db->lastId();
            $this->db->execute(
                'INSERT INTO farmers (user_id, fullname, contact_no, status) VALUES (?, ?, ?, \'pending\')',
                'iss',
                [$userId, $name, $contact]
            );
            $farmerId = $this->db->lastId();
            $this->insertFarm($farmerId, $farm, 'active');
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Farmer registration failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The account could not be created.');
        }

        (new Notifier())->notifyRole(
            'admin',
            'new_hauling_request',
            $name . ' registered as a farmer and is waiting for account approval.',
            'users',
            $userId
        );

        return ['message' => 'Registration received. You can sign in after an admin activates the account.'];
    }

    public function dashboard(): array
    {
        $farmer = $this->farmer();
        $id = (int) $farmer['farmer_id'];
        $counts = [
            'pending' => $this->scalar("SELECT COUNT(*) AS n FROM hauling_requests WHERE farmer_id = ? AND status = 'pending'", $id),
            'scheduled' => $this->scalar("SELECT COUNT(*) AS n FROM hauling_schedules WHERE farmer_id = ? AND status NOT IN ('cancelled','completed')", $id),
            'deliveries' => $this->scalar(
                "SELECT COUNT(*) AS n FROM deliveries dv
                 JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
                 WHERE hs.farmer_id = ? AND dv.delivery_status NOT IN ('cancelled','completed')",
                $id
            ),
        ];
        $upcoming = $this->db->fetchOne(
            "SELECT hs.hauling_date, hs.hauling_time, hs.farm_location, hs.status, d.fullname AS driver_name, t.plate_number
             FROM hauling_schedules hs
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             WHERE hs.farmer_id = ? AND hs.status NOT IN ('cancelled','completed')
             ORDER BY hs.hauling_date, hs.hauling_time
             LIMIT 1",
            'i',
            [$id]
        );
        $latestTicket = $this->db->fetchOne(
            "SELECT st.ticket_number, st.net_weight, pc.net_payable, st.status
             FROM scale_tickets st
             LEFT JOIN payment_computations pc ON pc.ticket_id = st.ticket_id
             WHERE st.farmer_id = ?
             ORDER BY st.ticket_id DESC LIMIT 1",
            'i',
            [$id]
        );
        $farms = $this->listFarms();
        $next = null;
        foreach ($farms as $farm) {
            if ($farm['status'] !== 'active' || empty($farm['next_harvest_date'])) {
                continue;
            }
            if ($next === null || $farm['next_harvest_date'] < $next['next_harvest_date']) {
                $next = $farm;
            }
        }
        return [
            'farmer' => $farmer,
            'farms' => $farms,
            'next_farm' => $next,
            'cycle_days' => $this->cycleDays(),
            'counts' => $counts,
            'upcoming' => $upcoming,
            'latest_ticket' => $latestTicket,
        ];
    }

    public function profile(): array
    {
        return $this->farmer();
    }

    public function saveProfile(): array
    {
        $farmer = $this->farmer();
        $name = post_string('fullname', 100);
        $email = valid_email(post_string('email', 100));
        $contact = valid_contact(post_string('contact_no', 20));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        require_fields(['fullname', 'email']);
        if ($password !== '' || $confirm !== '') {
            if (strlen($password) < 8 || $password !== $confirm) {
                throw new InvalidArgumentException('Enter a matching password of at least 8 characters, or leave both blank.');
            }
        }
        $duplicate = $this->db->fetchOne(
            'SELECT user_id FROM users WHERE email = ? AND user_id <> ?',
            'si',
            [$email, (int) $farmer['user_id']]
        );
        if ($duplicate) {
            throw new InvalidArgumentException('That email is already registered.');
        }

        $this->db->begin();
        try {
            if ($password !== '') {
                $this->db->execute(
                    'UPDATE users SET full_name = ?, email = ?, contact_no = ?, password = ? WHERE user_id = ?',
                    'ssssi',
                    [$name, $email, $contact, password_hash($password, PASSWORD_DEFAULT), (int) $farmer['user_id']]
                );
            } else {
                $this->db->execute(
                    'UPDATE users SET full_name = ?, email = ?, contact_no = ? WHERE user_id = ?',
                    'sssi',
                    [$name, $email, $contact, (int) $farmer['user_id']]
                );
            }
            $this->db->execute(
                'UPDATE farmers SET fullname = ?, contact_no = ? WHERE farmer_id = ?',
                'ssi',
                [$name, $contact, (int) $farmer['farmer_id']]
            );
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            error_log('Farmer profile save failed: ' . $e->getMessage());
            throw new InvalidArgumentException('The profile could not be saved.');
        }

        $_SESSION['user']['full_name'] = $name;
        $_SESSION['user']['email'] = $email;
        $_SESSION['user']['contact_no'] = $contact;
        return ['message' => 'Profile saved.'];
    }

    public function listFarms(): array
    {
        $farmer = $this->farmer();
        $rows = $this->db->fetchAll(
            "SELECT fm.farm_id, fm.farm_name, fm.farm_location, fm.distance_to_mill, fm.estimated_tons,
                    fm.last_harvest_date, fm.status,
                    (SELECT hc.next_harvest_date FROM harvest_cycles hc
                     WHERE hc.farm_id = fm.farm_id
                     ORDER BY hc.harvest_cycle_id DESC LIMIT 1) AS cycle_next_harvest
             FROM farms fm
             WHERE fm.farmer_id = ?
             ORDER BY fm.farm_name",
            'i',
            [(int) $farmer['farmer_id']]
        );
        foreach ($rows as &$row) {
            $row['next_harvest_date'] = $this->nextHarvest($row['cycle_next_harvest'] ?? null, $row['last_harvest_date'] ?? null);
        }
        unset($row);
        return $rows;
    }

    public function saveFarm(): array
    {
        $farmer = $this->farmer();
        $farmId = (int) ($_POST['farm_id'] ?? 0);
        $fields = farm_fields();
        $status = enum_value(post_string('status', 20), ['active', 'inactive'], 'status');
        $this->assertFarmName((int) $farmer['farmer_id'], $fields['farm_name'], $farmId);
        if ($farmId > 0) {
            $owned = $this->ownedFarm($farmId, (int) $farmer['farmer_id']);
            if (!$owned) {
                throw new InvalidArgumentException('That farm is not on your account.');
            }
            $this->db->execute(
                'UPDATE farms SET farm_name = ?, farm_location = ?, distance_to_mill = ?, estimated_tons = ?, last_harvest_date = NULLIF(?, \'\'), status = ? WHERE farm_id = ? AND farmer_id = ?',
                'ssssssii',
                [$fields['farm_name'], $fields['farm_location'], $fields['distance_to_mill'], $fields['estimated_tons'], $fields['last_harvest_date'], $status, $farmId, (int) $farmer['farmer_id']]
            );
            return ['message' => 'Farm saved.'];
        }
        $this->insertFarm((int) $farmer['farmer_id'], $fields, $status);
        return ['message' => 'Farm added.'];
    }

    public function truckTypes(): array
    {
        return $this->db->fetchAll(
            "SELECT truck_type, MAX(capacity_tons) AS capacity_tons
             FROM trucks
             WHERE availability_status <> 'under_maintenance'
             GROUP BY truck_type
             ORDER BY truck_type"
        );
    }

    public function listRequests(): array
    {
        $farmer = $this->farmer();
        return $this->db->fetchAll(
            'SELECT hr.request_id, hr.preferred_date, hr.preferred_time, fm.farm_name, hr.farm_location, hr.estimated_ffb_weight,
                    hr.requested_truck_type, hr.distance_to_mill, hr.notes, hr.status, hr.review_remarks, hr.created_at
             FROM hauling_requests hr
             JOIN farms fm ON fm.farm_id = hr.farm_id
             WHERE hr.farmer_id = ?
             ORDER BY request_id DESC',
            'i',
            [(int) $farmer['farmer_id']]
        );
    }

    public function submitRequest(): array
    {
        $farmer = $this->farmer();
        if ($farmer['status'] !== 'active' || $farmer['account_status'] !== 'active') {
            throw new InvalidArgumentException('Your account must be active before you can submit a request.');
        }
        $date = valid_date(post_string('preferred_date', 10));
        $time = valid_time(post_string('preferred_time', 8));
        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('The preferred date cannot be in the past.');
        }
        $farmId = (int) ($_POST['farm_id'] ?? 0);
        $farm = $this->ownedFarm($farmId, (int) $farmer['farmer_id']);
        if (!$farm || $farm['status'] !== 'active') {
            throw new InvalidArgumentException('Choose one of your active farms.');
        }
        $tons = valid_decimal(post_string('estimated_ffb_weight', 20), 'Estimated FFB weight', 0.01);
        $type = post_string('requested_truck_type', 50);
        $notes = post_string('notes', 1000);
        require_fields(['requested_truck_type']);
        if ($notes === '') {
            $notes = null;
        }
        $known = $this->db->fetchOne(
            'SELECT truck_id FROM trucks WHERE LOWER(truck_type) = LOWER(?) LIMIT 1',
            's',
            [$type]
        );
        if (!$known) {
            throw new InvalidArgumentException('Choose a truck type that exists in the fleet.');
        }
        $duplicate = $this->db->fetchOne(
            "SELECT request_id FROM hauling_requests
             WHERE farm_id = ? AND preferred_date = ? AND preferred_time = ? AND status = 'pending'",
            'iss',
            [$farmId, $date, $time]
        );
        if ($duplicate) {
            throw new InvalidArgumentException('You already have a pending request for that date and time.');
        }

        $this->db->execute(
            'INSERT INTO hauling_requests
             (farmer_id, farm_id, preferred_date, preferred_time, farm_location, estimated_ffb_weight, requested_truck_type, distance_to_mill, notes, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\')',
            'iisssssss',
            [(int) $farmer['farmer_id'], $farmId, $date, $time, $farm['farm_location'], $tons, $type, (string) $farm['distance_to_mill'], $notes ?? '']
        );
        $requestId = $this->db->lastId();
        if ($notes === null) {
            $this->db->execute('UPDATE hauling_requests SET notes = NULL WHERE request_id = ?', 'i', [$requestId]);
        }

        (new Notifier())->notifyRole(
            'admin',
            'new_hauling_request',
            $farmer['fullname'] . ' submitted a hauling request for ' . $farm['farm_name'] . ' on ' . $date . ' ' . substr($time, 0, 5)
            . ' (' . $tons . ' t, ' . $type . ').',
            'hauling_requests',
            $requestId
        );

        $cycleNote = !empty($farm['last_harvest_date'])
            ? ' Approval will schedule the haul ' . $this->cycleDays() . ' days after the last harvest on ' . $farm['last_harvest_date'] . ' for ' . $farm['farm_name'] . '.'
            : ' No last harvest date is on file for ' . $farm['farm_name'] . ', so approval can use this preferred date.';

        return ['message' => 'Hauling request submitted. The logistics admin has been notified.' . $cycleNote];
    }

    public function listSchedules(): array
    {
        $farmer = $this->farmer();
        return $this->db->fetchAll(
            "SELECT hs.schedule_id, hs.harvest_date, hs.hauling_date, hs.hauling_time, hs.farm_location,
                    hs.estimated_volume, hs.distance_to_mill, hs.delivery_instructions, hs.status, hs.conflict_remarks,
                    d.fullname AS driver_name, d.contact_no AS driver_contact,
                    t.plate_number, t.truck_type, t.capacity_tons
             FROM hauling_schedules hs
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             WHERE hs.farmer_id = ?
             ORDER BY hs.hauling_date DESC, hs.hauling_time DESC",
            'i',
            [(int) $farmer['farmer_id']]
        );
    }

    public function listDeliveries(): array
    {
        $farmer = $this->farmer();
        return $this->db->fetchAll(
            "SELECT dv.delivery_id, dv.schedule_id, hs.hauling_date, hs.hauling_time, hs.farm_location,
                    d.fullname AS driver_name, t.plate_number, t.truck_type,
                    dv.departure_time, dv.estimated_arrival, dv.actual_arrival, dv.delivery_status, dv.driver_remarks
             FROM deliveries dv
             JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
             JOIN drivers d ON d.driver_id = hs.driver_id
             JOIN trucks t ON t.truck_id = hs.truck_id
             WHERE hs.farmer_id = ?
             ORDER BY dv.delivery_id DESC",
            'i',
            [(int) $farmer['farmer_id']]
        );
    }

    public function tracking(int $scheduleId): array
    {
        $farmer = $this->farmer();
        $owned = $this->db->fetchOne(
            'SELECT schedule_id FROM hauling_schedules WHERE schedule_id = ? AND farmer_id = ?',
            'ii',
            [$scheduleId, (int) $farmer['farmer_id']]
        );
        if (!$owned) {
            throw new InvalidArgumentException('That delivery is not on your account.');
        }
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
        $farmer = $this->farmer();
        return $this->db->fetchAll(
            "SELECT st.ticket_id, st.ticket_number, st.date_time_registered, st.plate_number, st.truck_type,
                    st.farm_location, st.date_harvested, st.grade_class, st.gross_weight, st.tare_weight, st.net_weight,
                    st.distance, st.status, pc.ffb_price_per_kg, pc.gross_payment, pc.loyalty_bonus, pc.quality_bonus,
                    pc.total_incentives, pc.haulage_deduction, pc.total_deductions, pc.net_payable
             FROM scale_tickets st
             LEFT JOIN payment_computations pc ON pc.ticket_id = st.ticket_id
             WHERE st.farmer_id = ?
             ORDER BY st.ticket_id DESC",
            'i',
            [(int) $farmer['farmer_id']]
        );
    }

    public function listNotifications(): array
    {
        return $this->db->fetchAll(
            'SELECT notification_id, notif_type, message, status, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY notification_id DESC
             LIMIT 200',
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

    private function farmer(): array
    {
        $row = $this->db->fetchOne(
            "SELECT f.farmer_id, f.user_id, f.fullname, u.email, f.contact_no, f.status, u.account_status
             FROM farmers f
             JOIN users u ON u.user_id = f.user_id
             WHERE f.user_id = ? AND u.role = 'farmer'",
            'i',
            [Auth::id()]
        );
        if (!$row) {
            throw new InvalidArgumentException('Farmer profile not found.');
        }
        return $row;
    }

    private function nextHarvest(?string $cycleNext, ?string $lastHarvest): ?string
    {
        if (!empty($cycleNext)) {
            return $cycleNext;
        }
        if (empty($lastHarvest)) {
            return null;
        }
        return (new DateTime($lastHarvest))
            ->modify('+' . $this->cycleDays() . ' days')
            ->format('Y-m-d');
    }

    private function ownedFarm(int $farmId, int $farmerId): ?array
    {
        return $this->db->fetchOne(
            'SELECT farm_id, farm_name, farm_location, distance_to_mill, estimated_tons, last_harvest_date, status
             FROM farms WHERE farm_id = ? AND farmer_id = ?',
            'ii',
            [$farmId, $farmerId]
        );
    }

    private function assertFarmName(int $farmerId, string $name, int $exceptId): void
    {
        $duplicate = $this->db->fetchOne(
            'SELECT farm_id FROM farms WHERE farmer_id = ? AND farm_name = ? AND farm_id <> ?',
            'isi',
            [$farmerId, $name, $exceptId]
        );
        if ($duplicate) {
            throw new InvalidArgumentException('You already have a farm with that name.');
        }
    }

    private function insertFarm(int $farmerId, array $farm, string $status): void
    {
        $this->db->execute(
            'INSERT INTO farms (farmer_id, farm_name, farm_location, distance_to_mill, estimated_tons, last_harvest_date, status)
             VALUES (?, ?, ?, ?, ?, NULLIF(?, \'\'), ?)',
            'issssss',
            [$farmerId, $farm['farm_name'], $farm['farm_location'], $farm['distance_to_mill'], $farm['estimated_tons'], $farm['last_harvest_date'], $status]
        );
    }

    private function cycleDays(): int
    {
        $days = (int) ($this->db->setting('harvest_cycle_days', '20') ?? '20');
        return ($days >= 1 && $days <= 60) ? $days : 20;
    }

    private function scalar(string $sql, int $farmerId): int
    {
        $row = $this->db->fetchOne($sql, 'i', [$farmerId]);
        return (int) ($row['n'] ?? 0);
    }
}
