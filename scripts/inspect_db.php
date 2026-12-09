<?php
require_once __DIR__ . '/../config/database.php';
$db = getDBConnection();
echo "=== audit_logs ===\n";
$cols = $db->query("DESCRIBE audit_logs")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $c) {
    echo "  {$c['Field']} ({$c['Type']})\n";
}
