<?php
/**
 * API: End Active Attendance Session (Faculty / Admin)
 * Endpoint: /api/attendance/end-session.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
if (!in_array($user['role_name'], ['Faculty', 'Admin'])) {
    jsonResponse(false, 'Unauthorized. Faculty or Admin access required.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionIdentifier = $input['session_id'] ?? ($input['session_code'] ?? 0);

if (empty($sessionIdentifier)) {
    jsonResponse(false, 'Session ID or Session Code required.', [], 400);
}

$session = AttendanceService::findSession($sessionIdentifier);
if (!$session) {
    jsonResponse(false, 'Session not found.', [], 404);
}

// Ensure faculty owns the session unless Admin
if ($user['role_name'] === 'Faculty' && (int)$session['faculty_id'] !== (int)($user['faculty_id'] ?? 0)) {
    jsonResponse(false, 'You are not authorized to end this session.', [], 403);
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("UPDATE attendance_sessions SET status = 'closed', ended_at = NOW(), closed_at = NOW() WHERE id = ?");
    $stmt->execute([$session['id']]);
    $db->prepare("UPDATE timetable_class_sessions SET session_status = 'ATTENDANCE_FINALIZED', actual_end = COALESCE(actual_end, NOW()) WHERE attendance_session_id = ?")->execute([(int)$session['id']]);

    logAudit($user['id'], 'END_ATTENDANCE_SESSION', 'attendance_sessions', (int)$session['id'], "Ended session {$session['session_code']}");

    jsonResponse(true, 'Attendance session concluded successfully.', [
        'session_id'   => (int)$session['id'],
        'session_code' => $session['session_code'],
        'status'       => 'closed'
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
