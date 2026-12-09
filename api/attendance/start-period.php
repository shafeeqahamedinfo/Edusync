<?php
/**
 * API: Start Period Attendance Session
 * Endpoint: /api/attendance/start-period.php
 * Role: Faculty only (assigned instructor)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!$facultyId) {
    jsonResponse(false, 'Faculty profile not found for this account.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$sessionId = (int)($input['session_id'] ?? 0);
if (!$sessionId) {
    jsonResponse(false, 'Valid session_id is required.', [], 400);
}

$method = strtoupper(trim($input['attendance_method'] ?? ($input['method'] ?? 'QR')));
if (!in_array($method, ['QR', 'PIN', 'QR_PIN', 'MANUAL'])) {
    $method = 'QR';
}

$expirationSeconds = (int)($input['expiration_seconds'] ?? 60);
if (!in_array($expirationSeconds, [30, 60, 120])) {
    $expirationSeconds = 60;
}

$customRadius = isset($input['geo_fence_radius']) ? (int)$input['geo_fence_radius'] : null;

try {
    $result = AttendanceService::startPeriodSession(
        $sessionId,
        $facultyId,
        $method,
        $expirationSeconds,
        $customRadius
    );
    jsonResponse(true, "Attendance for period session started successfully via {$method}.", $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
