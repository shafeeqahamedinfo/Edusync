<?php
/**
 * API: Rotate Temporary Attendance PIN (Faculty)
 * Endpoint: /api/attendance/rotate-pin.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? ($_GET['session_id'] ?? 0));

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $rotated = AttendanceService::rotatePIN($sessionId, $facultyId);
    jsonResponse(true, 'Attendance PIN rotated successfully.', $rotated);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
