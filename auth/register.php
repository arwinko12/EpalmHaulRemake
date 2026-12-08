<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
if (Auth::check() && home_for(Auth::role()) !== null) {
    redirect(home_for(Auth::role()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Farmer registration | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
</head>
<body class="hold-transition register-page">
<div class="register-box" style="width: 480px;">
    <div class="register-logo">
        <img src="<?= e(BASE_URL) ?>/assets/img/kenram-logo.jpg" alt="Kenram Palm Oil" class="app-logo">
        <b>ePalm</b>Haul
    </div>
    <div class="card">
        <div class="card-body">
            <p class="login-box-msg">Farmer registration</p>
            <form id="register-form">
                <div class="form-group"><input name="full_name" class="form-control" placeholder="Full name" required maxlength="100"></div>
                <div class="form-group"><input type="email" name="email" class="form-control" placeholder="Email" required></div>
                <div class="form-group"><input name="contact_no" class="form-control" placeholder="Contact number" required></div>
                <div class="form-group"><input name="farm_name" class="form-control" placeholder="Farm name" required maxlength="100"></div>
                <div class="form-group"><input name="farm_location" class="form-control" placeholder="Farm location" required maxlength="150"></div>
                <div class="form-row">
                    <div class="form-group col-6"><input name="distance_to_mill" class="form-control" placeholder="Km to mill" required></div>
                    <div class="form-group col-6"><input name="estimated_tons" class="form-control" placeholder="Estimated tons" required></div>
                </div>
                <div class="form-group"><label class="small text-muted mb-1">Last harvest date</label><input type="date" name="last_harvest_date" class="form-control"></div>
                <div class="form-group"><input type="password" name="password" class="form-control" placeholder="Password" required minlength="8"></div>
                <div class="form-group"><input type="password" name="password_confirm" class="form-control" placeholder="Confirm password" required></div>
                <button class="btn btn-success btn-block" type="submit">Register</button>
            </form>
            <p class="mb-0 mt-3 text-center"><a href="<?= e(BASE_URL . Auth::loginPath('farmer')) ?>">Back to farmer sign in</a></p>
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$('#register-form').on('submit', function (event) {
    event.preventDefault();
    var data = $(this).serialize() + '&csrf=' + encodeURIComponent($('meta[name="csrf-token"]').attr('content'));
    var $btn = $(this).find('button');
    $btn.prop('disabled', true);
    $.ajax({ url: '<?= e(BASE_URL) ?>/ajax/register.php', method: 'POST', dataType: 'json', data: data })
        .done(function (res) {
            Swal.fire({ icon: 'success', title: 'Registered', text: res.message }).then(function () {
                window.location = '<?= e(BASE_URL . Auth::loginPath('farmer')) ?>';
            });
        })
        .fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Registration failed.';
            Swal.fire({ icon: 'warning', title: 'Check the form', text: msg });
        })
        .always(function () { $btn.prop('disabled', false); });
});
</script>
</body>
</html>
