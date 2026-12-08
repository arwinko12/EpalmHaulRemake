<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Farmers';
$activeMenu = 'farmers';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="farmers-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>Name</th><th>Contact</th><th>Farms</th><th>Status</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="farmerModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="farmer-form">
            <div class="modal-header"><h5 class="modal-title">Farmer</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" name="farmer_id" id="farmer_id">
                <div class="form-group"><label>Full name</label><input name="fullname" id="fullname" class="form-control" required></div>
                <div class="form-group"><label>Contact</label><input name="contact_no" id="farmer_contact" class="form-control" required></div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="farmer_status" class="form-control">
                        <option value="active">Active</option>
                        <option value="pending">Pending</option>
                        <option value="inactive">Inactive</option>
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
<div class="modal fade" id="farmsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Farms for <span id="farms-owner"></span></h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <form id="admin-farm-form" class="border rounded p-3 mb-3">
                    <input type="hidden" name="farmer_id" id="farm_farmer_id">
                    <input type="hidden" name="farm_id" id="admin_farm_id" value="0">
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Farm name</label><input name="farm_name" id="admin_farm_name" class="form-control" required maxlength="100"></div>
                        <div class="form-group col-md-6"><label>Location</label><input name="farm_location" id="admin_farm_location" class="form-control" required maxlength="150"></div>
                        <div class="form-group col-md-3"><label>Km to mill</label><input name="distance_to_mill" id="admin_farm_distance" class="form-control" required></div>
                        <div class="form-group col-md-3"><label>Estimated tons</label><input name="estimated_tons" id="admin_farm_tons" class="form-control" required></div>
                        <div class="form-group col-md-3"><label>Last harvest</label><input type="date" name="last_harvest_date" id="admin_farm_last" class="form-control"></div>
                        <div class="form-group col-md-3">
                            <label>Status</label>
                            <select name="status" id="admin_farm_status" class="form-control">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit">Save farm</button>
                    <button class="btn btn-secondary" type="button" id="admin-farm-clear">Clear</button>
                </form>
                <table class="table table-sm table-bordered" id="admin-farms-table">
                    <thead><tr><th>Name</th><th>Location</th><th>Km</th><th>Tons</th><th>Last harvest</th><th>Next harvest</th><th>Status</th><th></th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
