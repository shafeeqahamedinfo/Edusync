<?php
/**
 * API: Toggle Student Raise Hand
 * Method: POST
 * Body: { "session_id": 1, "raised": true | false }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);
$raised    = isset($input['raised']) ? (bool)$input['raised'] : true;

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
    $ok = ClassroomService::toggleRaiseHand($sessionId, (int)$user['id'], $raised);
    jsonResponse(true, $raised ? 'Hand raised. Instructor notified.' : 'Hand lowered.', ['raised' => $raised]);
} catch (Exception $e) {
    $code = str_contains($e->getMessage(), 'Access Blocked') ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
