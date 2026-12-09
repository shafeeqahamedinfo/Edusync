<?php
require_once __DIR__ . '/../config/database.php';
$db = getDBConnection();
$files = $db->query("SELECT id, title, file_path, file_type, total_slides FROM presentation_files")->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($files, JSON_PRETTY_PRINT);
