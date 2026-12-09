<?php
/**
 * API: Refresh Dynamic QR Token for Active Session
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$sessionId = (int)($_GET['session_id'] ?? $_POST['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $refreshed = AttendanceService::refreshToken($sessionId, $facultyId);
    jsonResponse(true, 'QR Token refreshed.', $refreshed);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
