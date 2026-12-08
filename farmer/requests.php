<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['farmer']);
$scriptFile = 'farmer.js';
$repo = new FarmerRepository();
$farms = array_values(array_filter($repo->listFarms(), static fn (array $farm): bool => $farm['status'] === 'active'));
$types = $repo->truckTypes();
$pageTitle = 'Hauling requests';
$activeMenu = 'requests';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header">
        <button class="btn btn-success" id="btn-request" <?= ($types && $farms) ? '' : 'disabled' ?>><i class="fas fa-plus"></i> New request</button>
        <?php if (!$farms) : ?><span class="text-muted ml-2">Add an active farm before submitting a request.</span><?php elseif (!$types) : ?><span class="text-muted ml-2">Ask the admin to add a truck before submitting a request.</span><?php endif; ?>
    </div>
    <div class="card-body">
        <table id="requests-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>ID</th><th>Preferred</th><th>Farm</th><th>Location</th><th>Tons</th><th>Truck type</th><th>Status</th><th>Remarks</th></tr></thead>
        </table>
    </div>
</div>
<div class="modal fade" id="requestModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="request-form">
            <div class="modal-header"><h5 class="modal-title">Hauling request</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <p class="text-muted">Each request uses one farm. If that farm has a last harvest date, approval schedules the haul on the <?= (int) (Database::getInstance()->setting('harvest_cycle_days', '20') ?? '20') ?>-day cycle.</p>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Farm</label>
                        <select name="farm_id" id="request_farm" class="form-control" required>
                            <option value="">Select</option>
                            <?php foreach ($farms as $farm) : ?>
                                <option value="<?= (int) $farm['farm_id'] ?>" data-tons="<?= e((string) $farm['estimated_tons']) ?>" data-location="<?= e($farm['farm_location']) ?>" data-km="<?= e((string) $farm['distance_to_mill']) ?>"><?= e($farm['farm_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-md-3"><label>Preferred date</label><input type="date" name="preferred_date" class="form-control" required></div>
                    <div class="form-group col-md-3"><label>Preferred time</label><input type="time" name="preferred_time" class="form-control" required></div>
                    <div class="form-group col-md-4"><label>Estimated FFB (tons)</label><input name="estimated_ffb_weight" id="request_tons" class="form-control" required></div>
                    <div class="form-group col-md-5"><label>Farm location</label><input id="request_location" class="form-control" readonly></div>
                    <div class="form-group col-md-3"><label>Distance to mill (km)</label><input id="request_km" class="form-control" readonly></div>
                    <div class="form-group col-md-6">
                        <label>Requested truck type</label>
                        <select name="requested_truck_type" class="form-control" required>
                            <option value="">Select</option>
                            <?php foreach ($types as $type) : ?>
                                <option value="<?= e($type['truck_type']) ?>"><?= e($type['truck_type']) ?> (up to <?= e((string) $type['capacity_tons']) ?> t)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-md-12"><label>Notes</label><textarea name="notes" class="form-control" maxlength="1000"></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Submit request</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
