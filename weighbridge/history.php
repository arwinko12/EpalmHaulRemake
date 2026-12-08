<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['weighbridge']);
$scriptFile = 'weighbridge.js';
$pageTitle = 'History';
$activeMenu = 'history';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header"><h3 class="card-title">Delivery history</h3></div>
    <div class="card-body">
        <table id="delivery-history" class="table table-bordered table-striped w-100">
            <thead><tr><th>Date</th><th>Farmer</th><th>Driver</th><th>Truck</th><th>Departure</th><th>Arrival</th><th>Status</th><th></th></tr></thead>
        </table>
    </div>
</div>
<div class="card">
    <div class="card-header"><h3 class="card-title">Weighing history</h3></div>
    <div class="card-body">
        <table id="ticket-history" class="table table-bordered table-striped w-100">
            <thead><tr><th>Ticket</th><th>Farmer</th><th>Net kg</th><th>Deductions</th><th>Net payable</th><th>Status</th><th></th></tr></thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/ticket_views.php'; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
