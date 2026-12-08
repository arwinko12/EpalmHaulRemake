<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'message' => 'Invalid request.'], 405);
}
csrf_check();
if (Auth::check()) {
    json_out(['success' => false, 'message' => 'Sign out before registering another account.'], 403);
}

try {
    $result = (new FarmerRepository())->register();
} catch (InvalidArgumentException $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Registration failed: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Registration could not be completed.'], 500);
}

json_out(['success' => true] + $result);
