<?php
/**
 * API: Get Real-Time Classroom State (Slide Sync & Polling Fallback)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/PresentationService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

$studentId = ($user['role_name'] === 'Student') ? ($user['student_id'] ?? null) : null;

try {
    if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
        ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
    }
    $state = PresentationService::getSessionState($sessionId, $studentId);
    jsonResponse(true, 'State retrieved.', $state);
} catch (Exception $e) {
    $code = strcasecmp($user['role_name'] ?? '', 'Student') === 0 ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
