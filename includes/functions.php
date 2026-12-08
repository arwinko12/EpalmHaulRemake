<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function json_out(array $payload, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    $known = (string) ($_SESSION['csrf_token'] ?? '');
    if ($known === '' || !hash_equals($known, $sent)) {
        json_out(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.'], 403);
    }
}

function post_string(string $key, int $max = 255): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if (mb_strlen($value) > $max) {
        throw new InvalidArgumentException(ucfirst(str_replace('_', ' ', $key)) . ' is too long.');
    }
    return $value;
}

function require_fields(array $keys): void
{
    foreach ($keys as $key) {
        if (trim((string) ($_POST[$key] ?? '')) === '') {
            throw new InvalidArgumentException(ucfirst(str_replace('_', ' ', $key)) . ' is required.');
        }
    }
}

function farm_fields(): array
{
    $name = post_string('farm_name', 100);
    $location = post_string('farm_location', 150);
    $distance = valid_decimal(post_string('distance_to_mill', 20), 'Distance to mill');
    $tons = valid_decimal(post_string('estimated_tons', 20), 'Estimated tons', 0.01);
    $last = trim((string) ($_POST['last_harvest_date'] ?? ''));
    require_fields(['farm_name', 'farm_location']);
    return [
        'farm_name' => $name,
        'farm_location' => $location,
        'distance_to_mill' => $distance,
        'estimated_tons' => $tons,
        'last_harvest_date' => $last === '' ? '' : valid_date($last),
    ];
}

function valid_date(string $value): string
{
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    if (!$dt || $dt->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException('Enter a valid date.');
    }
    return $value;
}

function valid_time(string $value): string
{
    if (preg_match('/^\d{2}:\d{2}$/', $value)) {
        $value .= ':00';
    }
    $dt = DateTime::createFromFormat('H:i:s', $value);
    if (!$dt || $dt->format('H:i:s') !== $value) {
        throw new InvalidArgumentException('Enter a valid time.');
    }
    return $value;
}

function valid_decimal(string $value, string $label, float $min = 0): string
{
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
        throw new InvalidArgumentException($label . ' must be a number with up to 2 decimal places.');
    }
    if ((float) $value < $min) {
        throw new InvalidArgumentException($label . ' must be at least ' . $min . '.');
    }
    return $value;
}

function valid_email(string $value): string
{
    $email = filter_var($value, FILTER_VALIDATE_EMAIL);
    if ($email === false || mb_strlen($value) > 100) {
        throw new InvalidArgumentException('Enter a valid email address.');
    }
    return strtolower($value);
}

function valid_contact(string $value): string
{
    if (!preg_match('/^[0-9+\-\s]{7,20}$/', $value)) {
        throw new InvalidArgumentException('Enter a valid contact number.');
    }
    return $value;
}

function enum_value(string $value, array $allowed, string $label): string
{
    if (!in_array($value, $allowed, true)) {
        throw new InvalidArgumentException('Select a valid ' . $label . '.');
    }
    return $value;
}

function redirect(string $path): never
{
    header('Location: ' . BASE_URL . $path);
    exit;
}

function home_for(string $role): ?string
{
    return match ($role) {
        'admin' => '/admin/dashboard.php',
        'farmer' => '/farmer/dashboard.php',
        'driver' => '/driver/dashboard.php',
        'weighbridge' => '/weighbridge/dashboard.php',
        default => null,
    };
}

function role_api(string $role): string
{
    return match ($role) {
        'farmer' => '/ajax/farmer.php',
        'driver' => '/ajax/driver.php',
        'weighbridge' => '/ajax/weighbridge.php',
        default => '/ajax/admin.php',
    };
}

function role_notifications(string $role): string
{
    return match ($role) {
        'farmer' => '/farmer/notifications.php',
        'driver' => '/driver/notifications.php',
        'weighbridge' => '/weighbridge/notifications.php',
        default => '/admin/notifications.php',
    };
}

