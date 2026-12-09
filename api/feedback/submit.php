<?php
/**
 * API: Submit Classroom Feedback (Student)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId  = (int)($input['session_id'] ?? 0);
$rating     = max(1, min(5, (int)($input['rating'] ?? 5)));
$feedback   = trim($input['feedback'] ?? '');
$suggestion = trim($input['suggestion'] ?? '');

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("INSERT INTO feedback (session_id, student_id, rating, feedback_text, suggestion_text, created_at)
                          VALUES (?, ?, ?, ?, ?, NOW())
                          ON DUPLICATE KEY UPDATE rating = VALUES(rating), feedback_text = VALUES(feedback_text), suggestion_text = VALUES(suggestion_text)");
    $stmt->execute([$sessionId, $studentId, $rating, $feedback, $suggestion]);

    jsonResponse(true, 'Feedback submitted successfully. Thank you!');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
