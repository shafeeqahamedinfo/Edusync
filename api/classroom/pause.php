<?php
/**
 * API: Pause / Resume Classroom Session (Faculty)
 * Method: POST
 * Body: { "session_id": 1 }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $state = ClassroomService::togglePause($sessionId, $facultyId);
    jsonResponse(true, 'Session status updated.', $state);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
