<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$db = Database::getInstance();

function column_exists(Database $db, string $table, string $column): bool
{
    $row = $db->fetchOne(
        'SELECT COUNT(*) AS n FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        'ss',
        [$table, $column]
    );
    return (int) ($row['n'] ?? 0) > 0;
}

function run_sql(Database $db, string $sql): void
{
    $db->execute($sql);
}

if (!column_exists($db, 'farmers', 'farm_location') && column_exists($db, 'farms', 'farm_id')) {
    echo "Farms are already split from farmers.\n";
    exit(0);
}

if (!column_exists($db, 'farms', 'farm_id')) {
    run_sql($db, "CREATE TABLE farms (
        farm_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        farmer_id INT UNSIGNED NOT NULL,
        farm_name VARCHAR(100) NOT NULL,
        farm_location VARCHAR(150) NOT NULL,
        distance_to_mill DECIMAL(8,2) NOT NULL,
        estimated_tons DECIMAL(8,2) NOT NULL,
        last_harvest_date DATE NULL,
        status ENUM('active','inactive') NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (farm_id),
        UNIQUE KEY uq_farm_name (farmer_id, farm_name),
        KEY idx_farms_farmer (farmer_id, status),
        CONSTRAINT fk_farms_farmer FOREIGN KEY (farmer_id) REFERENCES farmers (farmer_id)
    ) ENGINE=InnoDB");
}

run_sql($db, "INSERT INTO farms (farmer_id, farm_name, farm_location, distance_to_mill, estimated_tons, last_harvest_date, status)
    SELECT f.farmer_id, LEFT(f.farm_location, 100), f.farm_location, f.distance_to_mill, f.estimated_tons, f.last_harvest_date,
           IF(f.status = 'inactive', 'inactive', 'active')
    FROM farmers f
    WHERE NOT EXISTS (SELECT 1 FROM farms fm WHERE fm.farmer_id = f.farmer_id)");

$links = [
    'hauling_requests' => 'fk_requests_farm',
    'hauling_schedules' => 'fk_schedule_farm',
    'harvest_cycles' => 'fk_cycle_farm',
    'scale_tickets' => 'fk_ticket_farm',
];
foreach ($links as $table => $constraint) {
    if (!column_exists($db, $table, 'farm_id')) {
        run_sql($db, "ALTER TABLE {$table} ADD COLUMN farm_id INT UNSIGNED NULL AFTER farmer_id");
    }
    run_sql($db, "UPDATE {$table} child
        JOIN farms fm ON fm.farmer_id = child.farmer_id
        SET child.farm_id = fm.farm_id
        WHERE child.farm_id IS NULL");
    $missing = $db->fetchOne("SELECT COUNT(*) AS n FROM {$table} WHERE farm_id IS NULL");
    if ((int) ($missing['n'] ?? 0) > 0) {
        fwrite(STDERR, "{$table} still has rows without a farm.\n");
        exit(1);
    }
    run_sql($db, "ALTER TABLE {$table} MODIFY farm_id INT UNSIGNED NOT NULL");
    $fk = $db->fetchOne(
        'SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
        'ss',
        [$table, $constraint]
    );
    if ((int) ($fk['n'] ?? 0) === 0) {
        run_sql($db, "ALTER TABLE {$table} ADD CONSTRAINT {$constraint} FOREIGN KEY (farm_id) REFERENCES farms (farm_id)");
    }
}

foreach (['vw_farmer_information'] as $view) {
    run_sql($db, 'DROP VIEW IF EXISTS ' . $view);
}

if (column_exists($db, 'farmers', 'farm_location')) {
    run_sql($db, 'ALTER TABLE farmers
        DROP COLUMN farm_location,
        DROP COLUMN distance_to_mill,
        DROP COLUMN estimated_tons,
        DROP COLUMN last_harvest_date');
}

run_sql($db, "CREATE OR REPLACE VIEW vw_farmer_information AS
SELECT
  f.farmer_id, fm.farm_id, f.fullname, u.email, f.contact_no, fm.farm_name, fm.farm_location,
  fm.distance_to_mill, fm.estimated_tons, fm.last_harvest_date, fm.status AS farm_status, f.status, hc.next_harvest_date
FROM farms fm
JOIN farmers f ON f.farmer_id = fm.farmer_id
JOIN users u ON u.user_id = f.user_id
LEFT JOIN harvest_cycles hc ON hc.harvest_cycle_id = (
  SELECT h2.harvest_cycle_id FROM harvest_cycles h2
  WHERE h2.farm_id = fm.farm_id
  ORDER BY h2.created_at DESC, h2.harvest_cycle_id DESC
  LIMIT 1
)");

$farms = $db->fetchOne('SELECT COUNT(*) AS n FROM farms');
$open = $db->fetchOne('SELECT COUNT(*) AS n FROM hauling_requests WHERE farm_id IS NOT NULL');
echo 'Farms: ' . (int) $farms['n'] . ', requests linked: ' . (int) $open['n'] . PHP_EOL;
