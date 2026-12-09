<?php
/**
 * API: List Assignment Submissions & Grade (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$db = getDBConnection();

$assignmentId = (int)($_GET['assignment_id'] ?? 0);
if (!$assignmentId) {
    jsonResponse(false, 'Assignment ID required.', [], 400);
}

$stmt = $db->prepare("SELECT s.*, stud.name as student_name, stud.register_number, stud.email,
                             a.max_marks, a.title as assignment_title
                      FROM assignment_submissions s
                      JOIN students stud ON s.student_id = stud.id
                      JOIN assignments a ON s.assignment_id = a.id
                      WHERE s.assignment_id = ?
                      ORDER BY s.submitted_at DESC");
$stmt->execute([$assignmentId]);
$submissions = $stmt->fetchAll();

jsonResponse(true, 'Submissions retrieved.', $submissions);
