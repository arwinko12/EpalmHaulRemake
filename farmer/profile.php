<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['farmer']);
$scriptFile = 'farmer.js';
$profile = (new FarmerRepository())->profile();
$pageTitle = 'Profile and farms';
$activeMenu = 'profile';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header"><h3 class="card-title">Account</h3></div>
    <form class="card-body" id="profile-form">
        <div class="form-row">
            <div class="form-group col-md-6"><label>Full name</label><input name="fullname" class="form-control" required maxlength="100" value="<?= e($profile['fullname']) ?>"></div>
            <div class="form-group col-md-6"><label>Email</label><input type="email" name="email" class="form-control" required maxlength="100" value="<?= e($profile['email']) ?>"></div>
            <div class="form-group col-md-4"><label>Contact</label><input name="contact_no" class="form-control" required maxlength="20" value="<?= e($profile['contact_no']) ?>"></div>
            <div class="form-group col-md-4"><label>New password</label><input type="password" name="password" class="form-control" autocomplete="new-password" minlength="8"><small class="text-muted">Leave blank to keep the current password.</small></div>
            <div class="form-group col-md-4"><label>Confirm password</label><input type="password" name="password_confirm" class="form-control" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary" type="submit">Save profile</button>
    </form>
</div>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Farms</h3>
        <button class="btn btn-success btn-sm float-right" id="btn-farm-add" type="button"><i class="fas fa-plus"></i> Add farm</button>
    </div>
    <div class="card-body">
        <table id="farms-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Name</th><th>Location</th><th>Km</th><th>Tons</th><th>Last harvest</th><th>Next harvest</th><th>Status</th><th></th></tr></thead>
        </table>
    </div>
</div>
<div class="modal fade" id="farmModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="farm-form">
            <div class="modal-header"><h5 class="modal-title">Farm</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" name="farm_id" id="farm_id" value="0">
                <div class="form-group"><label>Farm name</label><input name="farm_name" id="farm_name" class="form-control" required maxlength="100"></div>
                <div class="form-group"><label>Location</label><input name="farm_location" id="farm_location" class="form-control" required maxlength="150"></div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Distance to mill (km)</label><input name="distance_to_mill" id="distance_to_mill" class="form-control" required></div>
                    <div class="form-group col-md-6"><label>Estimated tons</label><input name="estimated_tons" id="estimated_tons" class="form-control" required></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Last harvest date</label><input type="date" name="last_harvest_date" id="last_harvest_date" class="form-control"></div>
                    <div class="form-group col-md-6">
                        <label>Status</label>
                        <select name="status" id="farm_status" class="form-control">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Save farm</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
