<?php
/**
 * API: Staff & HOD Live Classroom Monitoring Dashboard (Strictly Read-Only)
 * Method: GET ONLY
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Monitoring and violation records are strictly read-only.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);

$filters = [
    'session_id'     => !empty($_GET['session_id']) ? (int)$_GET['session_id'] : null,
    'status'         => trim((string)($_GET['status'] ?? '')),
    'request_status' => trim((string)($_GET['request_status'] ?? '')),
    'subject_id'     => !empty($_GET['subject_id']) ? (int)$_GET['subject_id'] : null,
];

try {
    $data = ClassroomMonitorService::getMonitoringDashboardData($user, $filters);
    jsonResponse(true, 'Live classroom monitoring data retrieved.', $data);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
