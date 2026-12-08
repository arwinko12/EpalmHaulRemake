<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['driver']);
$scriptFile = 'driver.js';
$pageTitle = 'Assignments';
$activeMenu = 'schedules';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-body">
        <table id="assignments-table" class="table table-bordered table-striped w-100">
            <thead><tr><th>Haul</th><th>Farmer</th><th>Contact</th><th>Farm</th><th>Truck</th><th>Instructions</th><th>Status</th><th></th></tr></thead>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
