<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$pageTitle = 'Notifications';
$activeMenu = 'notifications';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header">
        <button class="btn btn-outline-primary no-print" id="btn-read-all">Mark my notifications read</button>
    </div>
    <div class="card-body">
        <table id="notifications-table" class="table table-bordered table-striped w-100">
            <thead>
            <tr><th>When</th><th>Recipient</th><th>Type</th><th>Message</th><th>Status</th><th></th></tr>
            </thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
