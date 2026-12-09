<?php
/**
 * API: Get Student Roster and Attendance Status for Period Session
 * Endpoint: /api/attendance/roster.php
 * Role: Faculty only
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!$facultyId) {
    jsonResponse(false, 'Faculty profile not found.', [], 400);
}

$sessionId = (int)($_GET['session_id'] ?? ($_POST['session_id'] ?? 0));
if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $rosterData = AttendanceService::getPeriodRoster($sessionId, $facultyId);
    jsonResponse(true, 'Period roster retrieved successfully.', $rosterData);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
