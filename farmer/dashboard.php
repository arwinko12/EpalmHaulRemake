<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['farmer']);
$scriptFile = 'farmer.js';
$dash = (new FarmerRepository())->dashboard();
$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require dirname(__DIR__) . '/includes/header.php';
$cards = [
    ['Pending requests', $dash['counts']['pending'], 'fas fa-file-signature', 'bg-warning', '/farmer/requests.php'],
    ['Open schedules', $dash['counts']['scheduled'], 'fas fa-calendar-check', 'bg-palm', '/farmer/schedules.php'],
    ['Open deliveries', $dash['counts']['deliveries'], 'fas fa-route', 'bg-info', '/farmer/deliveries.php'],
];
?>
<div class="row">
    <div class="col-lg-4">
        <div class="card card-outline card-success">
            <div class="card-header"><h3 class="card-title">Next harvest</h3></div>
            <div class="card-body">
                <?php if ($dash['next_farm']) : ?>
                    <h2 class="mb-1"><?= e($dash['next_farm']['next_harvest_date']) ?></h2>
                    <p class="mb-0 text-muted"><?= e($dash['next_farm']['farm_name']) ?> · <?= (int) $dash['cycle_days'] ?>-day harvest cycle<?= $dash['next_farm']['last_harvest_date'] ? ' from ' . e($dash['next_farm']['last_harvest_date']) : '' ?>.</p>
                <?php else : ?>
                    <p class="mb-0">No harvest date yet. Add a last harvest date on a farm, or submit a hauling request.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="row">
            <?php foreach ($cards as [$label, $value, $icon, $bg, $href]) : ?>
            <div class="col-md-4">
                <div class="small-box <?= e($bg) ?>">
                    <div class="inner"><h3><?= (int) $value ?></h3><p><?= e($label) ?></p></div>
                    <div class="icon"><i class="<?= e($icon) ?>"></i></div>
                    <a href="<?= e(BASE_URL . $href) ?>" class="small-box-footer">Open <i class="fas fa-arrow-circle-right"></i></a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-header"><h3 class="card-title">Farms</h3></div>
    <div class="card-body p-0">
        <table class="table table-striped mb-0">
            <thead><tr><th>Farm</th><th>Location</th><th>Last harvest</th><th>Next harvest</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (!$dash['farms']) : ?>
                <tr><td colspan="5" class="text-muted">No farms yet. Add one from Profile and farms.</td></tr>
            <?php else : foreach ($dash['farms'] as $farm) : ?>
                <tr>
                    <td><?= e($farm['farm_name']) ?></td>
                    <td><?= e($farm['farm_location']) ?></td>
                    <td><?= e((string) ($farm['last_harvest_date'] ?? '')) ?></td>
                    <td><?= e((string) ($farm['next_harvest_date'] ?? '')) ?></td>
                    <td><?= badge_html($farm['status']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Next assigned haul</h3></div>
            <div class="card-body">
                <?php if (!$dash['upcoming']) : ?>
                    <p class="text-muted mb-0">No open schedule. A schedule appears after the admin approves a request.</p>
                <?php else : $row = $dash['upcoming']; ?>
                    <p class="mb-1"><strong><?= e($row['hauling_date'] . ' ' . substr((string) $row['hauling_time'], 0, 5)) ?></strong></p>
                    <p class="mb-1"><?= e($row['farm_location']) ?></p>
                    <p class="mb-1">Driver <?= e($row['driver_name']) ?> · Truck <?= e($row['plate_number']) ?></p>
                    <p class="mb-0"><?= badge_html($row['status']) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Latest scale ticket</h3></div>
            <div class="card-body">
                <?php if (!$dash['latest_ticket']) : ?>
                    <p class="text-muted mb-0">No scale ticket yet. The weighbridge creates one after the truck arrives.</p>
                <?php else : $ticket = $dash['latest_ticket']; ?>
                    <p class="mb-1">Ticket <?= e($ticket['ticket_number']) ?> · Net <?= e((string) $ticket['net_weight']) ?> kg</p>
                    <p class="mb-1">Net payable: <strong><?= $ticket['net_payable'] !== null ? e((string) $ticket['net_payable']) : 'Not computed yet' ?></strong></p>
                    <p class="mb-0"><?= badge_html($ticket['status']) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
