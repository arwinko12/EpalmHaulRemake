<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (Auth::check()) {
    $home = home_for(Auth::role());
    if ($home === null) {
        Auth::logout();
        redirect('/');
    }
    redirect($home);
}

$roles = [
    [
        'role' => 'admin',
        'icon' => 'fas fa-user-shield',
        'title' => 'Admin',
        'text' => 'Approve hauling requests, assign drivers and trucks, and monitor mill operations.',
    ],
    [
        'role' => 'farmer',
        'icon' => 'fas fa-seedling',
        'title' => 'Farmer',
        'text' => 'Manage your farm, request hauling, and follow deliveries, tickets, and payments.',
    ],
    [
        'role' => 'driver',
        'icon' => 'fas fa-truck',
        'title' => 'Driver',
        'text' => 'View assigned trips, farm details, and update the delivery status.',
    ],
    [
        'role' => 'weighbridge',
        'icon' => 'fas fa-balance-scale',
        'title' => 'Weighbridge Operator',
        'text' => 'Record truck arrivals, scale tickets, and the final payment breakdown.',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(APP_NAME) ?> | <?= e(APP_ORG) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
</head>
<body class="landing-body">
<main class="landing">
    <header class="landing-brand text-center">
        <p class="landing-kicker mb-2"><?= e(APP_ORG) ?></p>
        <h1 class="mb-2"><b>ePalm</b>Haul</h1>
        <p class="mb-0">Palm harvest hauling and logistics</p>
    </header>
    <div class="container">
        <div class="row">
            <?php foreach ($roles as $role) : ?>
            <div class="col-12 col-sm-6 col-lg-3 mb-4">
                <a class="role-card" href="<?= e(BASE_URL . Auth::loginPath($role['role'])) ?>">
                    <span class="role-icon"><i class="<?= e($role['icon']) ?>"></i></span>
                    <h2><?= e($role['title']) ?></h2>
                    <p><?= e($role['text']) ?></p>
                    <span class="btn btn-success btn-block">Login</span>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>
</body>
</html>
