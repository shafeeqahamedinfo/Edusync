<?php
/**
 * API: Change Active Presentation Slide (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/PresentationService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId   = (int)($input['session_id'] ?? 0);
$action      = trim($input['action'] ?? 'next');
$targetSlide = isset($input['target_slide']) ? (int)$input['target_slide'] : null;

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $updatedState = PresentationService::changeSlide($sessionId, $facultyId, $action, $targetSlide);
    jsonResponse(true, 'Slide changed.', $updatedState);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
