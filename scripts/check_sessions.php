<?php
require_once __DIR__ . '/../config/database.php';
$db = getDBConnection();
$sessions = $db->query("SELECT id, faculty_id, presentation_id, status, started_at FROM presentation_sessions ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($sessions, JSON_PRETTY_PRINT);
