<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['weighbridge']);
$scriptFile = 'weighbridge.js';
$pageTitle = 'Deliveries';
$activeMenu = 'deliveries';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="deliveries-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Haul</th><th>Farmer</th><th>Driver</th><th>Truck</th><th>Farm</th><th>Status</th><th>Arrival</th><th></th></tr></thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/ticket_views.php'; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
