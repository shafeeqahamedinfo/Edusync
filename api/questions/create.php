<?php
/**
 * API: Submit Live Classroom Question (Student)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);
$question  = trim($input['question'] ?? '');

if (!$sessionId || empty($question)) {
    jsonResponse(false, 'Session ID and Question text are required.', [], 400);
}

try {
    $db = getDBConnection();

    // Verify session is active
    $sStmt = $db->prepare("SELECT id FROM presentation_sessions WHERE id = ? AND status IN ('active', 'paused')");
    $sStmt->execute([$sessionId]);
    if (!$sStmt->fetch()) {
        jsonResponse(false, 'Classroom session is not active.', [], 400);
    }

    $stmt = $db->prepare("INSERT INTO classroom_questions (session_id, student_id, question_text, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$sessionId, $studentId, $question]);

    jsonResponse(true, 'Question submitted to instructor.', [
        'question_id' => (int)$db->lastInsertId()
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
