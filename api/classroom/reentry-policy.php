<?php
/**
 * API: Configure Post-Reentry Violation Policy for a Live Classroom
 * Method: POST
 * Body: { "session_id": 1, "reentry_max_violations": 2, "allow_student_reentry": true }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? 0);
$limit = (int)($input['reentry_max_violations'] ?? 3);
$allow = isset($input['allow_student_reentry']) ? (bool)$input['allow_student_reentry'] : true;

if (!$sessionId) {
    jsonResponse(false, 'session_id is required.', [], 400);
}

try {
    $res = ClassroomMonitorService::updateSessionReentryPolicy($sessionId, $user, $limit, $allow);
    jsonResponse(true, 'Re-entry violation policy updated.', $res);
} catch (Exception $e) {
    $code = str_contains($e->getMessage(), 'Forbidden') ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
