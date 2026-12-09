<?php
/**
 * API: Submit Assignment (Student)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

$assignmentId    = (int)($_POST['assignment_id'] ?? 0);
$submissionText  = trim($_POST['submission_text'] ?? '');

if (!$assignmentId) {
    jsonResponse(false, 'Assignment ID required.', [], 400);
}

$db = getDBConnection();

// Check assignment validity and deadline
$stmt = $db->prepare("SELECT * FROM assignments WHERE id = ?");
$stmt->execute([$assignmentId]);
$assignment = $stmt->fetch();

if (!$assignment) {
    jsonResponse(false, 'Assignment not found.', [], 400);
}

$filePath = null;
if (!empty($_FILES['submission_file']['name']) && $_FILES['submission_file']['error'] === UPLOAD_ERR_OK) {
    $dir = __DIR__ . '/../../uploads/submissions/';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $ext = pathinfo($_FILES['submission_file']['name'], PATHINFO_EXTENSION);
    $safeName = 'subm_' . $studentId . '_' . time() . '.' . $ext;
    if (move_uploaded_file($_FILES['submission_file']['tmp_name'], $dir . $safeName)) {
        $filePath = 'uploads/submissions/' . $safeName;
    }
}

try {
    $ins = $db->prepare("INSERT INTO assignment_submissions 
        (assignment_id, student_id, submission_text, file_path, submitted_at) 
        VALUES (?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE submission_text = VALUES(submission_text), file_path = COALESCE(VALUES(file_path), file_path), submitted_at = NOW()");
    $ins->execute([$assignmentId, $studentId, $submissionText, $filePath]);

    logAudit($user['id'], 'SUBMIT_ASSIGNMENT', 'assignment_submissions', $assignmentId, "Submitted assignment {$assignment['title']}");

    jsonResponse(true, 'Assignment submission uploaded successfully.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
