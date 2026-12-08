<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$role = (string) ($_GET['role'] ?? '');
if (!in_array($role, ['admin', 'farmer', 'driver', 'weighbridge'], true)) {
    redirect('/');
}
if (Auth::check()) {
    $home = home_for(Auth::role());
    if ($home !== null) {
        redirect($home);
    }
    Auth::logout();
    redirect('/');
}

$icons = [
    'admin' => 'fas fa-user-shield',
    'farmer' => 'fas fa-seedling',
    'driver' => 'fas fa-truck',
    'weighbridge' => 'fas fa-balance-scale',
];
$label = Auth::roleLabel($role);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($label) ?> sign in | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
</head>
<body class="hold-transition login-page">
<div class="login-box">
    <div class="login-logo">
        <img src="<?= e(BASE_URL) ?>/assets/img/kenram-logo.jpg" alt="Kenram Palm Oil" class="app-logo">
        <b>ePalm</b>Haul
    </div>
    <div class="card">
        <div class="card-body login-card-body">
            <p class="text-center text-success mb-1"><i class="<?= e($icons[$role]) ?> fa-2x"></i></p>
            <p class="login-box-msg mb-1"><?= e($label) ?> sign in</p>
            <p class="text-center text-muted small"><?= e(APP_ORG) ?></p>
            <form id="login-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="role" value="<?= e($role) ?>">
                <div class="input-group mb-3">
                    <input type="email" name="email" class="form-control" placeholder="Email" required autocomplete="username">
                    <div class="input-group-append"><div class="input-group-text"><span class="fas fa-envelope"></span></div></div>
                </div>
                <div class="input-group mb-3">
                    <input type="password" name="password" class="form-control" placeholder="Password" required autocomplete="current-password">
                    <div class="input-group-append"><div class="input-group-text"><span class="fas fa-lock"></span></div></div>
                </div>
                <button type="submit" class="btn btn-success btn-block">Login</button>
            </form>
            <?php if ($role === 'farmer') : ?>
            <p class="mb-0 mt-3 text-center"><a href="<?= e(BASE_URL) ?>/auth/register.php">Register as a farmer</a></p>
            <?php endif; ?>
            <p class="mb-0 mt-3 text-center"><a href="<?= e(BASE_URL) ?>/">Choose another role</a></p>
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$('#login-form').on('submit', function (event) {
    event.preventDefault();
    var $btn = $(this).find('button');
    $btn.prop('disabled', true);
    $.ajax({
        url: '<?= e(BASE_URL) ?>/ajax/login.php',
        method: 'POST',
        dataType: 'json',
        data: $(this).serialize()
    }).done(function (res) {
        window.location = res.redirect;
    }).fail(function (xhr) {
        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Sign in failed.';
        Swal.fire({ icon: 'error', title: 'Sign in failed', text: msg });
    }).always(function () {
        $btn.prop('disabled', false);
    });
});
</script>
</body>
</html>
