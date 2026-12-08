<?php
declare(strict_types=1);

final class Database
{
    private static ?Database $instance = null;
    private mysqli $conn;
    private int $lastId = 0;
    private bool $inTransaction = false;

    private function __construct()
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $this->conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            $this->conn->set_charset('utf8mb4');
            $this->conn->query("SET time_zone = '+08:00'");
        } catch (mysqli_sql_exception $e) {
            error_log('ePalmHaul database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database connection failed.');
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function fetchAll(string $sql, string $types = '', array $params = []): array
    {
        $stmt = $this->run($sql, $types, $params);
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public function fetchOne(string $sql, string $types = '', array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $types, $params);
        return $rows[0] ?? null;
    }

    public function execute(string $sql, string $types = '', array $params = []): int
    {
        $stmt = $this->run($sql, $types, $params);
        $affected = $stmt->affected_rows;
        $this->lastId = (int) $stmt->insert_id;
        $stmt->close();
        return $affected;
    }

    public function lastId(): int
    {
        return $this->lastId;
    }

    public function begin(): void
    {
        if (!$this->inTransaction) {
            $this->conn->begin_transaction();
            $this->inTransaction = true;
        }
    }

    public function commit(): void
    {
        if ($this->inTransaction) {
            $this->conn->commit();
            $this->inTransaction = false;
        }
    }

    public function rollback(): void
    {
        if ($this->inTransaction) {
            $this->conn->rollback();
            $this->inTransaction = false;
        }
    }

    public function setting(string $key, ?string $default = null): ?string
    {
        $row = $this->fetchOne(
            'SELECT setting_value FROM system_settings WHERE setting_key = ?',
            's',
            [$key]
        );
        return $row['setting_value'] ?? $default;
    }

    private function run(string $sql, string $types, array $params): mysqli_stmt
    {
        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt;
    }
}
