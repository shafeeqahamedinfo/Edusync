<?php
/**
 * API: Delete Timetable Entry or Entire Class Timetable
 * Method: POST / DELETE
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireTimetableManagePermission();
$db = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$id = (int)($input['id'] ?? ($_GET['id'] ?? 0));
$sectionId = (int)($input['section_id'] ?? ($_GET['section_id'] ?? 0));
$action = $input['action'] ?? ($_GET['action'] ?? '');

if ($action === 'delete_all' || $sectionId > 0 && !$id) {
    if (!$sectionId) {
        jsonResponse(false, 'Section ID is required to delete class timetable.', [], 400);
    }
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("DELETE FROM timetables WHERE section_id = ?");
        $stmt->execute([$sectionId]);
        $count = $stmt->rowCount();
        $db->commit();

        logAudit((int)$user['id'], 'DELETE_CLASS_TIMETABLE', 'timetables', $sectionId, "Deleted all {$count} timetable slots for section ID {$sectionId}");
        jsonResponse(true, "Entire class timetable ({$count} entries) deleted successfully.", ['deleted_count' => $count]);
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        jsonResponse(false, $e->getMessage(), [], 500);
    }
    exit;
}

if (!$id) {
    jsonResponse(false, 'Timetable entry ID is required.', [], 400);
}

try {
    TimetableService::deleteEntry($id, (int)$user['id']);
    jsonResponse(true, 'Timetable entry deleted successfully. Stakeholders notified of schedule cancellation.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
