<?php
/**
 * API: Attendance Reports Generation & Filtering
 * Endpoint: /api/attendance/reports.php
 * Roles: Admin (institution-wide), Faculty (restricted to assigned classes)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$userRole = $user['role_name'] ?? 'User';

if ($userRole !== 'Admin' && $userRole !== 'Faculty') {
    jsonResponse(false, 'Forbidden: Only Administrators and Faculty can access attendance reports.', [], 403);
}

$facultyId = ($userRole === 'Faculty') ? (int)($user['faculty_id'] ?? 0) : null;

$filters = [
    'type'              => trim($_GET['type'] ?? 'student'),
    'start_date'        => trim($_GET['start_date'] ?? ''),
    'end_date'          => trim($_GET['end_date'] ?? ''),
    'academic_year_id'  => !empty($_GET['academic_year_id']) ? (int)$_GET['academic_year_id'] : null,
    'semester_id'       => !empty($_GET['semester_id']) ? (int)$_GET['semester_id'] : null,
    'department_id'     => !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null,
    'class_id'          => !empty($_GET['class_id']) ? (int)$_GET['class_id'] : null,
    'section_id'        => !empty($_GET['section_id']) ? (int)$_GET['section_id'] : null,
    'subject_id'        => !empty($_GET['subject_id']) ? (int)$_GET['subject_id'] : null,
    'faculty_id'        => !empty($_GET['faculty_id']) ? (int)$_GET['faculty_id'] : null,
    'student'           => trim($_GET['student'] ?? ''),
    'status'            => trim($_GET['status'] ?? '')
];

try {
    $report = AttendanceService::getAttendanceReports($filters, $userRole, $facultyId);

    $db = getDBConnection();
    $metadata = [
        'academic_years' => $db->query("SELECT id, year_name, is_current FROM academic_years ORDER BY id DESC")->fetchAll(),
        'semesters'      => $db->query("SELECT id, name, semester_number FROM semesters ORDER BY semester_number")->fetchAll(),
        'departments'    => $db->query("SELECT id, name, code FROM departments WHERE status='active' ORDER BY name")->fetchAll(),
        'classes'        => $db->query("SELECT id, name, code, department_id FROM classes ORDER BY name")->fetchAll(),
        'sections'       => $db->query("SELECT id, name, class_id, department_id FROM sections ORDER BY name")->fetchAll(),
        'subjects'       => ($userRole === 'Faculty' && $facultyId > 0)
            ? $db->query("SELECT s.id, s.subject_name, s.subject_code FROM subjects s JOIN faculty_subjects fs ON s.id = fs.subject_id WHERE fs.faculty_id = $facultyId ORDER BY s.subject_name")->fetchAll()
            : $db->query("SELECT id, subject_name, subject_code, department_id FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll(),
        'faculty_list'   => ($userRole === 'Admin')
            ? $db->query("SELECT id, name, employee_id, department_id FROM faculty WHERE status='active' ORDER BY name")->fetchAll()
            : []
    ];

    jsonResponse(true, 'Attendance report generated successfully.', [
        'report'   => $report,
        'metadata' => $metadata
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
