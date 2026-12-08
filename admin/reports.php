<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Reports';
$activeMenu = 'reports';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header no-print">
        <form id="report-filters" class="form-row align-items-end">
            <div class="form-group col-md-3">
                <label>Report</label>
                <select id="report-type" class="form-control">
                    <option value="farmers">Farmer information</option>
                    <option value="hauling">Hauling and delivery</option>
                    <option value="assignments">Driver assignments</option>
                    <option value="tickets">Scale ticket records</option>
                    <option value="drivers">List of drivers</option>
                    <option value="trucks">List of trucks</option>
                </select>
            </div>
            <div class="form-group col-md-2"><label>From</label><input type="date" id="date-from" class="form-control"></div>
            <div class="form-group col-md-2"><label>To</label><input type="date" id="date-to" class="form-control"></div>
            <div class="form-group col-md-2"><button class="btn btn-primary btn-block" type="submit">Generate</button></div>
            <div class="form-group col-md-2"><button class="btn btn-outline-secondary btn-block" type="button" id="btn-print">Print</button></div>
        </form>
        <p class="text-muted small mb-0" id="date-hint"></p>
    </div>
    <div class="card-body" id="print-area">
        <h4 class="d-none d-print-block" id="print-title">Report</h4>
        <table id="report-table" class="table table-bordered table-striped w-100"></table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
