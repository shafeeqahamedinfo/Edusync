<?php
/**
 * Legacy API Bridge: Save Timetable (creates or updates with full conflict detection)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

require_once __DIR__ . '/../../middleware/role.php';
$user = requireTimetableManagePermission();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$id = (int)($input['id'] ?? 0);

try {
    if ($id > 0) {
        $entry = TimetableService::updateEntry($id, $input, (int)$user['id']);
        jsonResponse(true, 'Timetable entry updated successfully. Stakeholders notified.', $entry);
    } else {
        $entry = TimetableService::createEntry($input, (int)$user['id']);
        jsonResponse(true, 'Timetable entry scheduled successfully. Stakeholders notified.', $entry, 201);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
