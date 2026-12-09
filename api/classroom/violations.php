<?php
/**
 * API: Get Violation Count & Read-Only Violation History
 * Method: GET ONLY (Modification/Deletion strictly prohibited)
 * Query: ?session_id=1
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(false, 'Violation history is immutable and read-only.', [], 405);
}

$user = requireAuth();
$role = $user['role_name'] ?? '';
$sessionId = (int)($_GET['session_id'] ?? 0);

try {
    if (strcasecmp($role, 'Student') === 0) {
        if (!$sessionId) {
            jsonResponse(false, 'Session ID is required.', [], 400);
        }
        $data = ClassroomMonitorService::getStudentViolations($sessionId, (int)$user['id']);
        jsonResponse(true, 'Student violation summary retrieved.', $data);
    } elseif (in_array($role, ['Faculty', 'Admin'], true)) {
        $filters = [];
        if ($sessionId) {
            $filters['session_id'] = $sessionId;
        }
        $data = ClassroomMonitorService::getMonitoringDashboardData($user, $filters);
        jsonResponse(true, 'Classroom monitoring violation history retrieved.', $data);
    } else {
        jsonResponse(false, 'Forbidden.', [], 403);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
