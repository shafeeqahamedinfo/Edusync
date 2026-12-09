<?php
/**
 * API: Start Attendance Session (Period-Wise)
 * Endpoint: /api/attendance/start.php
 * Roles: Faculty (assigned instructor) or Admin
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$userRole = $user['role_name'] ?? 'User';

if ($userRole !== 'Faculty' && $userRole !== 'Admin') {
    jsonResponse(false, 'Forbidden: Only Faculty and Administrators can start attendance sessions.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$sessionId = (int)($input['session_id'] ?? 0);
$timetableId = (int)($input['timetable_id'] ?? 0);
$date = trim($input['date'] ?? date('Y-m-d'));

$db = getDBConnection();

// Resolve sessionId from timetableId and date if sessionId is not provided
if (!$sessionId && $timetableId > 0) {
    AttendanceService::ensureDailySessions($date);
    $st = $db->prepare("SELECT id FROM attendance_sessions WHERE timetable_id = ? AND session_date = ?");
    $st->execute([$timetableId, $date]);
    $sessionId = (int)$st->fetchColumn();
}

if (!$sessionId) {
    jsonResponse(false, 'Valid session_id or timetable_id with date is required.', [], 400);
}

$method = strtoupper(trim($input['attendance_method'] ?? ($input['method'] ?? 'QR')));
if (!in_array($method, ['QR', 'PIN', 'QR_PIN', 'MANUAL'])) {
    $method = 'QR';
}

$expirationSeconds = (int)($input['expiration_seconds'] ?? 60);
if (!in_array($expirationSeconds, [30, 60, 120])) {
    $expirationSeconds = 60;
}

$customRadius = isset($input['geo_fence_radius']) ? (int)$input['geo_fence_radius'] : (isset($input['custom_radius']) ? (int)$input['custom_radius'] : null);

// Determine faculty ID: If Faculty, must be their own period; if Admin, can start on behalf of assigned faculty
$session = AttendanceService::findSession($sessionId);
if (!$session) {
    jsonResponse(false, 'Attendance session not found.', [], 404);
}

$facultyId = (int)$session['faculty_id'];
if ($userRole === 'Faculty') {
    $userFacId = (int)($user['faculty_id'] ?? 0);
    if ($facultyId !== $userFacId) {
        jsonResponse(false, 'Unauthorized: You are not assigned to instruct this timetable period.', [], 403);
    }
}

try {
    $result = AttendanceService::startPeriodSession(
        $sessionId,
        $facultyId,
        $method,
        $expirationSeconds,
        $customRadius
    );
    jsonResponse(true, "Attendance session started successfully via {$method}.", $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
