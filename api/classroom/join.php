<?php
/**
 * API: Student Join Interactive Classroom (with Confirmation & Device Telemetry)
 * Method: POST
 * Body: { "code": "123456" } or { "session_id": 1, "device_type": "...", "browser_name": "...", "fullscreen_supported": true }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// Verify CSRF token if provided or session-initialized
$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$codeOrId = trim((string)($input['code'] ?? $input['session_id'] ?? $_GET['code'] ?? $_GET['session_id'] ?? ''));

if ($codeOrId === '') {
    jsonResponse(false, 'Please provide a 6-digit classroom PIN or session ID.', [], 400);
}

try {
    $sessionState = ClassroomMonitorService::joinClassroom($codeOrId, (int)$user['id'], [
        'device_type'          => $input['device_type'] ?? 'Desktop',
        'browser_name'         => $input['browser_name'] ?? 'Unknown',
        'fullscreen_supported' => $input['fullscreen_supported'] ?? true,
        'fullscreen_active'    => $input['fullscreen_active'] ?? false,
    ]);
    jsonResponse(true, 'Joined classroom session successfully.', $sessionState);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 403);
}
