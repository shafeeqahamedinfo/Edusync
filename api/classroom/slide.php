<?php
/**
 * API: Change Active Slide (Faculty Only)
 * Method: POST
 * Body: { "session_id": 1, "action": "next"|"prev"|"first"|"last"|"goto", "target_slide": 3 }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId   = (int)($input['session_id'] ?? 0);
$action      = trim($input['action'] ?? 'next');
$targetSlide = isset($input['target_slide']) ? (int)$input['target_slide'] : null;

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $state = ClassroomService::changeSlide($sessionId, (int)$user['id'], $action, $targetSlide);
    jsonResponse(true, 'Slide updated.', $state);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
