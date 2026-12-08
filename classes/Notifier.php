<?php
declare(strict_types=1);

final class Notifier
{
    private const TYPES = [
        'new_hauling_request',
        'next_harvest',
        'hauling_schedule',
        'schedule_conflict',
        'scale_ticket',
        'delivery_update',
    ];

    public function send(int $userId, string $type, string $message, ?string $table = null, ?int $refId = null): void
    {
        if (!in_array($type, self::TYPES, true) || $userId < 1 || trim($message) === '') {
            return;
        }

        Database::getInstance()->execute(
            'INSERT INTO notifications (user_id, notif_type, message, status, reference_table, reference_id)
             VALUES (?, ?, ?, \'unread\', ?, ?)',
            'isssi',
            [$userId, $type, $message, $table ?? '', $refId ?? 0]
        );
    }

    public function notifyRole(string $role, string $type, string $message, ?string $table = null, ?int $refId = null): void
    {
        $users = Database::getInstance()->fetchAll(
            "SELECT user_id FROM users WHERE role = ? AND account_status = 'active'",
            's',
            [$role]
        );
        foreach ($users as $user) {
            $this->send((int) $user['user_id'], $type, $message, $table, $refId);
        }
    }

    public static function unreadCount(int $userId): int
    {
        $row = Database::getInstance()->fetchOne(
            "SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND status = 'unread'",
            'i',
            [$userId]
        );
        return (int) ($row['total'] ?? 0);
    }
}
