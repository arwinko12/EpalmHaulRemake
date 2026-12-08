<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['weighbridge']);
$scriptFile = 'weighbridge.js';
$counts = (new WeighbridgeRepository())->dashboard();
$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
$cards = [
    ['Waiting for arrival', $counts['waiting'], 'fas fa-truck', 'bg-warning', '/weighbridge/deliveries.php'],
    ['Ready to weigh', $counts['ready'], 'fas fa-balance-scale', 'bg-info', '/weighbridge/tickets.php'],
    ['Tickets sent today', $counts['sent_today'], 'fas fa-check-circle', 'bg-success', '/weighbridge/history.php'],
];
?>
<div class="row">
    <?php foreach ($cards as [$label, $value, $icon, $bg, $href]) : ?>
    <div class="col-lg-4">
        <div class="small-box <?= e($bg) ?>">
            <div class="inner"><h3><?= (int) $value ?></h3><p><?= e($label) ?></p></div>
            <div class="icon"><i class="<?= e($icon) ?>"></i></div>
            <a href="<?= e(BASE_URL . $href) ?>" class="small-box-footer">Open <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<p class="text-muted">Net weight is gross minus tare. Tare must be lower than gross, and the net weight must be greater than zero. Payment uses the grade price, loyalty bonus, quality bonus, and haulage rate saved by the admin.</p>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
