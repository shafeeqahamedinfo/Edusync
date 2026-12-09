<?php
/**
 * API: Delete Presentation Deck (Faculty & Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$presId = (int)($input['id'] ?? $_GET['id'] ?? 0);

if (!$presId) {
    jsonResponse(false, 'Presentation ID is required.', [], 400);
}

// Check ownership if Faculty
$stmt = $db->prepare("SELECT * FROM presentation_files WHERE id = ?");
$stmt->execute([$presId]);
$pres = $stmt->fetch();

if (!$pres) {
    jsonResponse(false, 'Presentation not found.', [], 404);
}

if ($user['role_name'] === 'Faculty' && (int)$pres['faculty_id'] !== (int)($user['faculty_id'] ?? 0)) {
    jsonResponse(false, 'Unauthorized to delete this presentation.', [], 403);
}

// Remove physical file if safe inside uploads/presentations/
if (!empty($pres['file_path'])) {
    $cleanPath = ltrim(str_replace(['../', '..\\'], '', $pres['file_path']), '/\\');
    $fullPath = __DIR__ . '/../../' . $cleanPath;
    if (file_exists($fullPath) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

$del = $db->prepare("DELETE FROM presentation_files WHERE id = ?");
$del->execute([$presId]);

logAudit($user['id'], 'DELETE_PRESENTATION', 'presentation_files', $presId, "Deleted presentation {$pres['title']}");

jsonResponse(true, 'Presentation deck deleted successfully.');
