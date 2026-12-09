<?php
/**
 * API: Validate Scanned QR Code Token (Student)
 * Endpoint: /api/attendance/validate-qr.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';
require_once __DIR__ . '/../../services/QRService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

if (!$studentId) {
    jsonResponse(false, 'Student profile record not found.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// Support either direct session_id + qr_token, or a raw qr_payload text string
$sessionIdentifier = $input['session_id'] ?? ($input['session_code'] ?? null);
$token = $input['qr_token'] ?? ($input['token'] ?? null);

if (empty($sessionIdentifier) && !empty($input['qr_payload'])) {
    $parsed = QRService::parseQRPayload($input['qr_payload']);
    if ($parsed) {
        $sessionIdentifier = $parsed['session_id'] ?? $parsed['session_code'];
        $token = $parsed['token'];
    }
}

if (empty($sessionIdentifier) || empty($token)) {
    jsonResponse(false, 'Invalid attendance QR code.', [], 400);
}

try {
    $result = AttendanceService::validateQR($studentId, $sessionIdentifier, $token);
    jsonResponse(true, $result['message'], $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
