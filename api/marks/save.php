<?php
/**
 * API: Save/Update Internal Marks (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$studentId   = (int)($input['student_id'] ?? 0);
$subjectId   = (int)($input['subject_id'] ?? 0);
$it1         = (float)($input['internal_test_1'] ?? 0);
$it2         = (float)($input['internal_test_2'] ?? 0);
$assignment  = (float)($input['assignment_marks'] ?? 0);
$attendance  = (float)($input['attendance_marks'] ?? 0);
$modelExam   = (float)($input['model_exam'] ?? 0);
$other       = (float)($input['other_marks'] ?? 0);

if (!$studentId || !$subjectId) {
    jsonResponse(false, 'Student ID and Subject ID are required.', [], 400);
}

// Auto-calculate scaled total: (IT1*0.25 + IT2*0.25) + Assignment + Attendance + (Model*0.35) + Other (out of 100)
// Or standard summation:
$total = round(($it1 * 0.25) + ($it2 * 0.25) + $assignment + $attendance + ($modelExam * 0.35) + $other, 2);

try {
    $db = getDBConnection();
    $stmt = $db->prepare("INSERT INTO internal_marks 
        (student_id, subject_id, internal_test_1, internal_test_2, assignment_marks, attendance_marks, model_exam, other_marks, total_marks, entered_by, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE 
            internal_test_1 = VALUES(internal_test_1),
            internal_test_2 = VALUES(internal_test_2),
            assignment_marks = VALUES(assignment_marks),
            attendance_marks = VALUES(attendance_marks),
            model_exam = VALUES(model_exam),
            other_marks = VALUES(other_marks),
            total_marks = VALUES(total_marks),
            entered_by = VALUES(entered_by),
            updated_at = NOW()");
    $stmt->execute([$studentId, $subjectId, $it1, $it2, $assignment, $attendance, $modelExam, $other, $total, $facultyId]);

    // Notify student
    $sStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
    $sStmt->execute([$studentId]);
    $userId = $sStmt->fetchColumn();
    if ($userId) {
        NotificationService::send((int)$userId, 'Internal Marks Updated', 'Your internal assessment marks for subject have been updated.', 'exams', 'high', '/edu/student/marks.php');
    }

    logAudit($user['id'], 'SAVE_INTERNAL_MARKS', 'internal_marks', $studentId, "Updated marks for student #$studentId, subject #$subjectId. Total: $total");

    jsonResponse(true, 'Internal marks saved successfully.', [
        'total_marks' => $total
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
