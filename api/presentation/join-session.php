<?php
/**
 * API: Student Join Classroom Session via 6-Digit Code
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/PresentationService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$code = trim($input['code'] ?? $_GET['code'] ?? '');

if (empty($code)) {
    jsonResponse(false, 'Please enter a valid 6-digit classroom code.', [], 400);
}

try {
    // Strictly enforce staff approval before allowing student entry
    $sessionState = ClassroomMonitorService::joinClassroom($code, (int)$user['id']);
    jsonResponse(true, 'Joined classroom session successfully.', $sessionState);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 403);
}
