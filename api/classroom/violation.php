<?php
/**
 * API: Record Classroom Activity Violation (Three-Strike Server-Side Engine)
 * Method: POST
 * Body: { "session_id": 1, "participation_id": 10, "violation_type": "TAB_SWITCH", "event_id": "evt_...", "device_type": "...", "browser_name": "..." }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

// Strict CSRF verification for state-changing violation POST
$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'CSRF validation failed.', [], 403);
}

$sessionId = (int)($input['session_id'] ?? 0);
$violationType = trim((string)($input['violation_type'] ?? ''));
$eventId = trim((string)($input['event_id'] ?? ''));

if (!$sessionId || $violationType === '' || $eventId === '') {
    jsonResponse(false, 'session_id, violation_type, and event_id are required.', [], 400);
}

try {
    $result = ClassroomMonitorService::recordViolation($sessionId, (int)$user['id'], $violationType, $eventId, [
        'participation_id' => !empty($input['participation_id']) ? (int)$input['participation_id'] : null,
        'device_type'      => $input['device_type'] ?? 'Desktop',
        'browser_name'     => $input['browser_name'] ?? 'Unknown',
        'details'          => $input['details'] ?? '',
    ]);
    jsonResponse(true, $result['warning_message'] ?? 'Violation processed.', $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
