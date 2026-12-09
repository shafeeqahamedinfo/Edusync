<?php
/**
 * API: Get / Update Classroom Connection Status (Heartbeat & Network Resilience)
 * Methods: GET or POST
 * Params: session_id, fullscreen_active (optional)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? $_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

$fsActive = null;
if (isset($input['fullscreen_active'])) {
    $fsActive = (bool)$input['fullscreen_active'];
} elseif (isset($_GET['fullscreen_active'])) {
    $fsActive = (bool)$_GET['fullscreen_active'];
}

try {
    $status = ClassroomMonitorService::updateConnectionStatus($sessionId, (int)$user['id'], $fsActive);
    jsonResponse(true, 'Connection status synchronized.', $status);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
