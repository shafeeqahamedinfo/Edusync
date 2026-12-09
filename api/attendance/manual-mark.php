<?php
/**
 * API: Record Manual Attendance for Period Session
 * Endpoint: /api/attendance/manual-mark.php
 * Role: Faculty only
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);
$userId = (int)($user['id'] ?? 0);

if (!$facultyId) {
    jsonResponse(false, 'Faculty profile not found.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);
$records   = $input['records'] ?? [];
$reason    = trim($input['reason'] ?? '');
$finalize  = !empty($input['finalize']);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

if (!is_array($records) || empty($records)) {
    jsonResponse(false, 'At least one student attendance record is required.', [], 400);
}

try {
    $result = AttendanceService::manualSaveAttendance(
        $sessionId,
        $facultyId,
        $records,
        $reason,
        $finalize,
        $userId
    );
    jsonResponse(true, $result['message'], $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
