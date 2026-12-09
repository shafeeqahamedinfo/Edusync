<?php
/**
 * API: End Active Live Poll (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Faculty');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$sessionId = (int)($input['session_id'] ?? 0);
$pollId    = (int)($input['poll_id'] ?? 0);

try {
    $db = getDBConnection();
    if ($pollId) {
        $stmt = $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE id = ?");
        $stmt->execute([$pollId]);
    } elseif ($sessionId) {
        $stmt = $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE session_id = ?");
        $stmt->execute([$sessionId]);
    } else {
        jsonResponse(false, 'Poll ID or Session ID required.', [], 400);
    }

    jsonResponse(true, 'Poll concluded.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
