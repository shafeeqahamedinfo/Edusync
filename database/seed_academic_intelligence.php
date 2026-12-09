<?php
/**
 * EduSync 2.0 – Seed Script: Academic Intelligence Baseline Records
 * Adds comprehensive sample data to demonstrate all 5 Early Warning Rules,
 * Assignment evaluation progress, and Assessment summaries.
 */

require_once __DIR__ . '/../config/database.php';

try {
    $db = getDBConnection();
    echo "=== Seeding Academic Intelligence Baseline Data ===\n";

    // 1. Ensure subjects 2 and 4 have marks entries for rich analytics
    // Student 2 (Sophia): Has IT1=44, IT2=26 in Subject 2 (Data Structures) -> Declining marks drop of 18 marks!
    $stmt = $db->prepare("INSERT INTO internal_marks 
        (student_id, subject_id, internal_test_1, internal_test_2, assignment_marks, attendance_marks, model_exam, other_marks, total_marks, is_published, is_approved, entered_by, updated_at)
        VALUES (2, 2, 44.00, 26.00, 14.00, 7.50, 62.00, 3.50, 58.70, 1, 1, 2, NOW())
        ON DUPLICATE KEY UPDATE internal_test_1=VALUES(internal_test_1), internal_test_2=VALUES(internal_test_2), total_marks=VALUES(total_marks)");
    $stmt->execute();
    echo "   + Added/Updated declining marks record for Student 2 in Subject 2 (IT1: 44 -> IT2: 26)\n";

    // Student 3 (Liam): Has low test score in Subject 3 (Database Systems) -> IT1=18/50 (36%), Model=42 -> Low Assessment Marks!
    $stmt = $db->prepare("INSERT INTO internal_marks 
        (student_id, subject_id, internal_test_1, internal_test_2, assignment_marks, attendance_marks, model_exam, other_marks, total_marks, is_published, is_approved, entered_by, updated_at)
        VALUES (3, 3, 18.00, 22.00, 12.00, 7.00, 42.00, 2.00, 44.70, 1, 1, 1, NOW())
        ON DUPLICATE KEY UPDATE internal_test_1=VALUES(internal_test_1), internal_test_2=VALUES(internal_test_2), total_marks=VALUES(total_marks)");
    $stmt->execute();
    echo "   + Added/Updated low assessment marks record for Student 3 in Subject 3 (IT1: 18, Total: 44.7)\n";

    // Student 1 (Alex): High achiever marks in Subject 2
    $stmt = $db->prepare("INSERT INTO internal_marks 
        (student_id, subject_id, internal_test_1, internal_test_2, assignment_marks, attendance_marks, model_exam, other_marks, total_marks, is_published, is_approved, entered_by, updated_at)
        VALUES (1, 2, 48.00, 49.00, 20.00, 10.00, 92.00, 5.00, 93.45, 1, 1, 2, NOW())
        ON DUPLICATE KEY UPDATE total_marks=VALUES(total_marks)");
    $stmt->execute();

    // 2. Add an un-graded submission for Assignment 2 by Student 1 to showcase "Pending Evaluation"
    $chkSub = $db->query("SELECT id FROM assignment_submissions WHERE assignment_id = 2 AND student_id = 1")->fetch();
    if (!$chkSub) {
        $stmt = $db->prepare("INSERT INTO assignment_submissions 
            (assignment_id, student_id, submission_text, file_path, submitted_at, marks_obtained, feedback, graded_at, graded_by)
            VALUES (2, 1, 'Implemented B-Tree and composite hash indexes with EXPLAIN benchmark report.', '', NOW(), NULL, NULL, NULL, NULL)");
        $stmt->execute();
        echo "   + Added pending evaluation submission for Assignment 2\n";
    }

    // 3. Ensure repeated absences for Student 2 in Subject 1
    // Let's check recent attendance records for student 2 in subject 1
    $absCount = $db->query("SELECT COUNT(*) FROM attendance WHERE student_id = 2 AND subject_id = 1 AND (attendance_status = 'Absent' OR status = 'Absent')")->fetchColumn();
    if ($absCount < 2) {
        // Add 2 consecutive absent sessions for Student 2
        $sess = $db->query("SELECT id, session_date, section_id FROM attendance_sessions WHERE subject_id = 1 AND status IN ('closed','completed') ORDER BY id DESC LIMIT 2")->fetchAll();
        foreach ($sess as $s) {
            $db->prepare("INSERT INTO attendance 
                (attendance_session_id, session_id, student_id, subject_id, faculty_id, section_id, attendance_method, attendance_date, date, attendance_status, status, validation_status, marked_at)
                VALUES (?, ?, 2, 1, 1, ?, 'PIN', ?, ?, 'Absent', 'Absent', 'verified', NOW())
                ON DUPLICATE KEY UPDATE attendance_status = 'Absent', status = 'Absent'")
                ->execute([$s['id'], $s['id'], $s['section_id'], $s['session_date'], $s['session_date']]);
        }
        echo "   + Configured repeated absence records for Student 2\n";
    }

    echo "=== Baseline Seeding Completed Successfully! ===\n";

} catch (Exception $e) {
    echo "Seed Error: " . $e->getMessage() . "\n";
    exit(1);
}
