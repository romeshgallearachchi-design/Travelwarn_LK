<?php
require_once 'config/db.php';

$tables = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?'
);
$tables->execute([DB_NAME]);
echo 'Connected. Tables found: ' . $tables->fetchColumn() . ' (expected 14)<br>';

echo 'Facilities found: ' . $pdo->query('SELECT COUNT(*) FROM facilities')->fetchColumn();