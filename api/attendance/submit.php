<?php
/**
 * API: Submit & Finalize Period Attendance (or Single Student Correction)
 * Endpoint: /api/attendance/submit.php
 * Roles: Faculty (assigned instructor) or Admin
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$userRole = $user['role_name'] ?? 'User';

if ($userRole !== 'Faculty' && $userRole !== 'Admin') {
    jsonResponse(false, 'Forbidden: Only Faculty and Administrators can submit attendance.', [], 403);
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
$actingUserId = (int)$user['id'];

// Check authorization: If Faculty, must be their own period (unless admin)
if ($userRole === 'Faculty') {
    $userFacId = (int)($user['faculty_id'] ?? 0);
    if ($facultyId !== $userFacId) {
        jsonResponse(false, 'Unauthorized: You are not assigned to instruct this timetable period.', [], 403);
    }
}

$reason   = trim($input['reason'] ?? ($input['remarks'] ?? ''));
$finalize = !empty($input['finalize']) && ($input['finalize'] === true || $input['finalize'] === 'true' || $input['finalize'] == 1);

// Case 1: Single Student Correction submitted directly
if (!empty($input['student_id']) && !empty($input['status'])) {
    $studentId = (int)$input['student_id'];
    $newStatus = trim($input['status']);

    try {
        $result = AttendanceService::correctAttendance(
            $sessionId,
            $studentId,
            $newStatus,
            $reason ?: 'Attendance record correction',
            $actingUserId,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        );
        jsonResponse(true, $result['message'], $result);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
}

// Case 2: Batch Roster Attendance submission
$records = $input['records'] ?? ($input['attendance'] ?? []);
if (!is_array($records) || empty($records)) {
    jsonResponse(false, 'Student attendance records array is required.', [], 400);
}

try {
    $result = AttendanceService::manualSaveAttendance(
        $sessionId,
        $facultyId,
        $records,
        $reason,
        $finalize,
        $actingUserId
    );
    jsonResponse(true, $result['message'], $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
