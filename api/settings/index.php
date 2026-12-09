<?php
/**
 * API: System Settings (Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Admin');
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $settings = $db->query("SELECT setting_key, setting_value, description FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    jsonResponse(true, 'Settings retrieved.', $settings);
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");

    foreach ($input as $key => $val) {
        $stmt->execute([$key, (string)$val]);
    }

    logAudit($user['id'], 'UPDATE_SYSTEM_SETTINGS', 'system_settings', null, 'Updated system settings');
    jsonResponse(true, 'System settings saved successfully.');
}
