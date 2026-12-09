<?php
/**
 * API: Publish or Unpublish Class Timetable (Admin)
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Admin');
$db = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sectionId = (int)($input['section_id'] ?? 0);
$isPublished = isset($input['is_published']) ? (int)$input['is_published'] : 1;

if (!$sectionId) {
    jsonResponse(false, 'Section ID is required.', [], 400);
}

try {
    $stmt = $db->prepare("UPDATE timetables SET is_published = ? WHERE section_id = ?");
    $stmt->execute([$isPublished, $sectionId]);
    $affected = $stmt->rowCount();

    $statusText = $isPublished ? 'published' : 'unpublished';
    jsonResponse(true, "Class timetable has been {$statusText} successfully.", [
        'section_id' => $sectionId,
        'is_published' => $isPublished,
        'updated_slots' => $affected
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
