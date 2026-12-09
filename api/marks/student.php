<?php
/**
 * API: Student Academic Performance & Marks Breakdown
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$studentId = 0;
if ($user['role_name'] === 'Student') {
    $studentId = (int)($user['student_id'] ?? 0);
} else {
    $studentId = (int)($_GET['student_id'] ?? 0);
}

if (!$studentId) {
    jsonResponse(false, 'Student ID required.', [], 400);
}

try {
    // 1. Fetch Subject Marks
    $stmt = $db->prepare("SELECT sub.id as subject_id, sub.subject_code, sub.subject_name, sub.credits,
                                 m.internal_test_1, m.internal_test_2, m.assignment_marks,
                                 m.attendance_marks, m.model_exam, m.other_marks, m.total_marks
                          FROM subjects sub
                          JOIN students stud ON stud.id = ?
                          LEFT JOIN internal_marks m ON sub.id = m.subject_id AND m.student_id = stud.id
                          WHERE sub.department_id = stud.department_id AND sub.semester_id = stud.semester_id
                          ORDER BY sub.subject_code ASC");
    $stmt->execute([$studentId]);
    $subjectMarks = $stmt->fetchAll();

    // Calculate Average Internal Marks %
    $totalPossibleInternal = 0;
    $totalScoredInternal = 0;
    foreach ($subjectMarks as $sm) {
        if ($sm['total_marks'] !== null) {
            $totalPossibleInternal += 100;
            $totalScoredInternal += (float)$sm['total_marks'];
        }
    }
    $internalPercentage = ($totalPossibleInternal > 0) ? round(($totalScoredInternal / $totalPossibleInternal) * 100, 1) : 0.0;

    // 2. Fetch Attendance %
    $attStmt = $db->prepare("SELECT COUNT(*) as total_classes,
                                    SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_classes
                             FROM attendance_sessions s
                             JOIN students stud ON stud.id = ?
                             LEFT JOIN attendance a ON s.id = a.session_id AND a.student_id = stud.id
                             WHERE s.section_id = stud.section_id AND s.status = 'closed'");
    $attStmt->execute([$studentId]);
    $attData = $attStmt->fetch();
    $totalClasses = (int)($attData['total_classes'] ?? 0);
    $presentClasses = (int)($attData['present_classes'] ?? 0);
    $attendancePercentage = ($totalClasses > 0) ? round(($presentClasses / $totalClasses) * 100, 1) : 100.0;

    // 3. Fetch Assignment Performance %
    $asgStmt = $db->prepare("SELECT COUNT(a.id) as total_assignments,
                                    AVG(CASE WHEN sub.marks_obtained IS NOT NULL THEN (sub.marks_obtained / a.max_marks)*100 ELSE NULL END) as avg_asg_pct
                             FROM assignments a
                             JOIN students stud ON stud.id = ?
                             LEFT JOIN assignment_submissions sub ON a.id = sub.assignment_id AND sub.student_id = stud.id
                             WHERE a.section_id = stud.section_id");
    $asgStmt->execute([$studentId]);
    $asgData = $asgStmt->fetch();
    $assignmentPercentage = round((float)($asgData['avg_asg_pct'] ?? 0), 1);
    if ($assignmentPercentage == 0 && empty($asgData['total_assignments'])) {
        $assignmentPercentage = 85.0; // Benchmark default if none submitted yet
    }

    // 4. Calculate Overall Performance
    // Weighted formula: Attendance (15%), Internals (55%), Assignments (30%)
    $overallPercentage = round(($attendancePercentage * 0.15) + ($internalPercentage * 0.55) + ($assignmentPercentage * 0.30), 1);

    // Classification
    $classification = 'Needs Improvement';
    if ($overallPercentage >= 85) {
        $classification = 'Excellent';
    } elseif ($overallPercentage >= 70) {
        $classification = 'Good';
    } elseif ($overallPercentage >= 50) {
        $classification = 'Average';
    }

    jsonResponse(true, 'Academic performance analytics', [
        'subject_marks'         => $subjectMarks,
        'attendance_percentage' => $attendancePercentage,
        'internal_percentage'   => $internalPercentage,
        'assignment_percentage' => $assignmentPercentage,
        'overall_percentage'    => $overallPercentage,
        'classification'        => $classification,
        'present_classes'       => $presentClasses,
        'total_classes'         => $totalClasses
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
