<?php
/**
 * API: Regenerate Live Classroom 6-Digit PIN (if no active entry depends on old PIN)
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomCommandService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $res = LiveClassroomCommandService::regeneratePin($sessionId, $user);
    jsonResponse(true, 'Live classroom PIN regenerated.', $res);
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
