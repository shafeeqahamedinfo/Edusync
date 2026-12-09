<?php
/**
 * API: Student Request Classroom Re-entry Approval (after 3rd strike)
 * Method: POST
 * Body: { "session_id": 1, "device_type": "...", "browser_name": "...", "fullscreen_supported": true }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? $_GET['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'session_id is required.', [], 400);
}

try {
    $res = ClassroomMonitorService::requestReentry($sessionId, (int)$user['id'], [
        'device_type'          => $input['device_type'] ?? 'Desktop',
        'browser_name'         => $input['browser_name'] ?? 'Unknown',
        'fullscreen_supported' => $input['fullscreen_supported'] ?? true,
    ]);
    jsonResponse(true, 'Re-entry request submitted. Waiting for instructor approval.', $res);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
