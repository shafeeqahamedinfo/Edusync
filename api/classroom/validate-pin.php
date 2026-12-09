<?php
/**
 * API: Validate Classroom PIN (without starting participation yet)
 * Method: POST
 * Body: { "code": "123456" } or { "session_id": 1 }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$codeOrId = trim((string)($input['code'] ?? $input['session_id'] ?? $_GET['code'] ?? $_GET['session_id'] ?? ''));
if ($codeOrId === '') {
    jsonResponse(false, 'Please enter a valid 6-digit live classroom PIN.', [], 400);
}

try {
    $details = ClassroomMonitorService::validatePinAndAccess($codeOrId, (int)$user['id']);
    jsonResponse(true, 'Classroom PIN validated successfully.', $details);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 403);
}
