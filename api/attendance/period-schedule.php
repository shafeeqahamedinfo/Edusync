<?php
/**
 * API: Get Period-Wise Timetable Attendance Schedule
 * Endpoint: /api/attendance/period-schedule.php
 * Supports Faculty, Student, and Admin roles
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$role = $user['role_name'] ?? '';

$date = trim($_GET['date'] ?? ($_POST['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

try {
    if ($role === 'Faculty') {
        $facultyId = (int)($user['faculty_id'] ?? 0);
        if (!$facultyId) {
            jsonResponse(false, 'Faculty profile not found.', [], 400);
        }
        $data = AttendanceService::getFacultyPeriodSchedule($facultyId, $date);
        jsonResponse(true, 'Period schedule retrieved successfully.', $data);

    } elseif ($role === 'Student') {
        $studentId = (int)($user['student_id'] ?? 0);
        if (!$studentId) {
            jsonResponse(false, 'Student profile not found.', [], 400);
        }
        $data = AttendanceService::getStudentPeriodSchedule($studentId, $date);
        jsonResponse(true, 'Student period schedule retrieved successfully.', $data);

    } elseif ($role === 'Admin') {
        $facultyId = (int)($_GET['faculty_id'] ?? ($_POST['faculty_id'] ?? 0));
        $studentId = (int)($_GET['student_id'] ?? ($_POST['student_id'] ?? 0));

        if ($facultyId > 0) {
            $data = AttendanceService::getFacultyPeriodSchedule($facultyId, $date);
            jsonResponse(true, 'Faculty period schedule retrieved.', $data);
        } elseif ($studentId > 0) {
            $data = AttendanceService::getStudentPeriodSchedule($studentId, $date);
            jsonResponse(true, 'Student period schedule retrieved.', $data);
        } else {
            // Default to faculty 1
            $data = AttendanceService::getFacultyPeriodSchedule(1, $date);
            jsonResponse(true, 'Default period schedule retrieved.', $data);
        }
    } else {
        jsonResponse(false, 'Unauthorized access.', [], 403);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
