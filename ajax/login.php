<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}
csrf_check();

$email = trim((string) ($_POST['email'] ?? ''));
$password = (string) ($_POST['password'] ?? '');
$role = (string) ($_POST['role'] ?? '');
if ($email === '' || $password === '') {
    json_out(['success' => false, 'message' => 'Email and password are required.'], 422);
}
if (!in_array($role, ['admin', 'farmer', 'driver', 'weighbridge'], true)) {
    json_out(['success' => false, 'message' => 'Choose a role from the home page.'], 422);
}

try {
    $result = Auth::attempt($email, $password, $role);
} catch (Throwable $e) {
    error_log('Login failed: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Login is unavailable right now.'], 500);
}

if (!$result['success']) {
    json_out($result, 401);
}

$target = home_for((string) $result['role']);
if ($target === null) {
    Auth::logout();
    json_out(['success' => false, 'message' => 'This account role cannot sign in.'], 403);
}

json_out(['success' => true, 'redirect' => BASE_URL . $target]);
