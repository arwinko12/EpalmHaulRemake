<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);

$dash = (new AdminRepository())->dashboard(Auth::id());
$counts = $dash['counts'];
$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';

$cards = [
    ['Pending requests', $counts['pending_requests'], 'fas fa-file-signature', 'bg-warning', '/admin/requests.php'],
    ['Hauls today', $counts['schedules_today'], 'fas fa-calendar-day', 'bg-palm', '/admin/schedules.php'],
    ['Open deliveries', $counts['active_deliveries'], 'fas fa-route', 'bg-info', '/admin/deliveries.php'],
    ['Available drivers', $counts['available_drivers'], 'fas fa-id-badge', 'bg-success', '/admin/drivers.php'],
    ['Available trucks', $counts['available_trucks'], 'fas fa-truck', 'bg-primary', '/admin/trucks.php'],
    ['Completed this month', $counts['completed_month'], 'fas fa-check-circle', 'bg-secondary', '/admin/schedules.php'],
    ['Active farmers', $counts['farmers'], 'fas fa-seedling', 'bg-olive', '/admin/farmers.php'],
    ['Trucks in maintenance', $counts['trucks_maintenance'], 'fas fa-tools', 'bg-dark', '/admin/trucks.php'],
];
?>
<div class="row">
    <?php foreach ($cards as [$label, $value, $icon, $bg, $href]) : ?>
    <div class="col-lg-3 col-6">
        <div class="small-box <?= e($bg) ?>">
            <div class="inner">
                <h3><?= (int) $value ?></h3>
                <p><?= e($label) ?></p>
            </div>
            <div class="icon"><i class="<?= e($icon) ?>"></i></div>
            <a href="<?= e(BASE_URL . $href) ?>" class="small-box-footer">Open <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Latest hauling requests</h3></div>
            <div class="card-body table-responsive p-0">
                <table class="table table-striped mb-0">
                    <thead><tr><th>Farmer</th><th>Preferred</th><th>Tons</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (!$dash['recentRequests']) : ?>
                        <tr><td colspan="4" class="text-muted">No hauling requests yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($dash['recentRequests'] as $row) : ?>
                        <tr>
                            <td><?= e($row['fullname']) ?></td>
                            <td><?= e($row['preferred_date'] . ' ' . substr((string) $row['preferred_time'], 0, 5)) ?></td>
                            <td><?= e($row['estimated_ffb_weight']) ?></td>
                            <td><?= badge_html($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Latest schedules</h3></div>
            <div class="card-body table-responsive p-0">
                <table class="table table-striped mb-0">
                    <thead><tr><th>Farmer</th><th>Driver / truck</th><th>Haul</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (!$dash['recentSchedules']) : ?>
                        <tr><td colspan="4" class="text-muted">No schedules yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($dash['recentSchedules'] as $row) : ?>
                        <tr>
                            <td><?= e($row['farmer_name']) ?></td>
                            <td><?= e($row['driver_name']) ?><br><span class="text-muted"><?= e($row['plate_number']) ?></span></td>
                            <td><?= e($row['hauling_date'] . ' ' . substr((string) $row['hauling_time'], 0, 5)) ?></td>
                            <td><?= badge_html($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
