<?php
/**
 * API: Conclude Live Presentation Session (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/PresentationService.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

$user = requireAnyRole(['Faculty', 'Admin']);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $summary = LiveClassroomAttendanceService::endLiveClassroomAndGenerateAttendance($sessionId, $user);
    jsonResponse(true, 'Presentation ended and attendance generated automatically.', ['attendance_summary' => $summary]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
