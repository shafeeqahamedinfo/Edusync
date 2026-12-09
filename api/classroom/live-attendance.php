<?php
/**
 * API: Real-Time Staff Live Attendance Dashboard (with filters)
 * Method: GET ?session_id=...&filter=all|joined|waiting|rejected|location_failed|pending_review|reentry_required
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomCommandService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$sessionId = (int)($_GET['session_id'] ?? 0);
$filter = trim((string)($_GET['filter'] ?? 'all'));

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $data = LiveClassroomCommandService::getLiveAttendanceDashboard($sessionId, $user, $filter);
    jsonResponse(true, 'Live attendance dashboard loaded.', $data);
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
