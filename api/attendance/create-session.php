<?php
/**
 * API: Create Dynamic Attendance Session (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!$facultyId) {
    jsonResponse(false, 'Faculty profile not found for this account.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$subjectId         = (int)($input['subject_id'] ?? 0);
$sectionId         = (int)($input['section_id'] ?? 0);
$classroomId       = (int)($input['classroom_id'] ?? 0);
$expirationSeconds = (int)($input['expiration_seconds'] ?? 60);
$customRadius      = isset($input['geo_fence_radius']) ? (int)$input['geo_fence_radius'] : (isset($input['allowed_radius']) ? (int)$input['allowed_radius'] : null);

if (!$subjectId || !$sectionId || !$classroomId) {
    jsonResponse(false, 'Subject, Section, and Classroom are required.', [], 400);
}

// Allowed expiration windows: 30, 60, 120 seconds
if (!in_array($expirationSeconds, [30, 60, 120])) {
    $expirationSeconds = 60;
}

$attendanceMethod  = strtoupper(trim($input['attendance_method'] ?? 'QR'));
if (!in_array($attendanceMethod, ['QR', 'PIN', 'QR_PIN'])) {
    $attendanceMethod = 'QR';
}

$durationMinutes   = (int)($input['session_duration'] ?? ($input['duration_minutes'] ?? 30));
$startTime         = !empty($input['start_time']) ? trim($input['start_time']) : null;
$endTime           = !empty($input['end_time']) ? trim($input['end_time']) : null;

$timetableId       = !empty($input['timetable_id']) ? (int)$input['timetable_id'] : null;

try {
    $sessionData = AttendanceService::createSession(
        $facultyId,
        $subjectId,
        $sectionId,
        $classroomId,
        $expirationSeconds,
        $customRadius,
        $attendanceMethod,
        $durationMinutes,
        $startTime,
        $endTime,
        $timetableId
    );
    jsonResponse(true, "Attendance session ({$attendanceMethod}) started successfully.", $sessionData);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
