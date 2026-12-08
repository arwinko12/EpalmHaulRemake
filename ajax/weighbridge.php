<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}

Auth::requireAjax(['weighbridge']);
csrf_check();

$action = (string) ($_POST['action'] ?? '');
$repo = new WeighbridgeRepository();

try {
    $result = match ($action) {
        'deliveries' => ['data' => $repo->openDeliveries()],
        'arrival' => $repo->recordArrival((int) ($_POST['delivery_id'] ?? 0)),
        'tickets' => ['data' => $repo->listTickets()],
        'history' => $repo->history(),
        'next_ticket_number' => $repo->nextTicketNumber(),
        'preview' => $repo->preview(),
        'ticket_save' => $repo->saveTicket(),
        'ticket_send' => $repo->sendTicket((int) ($_POST['ticket_id'] ?? 0)),
        'notifications' => ['data' => $repo->listNotifications()],
        'notification_read' => $repo->markNotification((int) ($_POST['notification_id'] ?? 0)),
        'notifications_read_all' => $repo->markAllRead(),
        default => throw new InvalidArgumentException('Unknown action.'),
    };
} catch (InvalidArgumentException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Weighbridge action failed [' . $action . ']: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'The action could not be completed.'], 500);
}

json_out(['success' => true] + $result);
