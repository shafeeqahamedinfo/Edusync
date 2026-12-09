<?php
/**
 * API: Answer Live Question (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$questionId = (int)($input['question_id'] ?? 0);
$answer     = trim($input['answer'] ?? '');

if (!$questionId || empty($answer)) {
    jsonResponse(false, 'Question ID and Answer text required.', [], 400);
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("UPDATE classroom_questions SET answer_text = ?, is_answered = 1, answered_by = ?, answered_at = NOW() WHERE id = ?");
    $stmt->execute([$answer, $facultyId, $questionId]);

    jsonResponse(true, 'Answer saved and broadcasted to students.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
