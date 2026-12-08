<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$db = Database::getInstance();
$row = $db->fetchOne(
    'SELECT COUNT(*) AS n FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
    'ss',
    ['deliveries', 'net_weight_kg']
);

if ((int) ($row['n'] ?? 0) > 0) {
    echo "deliveries.net_weight_kg already exists.\n";
    exit(0);
}

$db->execute(
    'ALTER TABLE deliveries
     ADD COLUMN net_weight_kg DECIMAL(10,2) NULL COMMENT \'Kilograms of FFB from the scale ticket\'
     AFTER delivery_status'
);

$db->execute(
    'UPDATE deliveries dv
     JOIN scale_tickets st ON st.delivery_id = dv.delivery_id
     SET dv.net_weight_kg = st.net_weight
     WHERE dv.net_weight_kg IS NULL'
);

echo "Added deliveries.net_weight_kg and copied existing ticket weights.\n";
