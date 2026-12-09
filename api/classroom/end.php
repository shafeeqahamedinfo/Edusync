<?php
/**
 * API: End Interactive Classroom Session (Faculty)
 * Method: POST
 * Body: { "session_id": 1 }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';
require_once __DIR__ . '/../../services/LiveClassroomCommandService.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $summary = LiveClassroomAttendanceService::endLiveClassroomAndGenerateAttendance($sessionId, $user);
    $staffId = (int)($summary['session']['staff_id'] ?? $facultyId);
    $nextSchedule = $staffId > 0
        ? LiveClassroomCommandService::getNextPeriodOrDailySummary($staffId, $summary['session']['session_date'] ?? null)
        : null;
    jsonResponse(true, 'Classroom session ended and attendance generated automatically.', [
        'session_id'         => $sessionId,
        'attendance_summary' => $summary,
        'next_schedule'      => $nextSchedule,
    ]);
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
