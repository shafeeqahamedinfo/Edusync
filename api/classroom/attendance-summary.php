<?php
/**
 * API: Live Classroom Attendance Summary (Staff & HOD)
 * Method: GET ?session_id=1
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$sessionId = (int)($_GET['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'session_id is required.', [], 400);
}

try {
    $summary = LiveClassroomAttendanceService::getAttendanceSummary($sessionId, $user);
    jsonResponse(true, 'Live classroom attendance summary retrieved.', $summary);
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
