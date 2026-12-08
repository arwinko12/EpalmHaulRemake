<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Deliveries';
$activeMenu = 'deliveries';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="deliveries-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>ID</th><th>Farmer</th><th>Driver</th><th>Truck</th><th>Haul</th><th>Departure</th><th>Arrival</th><th>Status</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="trackModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Delivery tracking</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body" id="track-body"></div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
