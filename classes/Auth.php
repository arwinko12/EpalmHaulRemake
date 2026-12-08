<?php
declare(strict_types=1);

final class Auth
{
    public static function attempt(string $email, string $password, ?string $expectedRole = null): array
    {
        $email = strtolower(trim($email));
        $user = Database::getInstance()->fetchOne(
            'SELECT user_id, full_name, email, password, role, contact_no, account_status
             FROM users WHERE email = ? LIMIT 1',
            's',
            [$email]
        );

        if (!$user || !password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Invalid email or password.'];
        }

        if ($user['account_status'] === 'pending') {
            return ['success' => false, 'message' => 'This account is waiting for admin approval.'];
        }
        if ($user['account_status'] === 'inactive') {
            return ['success' => false, 'message' => 'This account is inactive. Contact the administrator.'];
        }

        if ($expectedRole !== null && $user['role'] !== $expectedRole) {
            return ['success' => false, 'message' => 'Use the ' . self::roleLabel((string) $user['role']) . ' login for this account.'];
        }

        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            Database::getInstance()->execute(
                'UPDATE users SET password = ? WHERE user_id = ?',
                'si',
                [password_hash($password, PASSWORD_DEFAULT), (int) $user['user_id']]
            );
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id' => (int) $user['user_id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'contact_no' => $user['contact_no'],
        ];

        return ['success' => true, 'role' => $user['role']];
    }

    public static function check(): bool
    {
        return isset($_SESSION['user']['user_id'], $_SESSION['user']['role']);
    }

    public static function user(): ?array
    {
        return self::check() ? $_SESSION['user'] : null;
    }

    public static function id(): int
    {
        return (int) ($_SESSION['user']['user_id'] ?? 0);
    }

    public static function role(): string
    {
        return (string) ($_SESSION['user']['role'] ?? '');
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            redirect('/');
        }
    }

    public static function requireRole(array $roles): void
    {
        if (!self::stillAuthorized()) {
            $role = $roles[0] ?? '';
            redirect(self::loginPath($role));
        }
        if (!in_array(self::role(), $roles, true)) {
            $home = home_for(self::role());
            redirect($home ?? '/');
        }
    }

    public static function loginPath(string $role): string
    {
        return in_array($role, ['admin', 'farmer', 'driver', 'weighbridge'], true)
            ? '/auth/login.php?role=' . $role
            : '/';
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'admin' => 'Admin',
            'farmer' => 'Farmer',
            'driver' => 'Driver',
            'weighbridge' => 'Weighbridge Operator',
            default => 'selected role',
        };
    }

    public static function requireAjax(array $roles): void
    {
        if (!self::stillAuthorized() || !in_array(self::role(), $roles, true)) {
            json_out(['success' => false, 'message' => 'You are not allowed to do that.'], 401);
        }
    }

    private static function stillAuthorized(): bool
    {
        if (!self::check()) {
            return false;
        }
        $row = Database::getInstance()->fetchOne(
            'SELECT role, account_status FROM users WHERE user_id = ?',
            'i',
            [self::id()]
        );
        if (!$row || $row['account_status'] !== 'active' || $row['role'] !== self::role()) {
            self::logout();
            return false;
        }
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
    }
}
