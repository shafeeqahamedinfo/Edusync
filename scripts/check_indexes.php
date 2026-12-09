<?php
require_once __DIR__ . '/../config/database.php';
$db = getDBConnection();
foreach(['attendance_sessions', 'attendance'] as $t) {
    echo "\n=== $t Indexes ===\n";
    $indexes = $db->query("SHOW INDEXES FROM $t")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($indexes as $idx) {
        echo $idx['Key_name'] . ' | ' . $idx['Column_name'] . ' | Unique: ' . ($idx['Non_unique'] == 0 ? 'YES' : 'NO') . "\n";
    }
}
