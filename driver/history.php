<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['driver']);
$scriptFile = 'driver.js';
$pageTitle = 'Trip history';
$activeMenu = 'history';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="history-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Haul</th><th>Farmer</th><th>Farm</th><th>Truck</th><th>Departure</th><th>Arrival</th><th>Status</th></tr></thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
