<?php
/**
 * API: Grade Assignment Submission (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$submissionId  = (int)($input['submission_id'] ?? 0);
$marksObtained = isset($input['marks_obtained']) ? (float)$input['marks_obtained'] : null;
$feedback      = trim($input['feedback'] ?? '');

if (!$submissionId || $marksObtained === null) {
    jsonResponse(false, 'Submission ID and marks obtained are required.', [], 400);
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("UPDATE assignment_submissions 
                          SET marks_obtained = ?, feedback = ?, graded_at = NOW(), graded_by = ? 
                          WHERE id = ?");
    $stmt->execute([$marksObtained, $feedback, $facultyId, $submissionId]);

    // Send notification to student
    $sStmt = $db->prepare("SELECT stud.user_id, a.title FROM assignment_submissions sub
                           JOIN students stud ON sub.student_id = stud.id
                           JOIN assignments a ON sub.assignment_id = a.id
                           WHERE sub.id = ?");
    $sStmt->execute([$submissionId]);
    $info = $sStmt->fetch();
    if ($info) {
        NotificationService::send((int)$info['user_id'], "Assignment Graded: {$info['title']}", "You received $marksObtained marks. Feedback: $feedback", 'assignments', 'normal', '/edu/student/assignments.php');
    }

    jsonResponse(true, 'Submission graded and student notified.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
