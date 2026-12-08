<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}

Auth::requireAjax(['admin']);
csrf_check();

$action = (string) ($_POST['action'] ?? '');
$repo = new AdminRepository();
$scheduler = new Scheduler();

try {
    $result = match ($action) {
        'users' => ['data' => $repo->listUsers()],
        'user_get' => ['data' => $repo->getUser((int) ($_POST['user_id'] ?? 0))],
        'user_save' => $repo->saveUser(Auth::id()),
        'farmers' => ['data' => $repo->listFarmers()],
        'farmer_save' => $repo->saveFarmer(),
        'farms' => ['data' => $repo->listFarms((int) ($_POST['farmer_id'] ?? 0))],
        'farm_save' => $repo->saveFarm(),
        'drivers' => ['data' => $repo->listDrivers()],
        'driver_availability' => $repo->saveDriverAvailability(),
        'trucks' => ['data' => $repo->listTrucks()],
        'truck_save' => $repo->saveTruck(),
        'maintenance' => ['data' => $repo->listMaintenance((int) ($_POST['truck_id'] ?? 0))],
        'maintenance_save' => $repo->saveMaintenance(Auth::id()),
        'requests' => ['data' => $repo->listRequests()],
        'approve_request' => $scheduler->approve((int) ($_POST['request_id'] ?? 0), Auth::id()),
        'reject_request' => $scheduler->reject((int) ($_POST['request_id'] ?? 0), Auth::id(), (string) ($_POST['remarks'] ?? '')),
        'schedules' => ['data' => $repo->listSchedules()],
        'assignment_options' => $scheduler->assignmentOptions((int) ($_POST['schedule_id'] ?? 0)),
        'reassign' => $scheduler->reassign((int) ($_POST['schedule_id'] ?? 0), (int) ($_POST['driver_id'] ?? 0), (int) ($_POST['truck_id'] ?? 0), Auth::id()),
        'cancel_schedule' => $scheduler->cancel((int) ($_POST['schedule_id'] ?? 0), Auth::id(), (string) ($_POST['remarks'] ?? '')),
        'deliveries' => ['data' => $repo->listDeliveries()],
        'tracking' => ['data' => $repo->tracking((int) ($_POST['schedule_id'] ?? 0))],
        'tickets' => ['data' => $repo->listTickets()],
        'notifications' => ['data' => $repo->listNotifications()],
        'notification_read' => $repo->markNotification((int) ($_POST['notification_id'] ?? 0), Auth::id()),
        'notifications_read_all' => $repo->markAllRead(Auth::id()),
        'notification_delete' => $repo->deleteNotification((int) ($_POST['notification_id'] ?? 0)),
        'settings_save' => $repo->saveSettings(),
        'report' => ['data' => $repo->report((string) ($_POST['report'] ?? ''), trim((string) ($_POST['date_from'] ?? '')), trim((string) ($_POST['date_to'] ?? '')))],
        default => throw new InvalidArgumentException('Unknown action.'),
    };
} catch (InvalidArgumentException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Admin action failed [' . $action . ']: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'The action could not be completed.'], 500);
}

if (array_key_exists('success', $result)) {
    json_out($result, $result['success'] ? 200 : 422);
}

json_out(['success' => true] + $result);
