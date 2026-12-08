<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Drivers';
$activeMenu = 'drivers';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header">Driver accounts are created under Users. Availability here controls automatic assignment.</div>
    <div class="card-body">
        <table id="drivers-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>Name</th><th>Email</th><th>Contact</th><th>Account</th><th>Trips this month</th><th>Availability</th></tr>
            </thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
