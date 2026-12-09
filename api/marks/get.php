<?php
/**
 * API: Get Internal Marks for Section/Subject
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$subjectId = (int)($_GET['subject_id'] ?? 0);
$sectionId = (int)($_GET['section_id'] ?? 0);

if (!$subjectId || !$sectionId) {
    jsonResponse(false, 'Subject ID and Section ID required.', [], 400);
}

try {
    $stmt = $db->prepare("SELECT s.id as student_id, s.name as student_name, s.register_number,
                                 m.internal_test_1, m.internal_test_2, m.assignment_marks,
                                 m.attendance_marks, m.model_exam, m.other_marks, m.total_marks
                          FROM students s
                          LEFT JOIN internal_marks m ON s.id = m.student_id AND m.subject_id = ?
                          WHERE s.section_id = ?
                          ORDER BY s.register_number ASC");
    $stmt->execute([$subjectId, $sectionId]);
    $records = $stmt->fetchAll();

    jsonResponse(true, 'Marks retrieved.', $records);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
