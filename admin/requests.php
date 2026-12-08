<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Hauling Requests';
$activeMenu = 'requests';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="requests-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>ID</th><th>Farmer</th><th>Preferred</th><th>Location</th><th>Tons</th><th>Truck type</th><th>Status</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="reject-form">
            <div class="modal-header"><h5 class="modal-title">Reject request</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" id="reject_request_id">
                <div class="form-group"><label>Reason</label><textarea id="reject_remarks" class="form-control" required maxlength="255"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-danger">Reject</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
