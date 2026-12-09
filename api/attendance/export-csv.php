<?php
/**
 * API: Attendance Reports CSV Export
 * Endpoint: /api/attendance/export-csv.php
 * Roles: Admin (institution-wide), Faculty (restricted to assigned classes)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$userRole = $user['role_name'] ?? 'User';

if ($userRole !== 'Admin' && $userRole !== 'Faculty') {
    die("Unauthorized access to CSV export.");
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

AttendanceService::exportAttendanceCSV($filters, $userRole, $facultyId);
