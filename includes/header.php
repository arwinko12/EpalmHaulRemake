<?php
declare(strict_types=1);
$currentUser = Auth::user();
$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$scriptFile = $scriptFile ?? 'admin.js';
$unreadNotifications = Notifier::unreadCount((int) $currentUser['user_id']);
$homePath = home_for((string) $currentUser['role']) ?? '/';
$apiPath = role_api((string) $currentUser['role']);
$notifPath = role_notifications((string) $currentUser['role']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="api" content="<?= e(BASE_URL . $apiPath) ?>">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
</head>
<body class="hold-transition sidebar-mini layout-fixed" data-page="<?= e($activeMenu) ?>">
<div class="wrapper">
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
        <ul class="navbar-nav">
            <li class="nav-item">
                <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
            </li>
        </ul>
        <ul class="navbar-nav ml-auto">
            <li class="nav-item">
                <a class="nav-link" href="<?= e(BASE_URL . $notifPath) ?>">
                    <i class="far fa-bell"></i>
                    <span class="badge badge-danger navbar-badge" id="nav-unread"><?= $unreadNotifications > 0 ? (int) $unreadNotifications : '' ?></span>
                </a>
            </li>
            <li class="nav-item dropdown">
                <a class="nav-link" data-toggle="dropdown" href="#">
                    <i class="far fa-user"></i> <?= e($currentUser['full_name']) ?>
                </a>
                <div class="dropdown-menu dropdown-menu-right">
                    <span class="dropdown-item-text text-muted small"><?= e(ucfirst($currentUser['role'])) ?></span>
                    <div class="dropdown-divider"></div>
                    <a href="<?= e(BASE_URL) ?>/auth/logout.php" class="dropdown-item"><i class="fas fa-sign-out-alt mr-2"></i>Sign out</a>
                </div>
            </li>
        </ul>
    </nav>
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0"><?= e($pageTitle) ?></h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="<?= e(BASE_URL . $homePath) ?>">Home</a></li>
                            <li class="breadcrumb-item active"><?= e($pageTitle) ?></li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
