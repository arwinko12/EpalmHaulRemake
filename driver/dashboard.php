<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['driver']);
$scriptFile = 'driver.js';
$dash = (new DriverRepository())->dashboard();
$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
$cards = [
    ['Open trips', $dash['counts']['open'], 'fas fa-route', 'bg-info', '/driver/schedules.php'],
    ['Today', $dash['counts']['today'], 'fas fa-calendar-day', 'bg-palm', '/driver/schedules.php'],
    ['Completed this month', $dash['counts']['completed_month'], 'fas fa-check-circle', 'bg-success', '/driver/history.php'],
    ['Unread notices', $dash['counts']['unread'], 'fas fa-bell', 'bg-warning', '/driver/notifications.php'],
];
?>
<div class="row">
    <?php foreach ($cards as [$label, $value, $icon, $bg, $href]) : ?>
    <div class="col-lg-3 col-6">
        <div class="small-box <?= e($bg) ?>">
            <div class="inner"><h3><?= (int) $value ?></h3><p><?= e($label) ?></p></div>
            <div class="icon"><i class="<?= e($icon) ?>"></i></div>
            <a href="<?= e(BASE_URL . $href) ?>" class="small-box-footer">Open <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<div class="card">
    <div class="card-header"><h3 class="card-title">Next assignment</h3></div>
    <div class="card-body">
        <?php if (!$dash['next']) : ?>
            <p class="text-muted mb-0">No open assignment. New trips appear here after the admin schedules you.</p>
        <?php else : $row = $dash['next']; ?>
            <p class="mb-1"><strong><?= e($row['hauling_date'] . ' ' . substr((string) $row['hauling_time'], 0, 5)) ?></strong> <?= badge_html($row['status']) ?></p>
            <p class="mb-1"><?= e($row['farmer_name']) ?> · <?= e($row['farm_location']) ?></p>
            <p class="mb-0">Truck <?= e($row['plate_number']) ?></p>
        <?php endif; ?>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
