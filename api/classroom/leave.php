<?php
/**
 * API: End Classroom Participation (Student Voluntary Exit)
 * Method: POST
 * Body: { "session_id": 1 }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $res = ClassroomMonitorService::endParticipation($sessionId, (int)$user['id'], 'USER_EXIT');
    jsonResponse(true, 'Classroom participation ended.', $res);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
