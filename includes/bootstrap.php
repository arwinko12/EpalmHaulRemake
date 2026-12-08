<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/functions.php';

spl_autoload_register(static function (string $class): void {
    $file = BASE_PATH . '/classes/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

ini_set('session.use_strict_mode', '1');
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!empty($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > 3600) {
    Auth::logout();
    session_start();
}
$_SESSION['last_activity'] = time();

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}
