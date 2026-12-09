<?php
/**
 * API: Start Interactive Classroom Presentation Session (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/PresentationService.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$presentationId = (int)($input['presentation_id'] ?? 0);
$sectionId      = (int)($input['section_id'] ?? 0);
$timetableId    = !empty($input['timetable_id']) ? (int)$input['timetable_id'] : null;

if (!$presentationId || (!$sectionId && !$timetableId)) {
    jsonResponse(false, 'Presentation and Section are required.', [], 400);
}

try {
    $result = PresentationService::startSession($facultyId, $presentationId, $sectionId, $timetableId);
    if (!empty($result['session_id'])) {
        $result['live_class_session'] = LiveClassroomAttendanceService::syncLiveClassSession((int)$result['session_id'], $input);
    }
    jsonResponse(true, 'Classroom session launched successfully.', $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
