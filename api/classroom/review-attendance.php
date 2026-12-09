<?php
/**
 * API: Staff Review Pending Attendance or Correct Attendance with Audit Trail
 * Method: POST
 * Body: { "session_id": 1, "student_id": 1, "decision": "PRESENT"|"ABSENT", "reason": "..." }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';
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
$studentId = (int)($input['student_id'] ?? 0);
$decision  = trim((string)($input['decision'] ?? ''));
$reason    = trim((string)($input['reason'] ?? ''));

if (!$sessionId || !$studentId || $decision === '') {
    jsonResponse(false, 'session_id, student_id, and decision are required.', [], 400);
}

try {
    $res = LiveClassroomAttendanceService::reviewPendingAttendance($sessionId, $studentId, $user, $decision, $reason);
    jsonResponse(true, 'Attendance updated and logged in audit trail.', $res);
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
