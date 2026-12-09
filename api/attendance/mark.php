<?php
/**
 * API: Mark Attendance (Dynamic QR, 6-Digit PIN, and QR + PIN Verification Pipeline)
 * Endpoint: /api/attendance/mark.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';
require_once __DIR__ . '/../../services/QRService.php';
require_once __DIR__ . '/../../services/PINService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

if (!$studentId) {
    jsonResponse(false, 'Student profile record not found.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// Support either direct session identifier or auto-detect from active section session
$sessionIdentifier = $input['attendance_session_id'] ?? ($input['session_id'] ?? ($input['session_code'] ?? null));
$token             = $input['qr_token'] ?? ($input['token'] ?? null);
$pin               = $input['pin_code'] ?? ($input['pin'] ?? null);

// If QR payload string is passed, parse session & token
if (!empty($input['qr_payload'])) {
    $parsed = QRService::parseQRPayload($input['qr_payload']);
    if ($parsed) {
        $sessionIdentifier = $parsed['session_id'] ?? $parsed['session_code'];
        $token = $parsed['token'];
    }
}

// If sessionIdentifier was not explicitly provided (e.g. direct PIN entry), look up active session for student's section
if (empty($sessionIdentifier)) {
    $db = getDBConnection();
    $activeStmt = $db->prepare("SELECT s.id, s.session_code, s.attendance_method 
                                FROM attendance_sessions s 
                                JOIN students stud ON s.section_id = stud.section_id 
                                WHERE stud.id = ? AND s.status = 'active' 
                                ORDER BY s.started_at DESC LIMIT 1");
    $activeStmt->execute([$studentId]);
    $found = $activeStmt->fetch();
    if ($found) {
        $sessionIdentifier = (int)$found['id'];
    } else {
        jsonResponse(false, 'No active attendance session is currently open for your section.', [], 400);
    }
}

$latitude  = isset($input['latitude']) ? (float)$input['latitude'] : null;
$longitude = isset($input['longitude']) ? (float)$input['longitude'] : null;
$accuracy  = isset($input['accuracy']) ? (float)$input['accuracy'] : (isset($input['gps_accuracy']) ? (float)$input['gps_accuracy'] : null);

if (empty($token) && empty($pin)) {
    jsonResponse(false, 'Attendance credentials required. Please scan the QR code or enter the 4-digit PIN.', [], 400);
}

if ($latitude === null || $longitude === null) {
    jsonResponse(false, 'Location permission is required for attendance verification.', [], 400);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

try {
    $result = AttendanceService::validateAndMarkAttendance(
        $studentId,
        $sessionIdentifier,
        $token,
        $latitude,
        $longitude,
        $accuracy,
        $ip,
        $ua,
        $pin
    );
    jsonResponse(true, $result['message'], $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
