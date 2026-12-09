<?php
/**
 * API: Close & Finalize Attendance Session
 * Endpoint: /api/attendance/close.php
 * Roles: Faculty (assigned instructor) or Admin
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$userRole = $user['role_name'] ?? 'User';

if ($userRole !== 'Faculty' && $userRole !== 'Admin') {
    jsonResponse(false, 'Forbidden: Only Faculty and Administrators can close attendance sessions.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? ($input['attendance_session_id'] ?? 0));

if (!$sessionId) {
    jsonResponse(false, 'Valid session_id is required.', [], 400);
}

$session = AttendanceService::findSession($sessionId);
if (!$session) {
    jsonResponse(false, 'Attendance session not found.', [], 404);
}

$facultyId = (int)$session['faculty_id'];
if ($userRole === 'Faculty') {
    $userFacId = (int)($user['faculty_id'] ?? 0);
    if ($facultyId !== $userFacId) {
        jsonResponse(false, 'Unauthorized: You are not assigned to instruct this timetable period.', [], 403);
    }
}

try {
    $stats = AttendanceService::closePeriodSession($sessionId, $facultyId);
    jsonResponse(true, "Attendance session {$session['session_code']} closed and finalized successfully.", $stats);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
