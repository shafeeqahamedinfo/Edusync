<?php
/**
 * API: Delete Question (Faculty / Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireAnyRole(['Faculty', 'Admin']);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$questionId = (int)($input['question_id'] ?? $_GET['question_id'] ?? 0);

if (!$questionId) {
    jsonResponse(false, 'Question ID required.', [], 400);
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("DELETE FROM classroom_questions WHERE id = ?");
    $stmt->execute([$questionId]);

    jsonResponse(true, 'Question removed.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
