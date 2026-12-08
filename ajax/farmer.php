<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}

Auth::requireAjax(['farmer']);
csrf_check();

$action = (string) ($_POST['action'] ?? '');
$repo = new FarmerRepository();

try {
    $result = match ($action) {
        'profile' => ['data' => $repo->profile()],
        'profile_save' => $repo->saveProfile(),
        'farms' => ['data' => $repo->listFarms()],
        'farm_save' => $repo->saveFarm(),
        'truck_types' => ['data' => $repo->truckTypes()],
        'requests' => ['data' => $repo->listRequests()],
        'request_save' => $repo->submitRequest(),
        'schedules' => ['data' => $repo->listSchedules()],
        'deliveries' => ['data' => $repo->listDeliveries()],
        'tracking' => ['data' => $repo->tracking((int) ($_POST['schedule_id'] ?? 0))],
        'tickets' => ['data' => $repo->listTickets()],
        'notifications' => ['data' => $repo->listNotifications()],
        'notification_read' => $repo->markNotification((int) ($_POST['notification_id'] ?? 0)),
        'notifications_read_all' => $repo->markAllRead(),
        default => throw new InvalidArgumentException('Unknown action.'),
    };
} catch (InvalidArgumentException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Farmer action failed [' . $action . ']: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'The action could not be completed.'], 500);
}

json_out(['success' => true] + $result);
