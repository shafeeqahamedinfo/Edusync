<?php
/**
 * API: Toggle Presentation Pause/Resume (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/PresentationService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $updatedState = PresentationService::togglePause($sessionId, $facultyId);
    jsonResponse(true, 'Status updated.', $updatedState);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
