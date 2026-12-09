<?php
/**
 * API: Get Student Participation Status
 * Method: GET
 * Query: ?session_id=1
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $status = ClassroomMonitorService::getParticipationStatus($sessionId, (int)$user['id']);
    jsonResponse(true, 'Participation status retrieved.', $status);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
