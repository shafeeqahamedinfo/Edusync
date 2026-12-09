<?php
/**
 * API: Switch Active Live Classroom Presentation Deck (Faculty)
 * Method: POST
 * Body: {
 *   "session_id": int,
 *   "presentation_id": int
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!$facultyId) {
    jsonResponse(false, 'Faculty authentication required.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId      = (int)($input['session_id'] ?? 0);
$presentationId = (int)($input['presentation_id'] ?? 0);

if (!$sessionId || !$presentationId) {
    jsonResponse(false, 'Session ID and Presentation ID are required.', [], 400);
}

try {
    $updatedState = ClassroomService::switchDeck($sessionId, $facultyId, $presentationId);
    jsonResponse(true, 'Presentation slide deck switched successfully.', $updatedState);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
