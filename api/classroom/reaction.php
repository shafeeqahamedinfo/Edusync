<?php
/**
 * API: Send Live Emoji Reaction
 * Method: POST
 * Body: { "session_id": 1, "emoji": "👏" }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);
$emoji     = trim($input['emoji'] ?? '👍');

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
        ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
    }
    ClassroomService::sendReaction($sessionId, (int)$user['id'], $emoji);
    jsonResponse(true, 'Reaction broadcast.', ['emoji' => $emoji]);
} catch (Exception $e) {
    $code = str_contains($e->getMessage(), 'Access Blocked') ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
