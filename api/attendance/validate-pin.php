<?php
/**
 * API: Pre-validate PIN Code for Attendance (Student)
 * Endpoint: /api/attendance/validate-pin.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

if (!$studentId) {
    jsonResponse(false, 'Student profile record not found.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionIdentifier = $input['session_id'] ?? ($input['session_code'] ?? null);
$pin = trim((string)($input['pin_code'] ?? ($input['pin'] ?? '')));

if (empty($pin)) {
    jsonResponse(false, 'Please enter a 6-digit attendance PIN.', [], 400);
}

// Auto-detect active session if not passed
if (empty($sessionIdentifier)) {
    $db = getDBConnection();
    $activeStmt = $db->prepare("SELECT s.id 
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

try {
    $res = AttendanceService::validatePIN($studentId, $sessionIdentifier, $pin);
    jsonResponse(true, $res['message'], $res);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
