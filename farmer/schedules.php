<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['farmer']);
$scriptFile = 'farmer.js';
$pageTitle = 'Schedules';
$activeMenu = 'schedules';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="schedules-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Harvest</th><th>Haul</th><th>Location</th><th>Driver</th><th>Contact</th><th>Truck</th><th>Tons</th><th>Status</th></tr></thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
