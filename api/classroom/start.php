<?php
/**
 * API: Launch Interactive Classroom Session (Faculty)
 * Method: POST
 * Body: {
 *   "timetable_id": 1,
 *   "presentation_id": 1, (optional)
 *   "subject_id": 1, (optional if timetable_id provided)
 *   "section_id": 1  (optional if timetable_id provided)
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);
if (!$facultyId) {
    jsonResponse(false, 'Faculty profile not found for this account.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$timetableId    = !empty($input['timetable_id']) ? (int)$input['timetable_id'] : null;
$presentationId = !empty($input['presentation_id']) ? (int)$input['presentation_id'] : null;
$subjectId      = !empty($input['subject_id']) ? (int)$input['subject_id'] : null;
$sectionId      = !empty($input['section_id']) ? (int)$input['section_id'] : null;
$classroomId    = !empty($input['classroom_id']) ? (int)$input['classroom_id'] : null;

try {
    if ($classroomId) {
        $sessionData = LiveClassroomAttendanceService::startLiveClassroomWithAttendance($facultyId, $input);
    } else {
        $sessionData = ClassroomService::startSession(
            $facultyId,
            $timetableId,
            $presentationId,
            $subjectId,
            $sectionId,
            $classroomId
        );
        $sessionData['live_class_session'] = LiveClassroomAttendanceService::syncLiveClassSession((int)$sessionData['session_id'], $input);
    }
    jsonResponse(true, 'Interactive Classroom Session started successfully.', $sessionData);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
