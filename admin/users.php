<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Users';
$activeMenu = 'users';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header">
        <button class="btn btn-success" id="btn-user-add"><i class="fas fa-plus"></i> Add user</button>
    </div>
    <div class="card-body">
        <table id="users-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Contact</th><th>Status</th><th>Created</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="user-form">
            <div class="modal-header"><h5 class="modal-title">User</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" name="user_id" id="user_id" value="0">
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Full name</label><input name="full_name" id="full_name" class="form-control" required maxlength="100"></div>
                    <div class="form-group col-md-6"><label>Email</label><input type="email" name="email" id="email" class="form-control" required maxlength="100"></div>
                    <div class="form-group col-md-4"><label>Contact</label><input name="contact_no" id="contact_no" class="form-control" required maxlength="20"></div>
                    <div class="form-group col-md-4">
                        <label>Role</label>
                        <select name="role" id="role" class="form-control" required>
                            <option value="admin">Admin</option>
                            <option value="farmer">Farmer</option>
                            <option value="driver">Driver</option>
                            <option value="weighbridge">Weighbridge operator</option>
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label>Account status</label>
                        <select name="account_status" id="account_status" class="form-control">
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="form-group col-md-6"><label>Password</label><input type="password" name="password" id="password" class="form-control" minlength="8" autocomplete="new-password"><small class="text-muted" id="password-hint">At least 8 characters.</small></div>
                    <div class="form-group col-md-6"><label>Confirm password</label><input type="password" name="password_confirm" id="password_confirm" class="form-control" autocomplete="new-password"></div>
                </div>
                <div id="farm-fields" class="border rounded p-3">
                    <h6>First farm</h6>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Farm name</label><input name="farm_name" id="farm_name" class="form-control" maxlength="100"></div>
                        <div class="form-group col-md-6"><label>Farm location</label><input name="farm_location" id="farm_location" class="form-control" maxlength="150"></div>
                        <div class="form-group col-md-3"><label>Distance to mill (km)</label><input name="distance_to_mill" id="distance_to_mill" class="form-control"></div>
                        <div class="form-group col-md-3"><label>Estimated tons</label><input name="estimated_tons" id="estimated_tons" class="form-control"></div>
                        <div class="form-group col-md-4"><label>Last harvest date</label><input type="date" name="last_harvest_date" id="last_harvest_date" class="form-control"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
