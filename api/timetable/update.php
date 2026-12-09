<?php
/**
 * API: Update Timetable Entry
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

require_once __DIR__ . '/../../middleware/role.php';
$user = requireTimetableManagePermission();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$id = (int)($input['id'] ?? ($_GET['id'] ?? 0));

if (!$id) {
    jsonResponse(false, 'Timetable entry ID is required.', [], 400);
}

try {
    $entry = TimetableService::updateEntry($id, $input, (int)$user['id']);
    jsonResponse(true, 'Timetable entry updated successfully. Affected stakeholders notified.', $entry);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
