<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['weighbridge', 'admin', 'farmer']);

$ticketId = (int) ($_GET['id'] ?? 0);
$ticket = $ticketId > 0
    ? Database::getInstance()->fetchOne(
        "SELECT st.ticket_id, st.farmer_id, st.ticket_number, st.date_harvested, st.grade_class,
                st.gross_weight, st.tare_weight, st.net_weight, st.plate_number, st.truck_type,
                st.farm_location, st.date_recorded, st.status,
                f.fullname AS farmer_name, fm.farm_name, d.fullname AS driver_name, enc.full_name AS weighed_by
         FROM scale_tickets st
         JOIN farmers f ON f.farmer_id = st.farmer_id
         JOIN farms fm ON fm.farm_id = st.farm_id
         JOIN deliveries dv ON dv.delivery_id = st.delivery_id
         JOIN hauling_schedules hs ON hs.schedule_id = dv.schedule_id
         JOIN drivers d ON d.driver_id = hs.driver_id
         LEFT JOIN users enc ON enc.user_id = st.encoded_by
         WHERE st.ticket_id = ?",
        'i',
        [$ticketId]
    )
    : null;

if (!$ticket) {
    http_response_code(404);
    echo 'Scale ticket not found.';
    exit;
}

if (Auth::role() === 'farmer') {
    $own = Database::getInstance()->fetchOne(
        'SELECT farmer_id FROM farmers WHERE user_id = ?',
        'i',
        [Auth::id()]
    );
    if (!$own || (int) $own['farmer_id'] !== (int) $ticket['farmer_id']) {
        http_response_code(403);
        echo 'You cannot view this ticket.';
        exit;
    }
}

$recorded = $ticket['date_recorded'] ? date('Y-m-d H:i', strtotime((string) $ticket['date_recorded'])) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Scale ticket <?= e((string) $ticket['ticket_number']) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <style>
        body { background: #eef2f0; color: #1f2d24; }
        .sheet { max-width: 800px; margin: 1.5rem auto; background: #fff; padding: 2rem 2.25rem; }
        .sheet h1 { letter-spacing: 0.04em; }
        .sig-line { border-top: 1px solid #222; margin-top: 3.5rem; padding-top: 0.45rem; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .sheet { margin: 0; max-width: none; padding: 0; }
        }
    </style>
</head>
<body>
<div class="no-print text-center my-3">
    <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
    <button type="button" class="btn btn-outline-secondary" onclick="window.close()">Close</button>
</div>
<div class="sheet">
    <div class="text-center mb-3">
        <img src="<?= e(BASE_URL) ?>/assets/img/kenram-logo.jpg" alt="Kenram Palm Oil" style="height:72px;width:auto;object-fit:cover;">
        <h1 class="h3 mt-2 mb-0"><?= e(APP_NAME) ?></h1>
        <p class="mb-0"><?= e(APP_ORG) ?></p>
        <h2 class="h4 mt-3 mb-0">Scale Ticket</h2>
    </div>
    <table class="table table-bordered mb-0">
        <tbody>
        <tr><th style="width:34%">Ticket number</th><td><?= e((string) $ticket['ticket_number']) ?></td></tr>
        <tr><th>Farmer name</th><td><?= e((string) $ticket['farmer_name']) ?></td></tr>
        <tr><th>Farm name</th><td><?= e((string) $ticket['farm_name']) ?></td></tr>
        <tr><th>Driver name</th><td><?= e((string) $ticket['driver_name']) ?></td></tr>
        <tr><th>Truck</th><td><?= e((string) $ticket['plate_number']) ?> · <?= e((string) $ticket['truck_type']) ?></td></tr>
        <tr><th>Date harvested</th><td><?= e((string) ($ticket['date_harvested'] ?? '')) ?></td></tr>
        <tr><th>Grade</th><td><?= e((string) ($ticket['grade_class'] ?? '')) ?></td></tr>
        <tr><th>Gross weight</th><td><?= e((string) $ticket['gross_weight']) ?> kg</td></tr>
        <tr><th>Tare weight</th><td><?= e((string) $ticket['tare_weight']) ?> kg</td></tr>
        <tr><th>Net weight</th><td><?= e((string) $ticket['net_weight']) ?> kg</td></tr>
        <tr><th>Weighbridge operator</th><td><?= e((string) ($ticket['weighed_by'] ?? '')) ?></td></tr>
        <tr><th>Date and time recorded</th><td><?= e($recorded) ?></td></tr>
        </tbody>
    </table>
    <div class="row">
        <div class="col-6">
            <div class="sig-line">
                Operator signature<br>
                <span class="text-muted"><?= e((string) ($ticket['weighed_by'] ?? '')) ?></span>
            </div>
        </div>
        <div class="col-6">
            <div class="sig-line">Farmer / driver signature</div>
        </div>
    </div>
</div>
</body>
</html>
