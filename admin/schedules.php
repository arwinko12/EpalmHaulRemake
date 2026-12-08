<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Schedules';
$activeMenu = 'schedules';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="schedules-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>ID</th><th>Farmer</th><th>Haul</th><th>Driver</th><th>Truck</th><th>Tons</th><th>Status</th><th>Note</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="assignModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="assign-form">
            <div class="modal-header"><h5 class="modal-title">Change assignment</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" id="assign_schedule_id">
                <input type="hidden" id="assign_requested_type">
                <p class="text-muted" id="assign-summary"></p>
                <div class="form-group"><label>Driver</label><select id="assign_driver" class="form-control" required></select></div>
                <div class="form-group"><label>Truck</label><select id="assign_truck" class="form-control" required></select></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Save assignment</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
