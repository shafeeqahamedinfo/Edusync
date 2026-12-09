<?php
/**
 * API: Update or Retrieve Presentation Position
 * Methods:
 *   GET  ?session_id=1 -> Retrieve current slide position
 *   POST { "session_id": 1, "action": "next"|"prev"|"goto", "target_slide": 3 } -> Update position (Faculty or permitted student)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }
    try {
        $pos = ClassroomMonitorService::handlePresentationPosition($sessionId, $user, false);
        jsonResponse(true, 'Presentation position retrieved.', $pos);
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $code = (stripos($msg, 'Access') !== false || stripos($msg, 'Approval') !== false || stripos($msg, 'required') !== false) ? 403 : 400;
        jsonResponse(false, $msg, [
            'terminated'       => ($code === 403),
            'requires_reentry' => stripos($msg, 'Re-entry') !== false,
        ], $code);
    }
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $sessionId = (int)($input['session_id'] ?? 0);
    $action = trim((string)($input['action'] ?? 'next'));
    $targetSlide = isset($input['target_slide']) ? (int)$input['target_slide'] : null;

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        $pos = ClassroomMonitorService::handlePresentationPosition($sessionId, $user, true, $action, $targetSlide);
        jsonResponse(true, 'Presentation position updated.', $pos);
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $code = (stripos($msg, 'Access') !== false || stripos($msg, 'Approval') !== false || stripos($msg, 'required') !== false || stripos($msg, 'controlled') !== false || stripos($msg, 'Unauthorized') !== false) ? 403 : 400;
        jsonResponse(false, $msg, [], $code);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
