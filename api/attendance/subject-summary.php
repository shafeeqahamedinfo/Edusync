<?php
/**
 * API: Subject-Wise Attendance Summary & Eligibility
 * Endpoint: /api/attendance/subject-summary.php
 * Roles: Student (view own subjects), or Faculty/Admin
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$userRole = $user['role_name'] ?? 'User';

$studentId = 0;
if ($userRole === 'Student') {
    $studentId = (int)($user['student_id'] ?? 0);
} elseif ($userRole === 'Admin' || $userRole === 'Faculty') {
    $studentId = (int)($_GET['student_id'] ?? 0);
}

if (!$studentId) {
    jsonResponse(false, 'Student profile identification required.', [], 400);
}

try {
    $summary = AttendanceService::getStudentAttendanceSummary($studentId);
    jsonResponse(true, 'Subject-wise attendance summary retrieved.', $summary);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
