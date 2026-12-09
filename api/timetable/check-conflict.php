<?php
/**
 * API: Pre-validate Timetable Scheduling Conflicts
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();
if (!in_array($user['role_name'], ['Admin', 'Faculty'])) {
    jsonResponse(false, 'Unauthorized. Admin or Faculty permission required.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$excludeId = (int)($input['id'] ?? 0);

$result = TimetableService::checkConflicts($input, $excludeId);

if ($result['conflict']) {
    jsonResponse(false, $result['message'], ['conflict' => true, 'conflicts' => $result['conflicts']], 409);
} else {
    jsonResponse(true, 'No scheduling conflicts detected. Slot is available.', ['conflict' => false, 'available' => true]);
}
