<?php
/**
 * API: Verify Student GPS Location for Live Classroom (Initial & Periodic)
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'session_id is required.', [], 400);
}

try {
    $result = LiveClassroomAttendanceService::verifyStudentLocation($sessionId, (int)$user['id'], $input);
    jsonResponse(true, $result['notes'] ?? 'GPS verification recorded.', $result);
} catch (Exception $e) {
    $msg = $e->getMessage();
    $code = (stripos($msg, 'Access') !== false || stripos($msg, 'Approval') !== false || stripos($msg, 'Re-entry') !== false) ? 403 : 400;
    jsonResponse(false, $msg, [], $code);
}