function menu_for(string $role): array
{
    return match ($role) {
        'farmer' => [
            'dashboard' => ['Dashboard', 'fas fa-tachometer-alt', '/farmer/dashboard.php'],
            'profile' => ['Profile and farms', 'fas fa-user', '/farmer/profile.php'],
            'requests' => ['Hauling requests', 'fas fa-file-signature', '/farmer/requests.php'],
            'schedules' => ['Schedules', 'fas fa-calendar-check', '/farmer/schedules.php'],
            'deliveries' => ['Deliveries', 'fas fa-route', '/farmer/deliveries.php'],
            'tickets' => ['Scale tickets', 'fas fa-balance-scale', '/farmer/tickets.php'],
            'notifications' => ['Notifications', 'fas fa-bell', '/farmer/notifications.php'],
        ],
        'driver' => [
            'dashboard' => ['Dashboard', 'fas fa-tachometer-alt', '/driver/dashboard.php'],
            'schedules' => ['Assignments', 'fas fa-calendar-check', '/driver/schedules.php'],
            'history' => ['Trip history', 'fas fa-history', '/driver/history.php'],
            'notifications' => ['Notifications', 'fas fa-bell', '/driver/notifications.php'],
        ],
        'weighbridge' => [
            'dashboard' => ['Dashboard', 'fas fa-tachometer-alt', '/weighbridge/dashboard.php'],
            'deliveries' => ['Deliveries', 'fas fa-route', '/weighbridge/deliveries.php'],
            'tickets' => ['Scale tickets', 'fas fa-balance-scale', '/weighbridge/tickets.php'],
            'history' => ['History', 'fas fa-history', '/weighbridge/history.php'],
            'notifications' => ['Notifications', 'fas fa-bell', '/weighbridge/notifications.php'],
        ],
        default => [
            'dashboard' => ['Dashboard', 'fas fa-tachometer-alt', '/admin/dashboard.php'],
            'users' => ['Users', 'fas fa-users', '/admin/users.php'],
            'farmers' => ['Farmers', 'fas fa-seedling', '/admin/farmers.php'],
            'requests' => ['Hauling Requests', 'fas fa-file-signature', '/admin/requests.php'],
            'schedules' => ['Schedules', 'fas fa-calendar-check', '/admin/schedules.php'],
            'drivers' => ['Drivers', 'fas fa-id-badge', '/admin/drivers.php'],
            'trucks' => ['Trucks', 'fas fa-truck', '/admin/trucks.php'],
            'deliveries' => ['Deliveries', 'fas fa-route', '/admin/deliveries.php'],
            'tickets' => ['Scale Tickets', 'fas fa-balance-scale', '/admin/tickets.php'],
            'notifications' => ['Notifications', 'fas fa-bell', '/admin/notifications.php'],
            'reports' => ['Reports', 'fas fa-chart-bar', '/admin/reports.php'],
            'settings' => ['Rates', 'fas fa-sliders-h', '/admin/settings.php'],
        ],
    };
}

function status_label(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

function badge_html(string $status): string
{
    $classes = [
        'pending' => 'warning',
        'approved' => 'info',
        'scheduled' => 'primary',
        'rejected' => 'danger',
        'completed' => 'success',
        'cancelled' => 'secondary',
        'available' => 'success',
        'assigned' => 'info',
        'unavailable' => 'warning',
        'inactive' => 'secondary',
        'under_maintenance' => 'dark',
        'in_transit' => 'info',
        'arrived' => 'primary',
        'delivered' => 'success',
        'active' => 'success',
        'draft' => 'secondary',
        'computed' => 'info',
        'sent' => 'success',
        'unread' => 'warning',
        'read' => 'secondary',
    ];
    $class = $classes[$status] ?? 'secondary';
    return '<span class="badge badge-' . $class . '">' . e(status_label($status)) . '</span>';
}
