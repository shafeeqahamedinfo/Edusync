<?php
/**
 * API: List Assignments (Role-Specific)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$role = $user['role_name'];

try {
    if ($role === 'Student') {
        $studentId = (int)($user['student_id'] ?? 0);
        $sectionId = (int)($user['profile']['section_id'] ?? 0);

        $stmt = $db->prepare("SELECT a.*, sub.subject_name, sub.subject_code, fac.name as faculty_name,
                                     subm.id as submission_id, subm.submitted_at, subm.marks_obtained, 
                                     subm.feedback as submission_feedback, subm.file_path as submission_file
                              FROM assignments a
                              JOIN subjects sub ON a.subject_id = sub.id
                              JOIN faculty fac ON a.faculty_id = fac.id
                              LEFT JOIN assignment_submissions subm ON a.id = subm.assignment_id AND subm.student_id = ?
                              WHERE a.section_id = ?
                              ORDER BY a.deadline ASC");
        $stmt->execute([$studentId, $sectionId]);
        $assignments = $stmt->fetchAll();

        foreach ($assignments as &$asg) {
            $asg['is_submitted'] = !empty($asg['submission_id']);
            $asg['is_graded']    = $asg['marks_obtained'] !== null;
            $asg['is_overdue']   = strtotime($asg['deadline']) < time() && !$asg['is_submitted'];
        }

        jsonResponse(true, 'Student assignments', $assignments);
    } elseif ($role === 'Faculty') {
        $facultyId = (int)($user['faculty_id'] ?? 0);

        $stmt = $db->prepare("SELECT a.*, sub.subject_name, sub.subject_code, sec.name as section_name,
                                     (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) as total_submissions,
                                     (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id AND s.marks_obtained IS NOT NULL) as graded_count
                              FROM assignments a
                              JOIN subjects sub ON a.subject_id = sub.id
                              JOIN sections sec ON a.section_id = sec.id
                              WHERE a.faculty_id = ?
                              ORDER BY a.created_at DESC");
        $stmt->execute([$facultyId]);
        $assignments = $stmt->fetchAll();

        jsonResponse(true, 'Faculty assignments', $assignments);
    } else {
        // Admin
        $stmt = $db->query("SELECT a.*, sub.subject_name, sec.name as section_name, fac.name as faculty_name,
                                  (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) as total_submissions
                           FROM assignments a
                           JOIN subjects sub ON a.subject_id = sub.id
                           JOIN sections sec ON a.section_id = sec.id
                           JOIN faculty fac ON a.faculty_id = fac.id
                           ORDER BY a.created_at DESC");
        $assignments = $stmt->fetchAll();

        jsonResponse(true, 'All assignments', $assignments);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
