<?php
/**
 * API: Student Personal Attendance History
 * Endpoint: /api/attendance/student-history.php
 * Roles: Student (view own records), or Faculty/Admin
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
    jsonResponse(false, 'Student identification not found or required.', [], 400);
}

$startDate = trim($_GET['start_date'] ?? '');
$endDate   = trim($_GET['end_date'] ?? '');
$subjectId = (int)($_GET['subject_id'] ?? 0);
$month     = trim($_GET['month'] ?? ''); // e.g. "2026-10"

if (!empty($month) && preg_match('/^\d{4}-\d{2}$/', $month)) {
    $startDate = $month . '-01';
    $endDate   = date('Y-m-t', strtotime($startDate));
}

try {
    $history = AttendanceService::getStudentHistory($studentId, $startDate ?: null, $endDate ?: null, $subjectId ?: null);
    $summary = AttendanceService::getStudentAttendanceSummary($studentId);

    jsonResponse(true, 'Student attendance history retrieved successfully.', [
        'history'   => $history,
        'summary'   => $summary
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
