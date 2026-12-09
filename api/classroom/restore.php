<?php
/**
 * API: Restore Classroom Session (on Refresh or Reconnect)
 * Method: POST
 * Body: { "session_id": 1, "device_type": "...", "browser_name": "...", "fullscreen_supported": true }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'CSRF validation failed.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? $_GET['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $restored = ClassroomMonitorService::restoreSession($sessionId, (int)$user['id'], [
        'device_type'          => $input['device_type'] ?? null,
        'browser_name'         => $input['browser_name'] ?? null,
        'fullscreen_supported' => $input['fullscreen_supported'] ?? null,
    ]);
    jsonResponse(true, 'Classroom session restored.', $restored);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), ['terminated' => true], 403);
}
