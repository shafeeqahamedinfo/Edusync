<?php
/**
 * API: Delete Study Material (Faculty / Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$db = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$materialId = (int)($input['material_id'] ?? $_GET['material_id'] ?? 0);

if (!$materialId) {
    jsonResponse(false, 'Material ID required.', [], 400);
}

try {
    $stmt = $db->prepare("SELECT file_path FROM study_materials WHERE id = ?");
    $stmt->execute([$materialId]);
    $mat = $stmt->fetch();

    if ($mat && !empty($mat['file_path'])) {
        $abs = __DIR__ . '/../../' . $mat['file_path'];
        if (file_exists($abs)) @unlink($abs);
    }

    $db->prepare("DELETE FROM study_materials WHERE id = ?")->execute([$materialId]);
    jsonResponse(true, 'Material deleted.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
