<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['farmer']);
$scriptFile = 'farmer.js';
$pageTitle = 'Scale tickets';
$activeMenu = 'tickets';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="tickets-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Ticket</th><th>Registered</th><th>Grade</th><th>Net kg</th><th>Deductions</th><th>Net payable</th><th></th></tr></thead>
        </table>
    </div>
</div>
<div class="modal fade" id="ticketModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Scale ticket</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body" id="ticket-body"></div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
