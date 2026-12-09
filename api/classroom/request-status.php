<?php
/**
 * API: Poll Student Entry / Re-entry Approval Status & Exit Summary
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireRole('Student');
$sessionId = (int)($_GET['session_id'] ?? $_GET['live_class_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'session_id is required.', [], 400);
}

try {
    $data = ClassroomMonitorService::getStudentRequestStatus($sessionId, (int)$user['id']);
    jsonResponse(true, 'Request status retrieved.', $data);
} catch (Exception $e) {
    $code = (str_contains($e->getMessage(), 'Denied') || str_contains($e->getMessage(), 'Access')) ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
