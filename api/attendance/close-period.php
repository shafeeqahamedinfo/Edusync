<?php
/**
 * API: Close Active Period Attendance Session
 * Endpoint: /api/attendance/close-period.php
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

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $stats = AttendanceService::closePeriodSession($sessionId, $facultyId);
    jsonResponse(true, 'Period attendance session concluded and finalized successfully.', $stats);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
