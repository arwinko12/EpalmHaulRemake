<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Trucks';
$activeMenu = 'trucks';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header">
        <button class="btn btn-success" id="btn-truck-add"><i class="fas fa-plus"></i> Add truck</button>
    </div>
    <div class="card-body">
        <table id="trucks-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>Plate</th><th>Type</th><th>Capacity (t)</th><th>Last maintenance</th><th>Trips</th><th>Status</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="truckModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="truck-form">
            <div class="modal-header"><h5 class="modal-title">Truck</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" name="truck_id" id="truck_id" value="0">
                <div class="form-group"><label>Plate number</label><input name="plate_number" id="plate_number" class="form-control" required></div>
                <div class="form-group"><label>Truck type</label><input name="truck_type" id="truck_type" class="form-control" required placeholder="Example: 6-wheeler"></div>
                <div class="form-group"><label>Capacity (tons)</label><input name="capacity_tons" id="capacity_tons" class="form-control" required></div>
                <div class="form-group"><label>Last maintenance</label><input type="date" name="last_maintenance" id="last_maintenance" class="form-control"></div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="availability_status" id="truck_status" class="form-control">
                        <option value="available">Available</option>
                        <option value="assigned">Assigned</option>
                        <option value="under_maintenance">Under maintenance</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
<div class="modal fade" id="maintenanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Maintenance history</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <form id="maintenance-form" class="form-row align-items-end">
                    <input type="hidden" id="maintenance_truck_id">
                    <div class="form-group col-md-3"><label>Date</label><input type="date" id="maintenance_date" class="form-control" required></div>
                    <div class="form-group col-md-6"><label>Description</label><input id="maintenance_description" class="form-control" required maxlength="255"></div>
                    <div class="form-group col-md-3"><button class="btn btn-primary btn-block" type="submit">Add</button></div>
                </form>
                <table class="table table-sm" id="maintenance-table">
                    <thead><tr><th>Date</th><th>Description</th><th>Recorded by</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
