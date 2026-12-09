<?php
/**
 * API: Create Assignment (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$title       = trim($_POST['title'] ?? '');
$subjectId   = (int)($_POST['subject_id'] ?? 0);
$sectionId   = (int)($_POST['section_id'] ?? 0);
$description = trim($_POST['description'] ?? '');
$deadline    = trim($_POST['deadline'] ?? '');
$maxMarks    = (int)($_POST['max_marks'] ?? 100);

if (empty($title) || !$subjectId || !$sectionId || empty($deadline)) {
    jsonResponse(false, 'Title, Subject, Section, and Deadline are required.', [], 400);
}

$attachmentPath = null;
if (!empty($_FILES['attachment']['name']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
    $dir = __DIR__ . '/../../uploads/assignments/';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $ext = pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION);
    $safeName = 'asgn_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (move_uploaded_file($_FILES['attachment']['tmp_name'], $dir . $safeName)) {
        $attachmentPath = 'uploads/assignments/' . $safeName;
    }
}

try {
    $db = getDBConnection();
    $stmt = $db->prepare("INSERT INTO assignments (faculty_id, subject_id, section_id, title, description, deadline, max_marks, attachment_path, status, created_at)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())");
    $stmt->execute([$facultyId, $subjectId, $sectionId, $title, $description, $deadline, $maxMarks, $attachmentPath]);
    $assignmentId = (int)$db->lastInsertId();

    // Send notifications to enrolled students in this section
    $studStmt = $db->prepare("SELECT user_id FROM students WHERE section_id = ?");
    $studStmt->execute([$sectionId]);
    $studentUsers = $studStmt->fetchAll();

    foreach ($studentUsers as $su) {
        NotificationService::send((int)$su['user_id'], "New Assignment: $title", "Deadline: $deadline. Maximum marks: $maxMarks.", 'assignments', 'normal', '/edu/student/assignments.php');
    }

    logAudit($user['id'], 'CREATE_ASSIGNMENT', 'assignments', $assignmentId, "Created assignment $title");

    jsonResponse(true, 'Assignment created successfully and notifications dispatched to students.', [
        'assignment_id' => $assignmentId
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
