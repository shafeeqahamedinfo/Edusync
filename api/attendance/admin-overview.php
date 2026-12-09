<?php
/**
 * API: Admin Comprehensive Attendance Overview & Period Monitoring
 * Endpoint: /api/attendance/admin-overview.php
 * Roles: Admin only
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Admin');
$db = getDBConnection();

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? '') : ($_GET['action'] ?? 'overview');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($action)) {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!empty($input['action'])) {
        $action = $input['action'];
    }
}

// Action: Correct attendance
if ($action === 'correct') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $sessionId = (int)($input['session_id'] ?? 0);
    $studentId = (int)($input['student_id'] ?? 0);
    $newStatus = trim($input['status'] ?? '');
    $reason    = trim($input['reason'] ?? '');

    if (!$sessionId || !$studentId || empty($newStatus) || empty($reason)) {
        jsonResponse(false, 'session_id, student_id, new status, and correction reason are required.', [], 400);
    }

    try {
        $res = AttendanceService::correctAttendance(
            $sessionId,
            $studentId,
            $newStatus,
            $reason,
            (int)$user['id'],
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        );
        jsonResponse(true, $res['message'], $res);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
}

// Action: Overview of period attendance with filters
$date         = trim($_GET['date'] ?? date('Y-m-d'));
$departmentId = !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null;
$classId      = !empty($_GET['class_id']) ? (int)$_GET['class_id'] : null;
$sectionId    = !empty($_GET['section_id']) ? (int)$_GET['section_id'] : null;
$subjectId    = !empty($_GET['subject_id']) ? (int)$_GET['subject_id'] : null;
$facultyId    = !empty($_GET['faculty_id']) ? (int)$_GET['faculty_id'] : null;
$statusFilter = !empty($_GET['status']) ? trim($_GET['status']) : null;

try {
    $overview = AttendanceService::getAdminClassOverview(
        $date,
        $departmentId,
        $classId,
        $sectionId,
        $subjectId,
        $facultyId,
        $statusFilter
    );

    // Also include master dropdown data for filters
    $departments = $db->query("SELECT id, name, code FROM departments WHERE status='active' ORDER BY name")->fetchAll();
    $classes     = $db->query("SELECT id, name, code, department_id FROM classes ORDER BY name")->fetchAll();
    $sections    = $db->query("SELECT id, name, class_id, department_id FROM sections ORDER BY name")->fetchAll();
    $subjects    = $db->query("SELECT id, subject_name, subject_code, department_id FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
    $facultyList = $db->query("SELECT id, name, employee_id, department_id FROM faculty WHERE status='active' ORDER BY name")->fetchAll();

    jsonResponse(true, 'Admin attendance overview retrieved successfully.', [
        'overview'     => $overview,
        'departments'  => $departments,
        'classes'      => $classes,
        'sections'     => $sections,
        'subjects'     => $subjects,
        'faculty_list' => $facultyList
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
