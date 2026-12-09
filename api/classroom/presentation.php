<?php
/**
 * API: Get Presentation Information (Protected against ended participation)
 * Method: GET
 * Query: ?session_id=1
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $info = ClassroomMonitorService::getPresentationInfo($sessionId, $user);
    jsonResponse(true, 'Presentation information retrieved.', $info);
} catch (Exception $e) {
    $msg = $e->getMessage();
    $code = (stripos($msg, 'Access') !== false || stripos($msg, 'Approval') !== false || stripos($msg, 'required') !== false) ? 403 : 400;
    jsonResponse(false, $msg, [
        'terminated'       => ($code === 403),
        'requires_reentry' => stripos($msg, 'Re-entry') !== false,
    ], $code);
}
