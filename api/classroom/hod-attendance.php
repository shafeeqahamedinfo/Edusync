<?php
/**
 * API: HOD / Admin Institution-Wide Live Classroom Attendance & GPS Audit Monitoring
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$filters = [
    'department_id'    => !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null,
    'academic_year_id' => !empty($_GET['academic_year_id']) ? (int)$_GET['academic_year_id'] : null,
    'program_id'       => !empty($_GET['program_id']) ? (int)$_GET['program_id'] : null,
    'semester_id'      => !empty($_GET['semester_id']) ? (int)$_GET['semester_id'] : null,
    'section_id'       => !empty($_GET['section_id']) ? (int)$_GET['section_id'] : null,
    'subject_id'       => !empty($_GET['subject_id']) ? (int)$_GET['subject_id'] : null,
    'faculty_id'       => !empty($_GET['faculty_id']) ? (int)$_GET['faculty_id'] : null,
    'classroom_id'     => !empty($_GET['classroom_id']) ? (int)$_GET['classroom_id'] : null,
    'session_date'     => !empty($_GET['session_date']) ? trim((string)$_GET['session_date']) : null,
    'session_status'   => !empty($_GET['session_status']) ? trim((string)$_GET['session_status']) : null,
    'live_class_id'    => !empty($_GET['live_class_id']) ? (int)$_GET['live_class_id'] : null,
];

try {
    $data = LiveClassroomAttendanceService::getHodAttendanceMonitoring($user, $filters);
    jsonResponse(true, 'HOD attendance monitoring data retrieved.', $data);
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
