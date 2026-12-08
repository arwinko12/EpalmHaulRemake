<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}

Auth::requireAjax(['driver']);
csrf_check();

$action = (string) ($_POST['action'] ?? '');
$repo = new DriverRepository();

try {
    $result = match ($action) {
        'assignments' => ['data' => $repo->assignments()],
        'history' => ['data' => $repo->history()],
        'status' => $repo->updateStatus((int) ($_POST['schedule_id'] ?? 0), (string) ($_POST['status'] ?? ''), (string) ($_POST['remarks'] ?? '')),
        'notifications' => ['data' => $repo->listNotifications()],
        'notification_read' => $repo->markNotification((int) ($_POST['notification_id'] ?? 0)),
        'notifications_read_all' => $repo->markAllRead(),
        default => throw new InvalidArgumentException('Unknown action.'),
    };
} catch (InvalidArgumentException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Driver action failed [' . $action . ']: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'The action could not be completed.'], 500);
}

json_out(['success' => true] + $result);
