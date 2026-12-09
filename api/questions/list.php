<?php
/**
 * API: List Classroom Questions
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID required.', [], 400);
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("SELECT q.*, s.name as student_name, s.register_number,
                                 DATE_FORMAT(q.created_at, '%h:%i %p') as created_at_time 
                          FROM classroom_questions q
                          JOIN students s ON q.student_id = s.id
                          WHERE q.session_id = ?
                          ORDER BY q.is_answered ASC, q.created_at DESC");
    $stmt->execute([$sessionId]);
    $questions = $stmt->fetchAll();

    jsonResponse(true, 'Questions retrieved.', $questions);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
