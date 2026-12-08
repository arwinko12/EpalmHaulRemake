<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['weighbridge']);
$scriptFile = 'weighbridge.js';
$pageTitle = 'Scale tickets';
$activeMenu = 'tickets';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header"><h3 class="card-title">Arrived hauls</h3></div>
    <div class="card-body">
        <table id="open-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Haul</th><th>Farmer</th><th>Truck</th><th>Km</th><th>Arrival</th><th>Ticket</th><th></th></tr></thead>
        </table>
    </div>
</div>
<div class="card">
    <div class="card-header"><h3 class="card-title">Recorded scale tickets</h3></div>
    <div class="card-body">
        <table id="tickets-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr>
                <th>Ticket</th><th>Farmer</th><th>Farm</th><th>Harvested</th><th>Grade</th>
                <th>Gross</th><th>Tare</th><th>Net</th><th>Driver</th><th>Truck</th>
                <th>Weighed by</th><th>Recorded</th><th></th>
            </tr>
            </thead>
        </table>
    </div>
</div>
<div class="modal fade" id="ticketModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="ticket-form">
            <div class="modal-header"><h5 class="modal-title">Scale ticket</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body">
                <input type="hidden" name="ticket_id" id="ticket_id" value="0">
                <input type="hidden" name="delivery_id" id="delivery_id">
                <input type="hidden" name="distance" id="distance">
                <table class="table table-sm table-bordered mb-3">
                    <tbody>
                    <tr><th>Schedule</th><td id="ctx-schedule"></td><th>Farmer</th><td id="ctx-farmer"></td></tr>
                    <tr><th>Farm</th><td id="ctx-farm"></td><th>Driver</th><td id="ctx-driver"></td></tr>
                    <tr><th>Truck</th><td id="ctx-truck" colspan="3"></td></tr>
                    </tbody>
                </table>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Ticket number</label><input name="ticket_number" id="ticket_number" class="form-control" readonly></div>
                    <div class="form-group col-md-4"><label>Date harvested</label><input type="date" name="date_harvested" id="date_harvested" class="form-control" required></div>
                    <div class="form-group col-md-4">
                        <label>Grade</label>
                        <select name="grade_class" id="grade_class" class="form-control" required>
                            <option value="A">A</option>
                            <option value="B">B</option>
                            <option value="C">C</option>
                        </select>
                    </div>
                    <div class="form-group col-md-4"><label>Gross weight (kg)</label><input name="gross_weight" id="gross_weight" class="form-control" inputmode="decimal" required></div>
                    <div class="form-group col-md-4"><label>Tare weight (kg)</label><input name="tare_weight" id="tare_weight" class="form-control" inputmode="decimal" required></div>
                    <div class="form-group col-md-4"><label>Net weight (kg)</label><input id="net_weight" class="form-control" readonly tabindex="-1"></div>
                </div>
                <div id="breakdown" class="d-none">
                    <table class="table table-sm" id="breakdown-table"></table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="btn-preview">Calculate</button>
                <button type="submit" class="btn btn-primary">Save ticket</button>
                <button type="button" class="btn btn-success d-none" id="btn-send">Send to farmer</button>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/ticket_views.php'; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
