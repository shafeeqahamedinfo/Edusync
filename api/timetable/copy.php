<?php
/**
 * API: Copy Timetable Between Sections
 * Method: POST
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();
if ($user['role_name'] !== 'Admin') {
    jsonResponse(false, 'Unauthorized. Admin permission required to copy timetables.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sourceSectionId = (int)($input['source_section_id'] ?? 0);
$targetSectionId = (int)($input['target_section_id'] ?? 0);

if (!$sourceSectionId || !$targetSectionId) {
    jsonResponse(false, 'Both Source Section and Target Section are required.', [], 400);
}

if ($sourceSectionId === $targetSectionId) {
    jsonResponse(false, 'Source and Target sections cannot be the same.', [], 400);
}

try {
    $result = TimetableService::copyTimetable($sourceSectionId, $targetSectionId, (int)$user['id']);
    jsonResponse(true, $result['message'], $result);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
