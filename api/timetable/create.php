<?php
/**
 * API: Create Timetable Entry
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

require_once __DIR__ . '/../../middleware/role.php';
$user = requireTimetableManagePermission();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

try {
    $entry = TimetableService::createEntry($input, (int)$user['id']);
    jsonResponse(true, 'Timetable entry scheduled successfully. Relevant faculty and students notified.', $entry, 201);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
