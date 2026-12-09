<?php
/**
 * API: Get Live Classroom Details
 * Method: GET
 * Query: ?session_id=1
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $details = ClassroomMonitorService::getClassroomDetails($sessionId, $user);
    jsonResponse(true, 'Live classroom details fetched.', $details);
} catch (Exception $e) {
    $code = str_contains($e->getMessage(), 'Access Denied') ? 403 : 404;
    jsonResponse(false, $e->getMessage(), [], $code);
}
