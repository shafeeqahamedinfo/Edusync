<?php
/**
 * API: Upcoming / Current Class Status
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();
$role = $user['role_name'];

try {
    if ($role === 'Faculty') {
        $facultyId = (int)($user['faculty_id'] ?? 0);
        $data = TimetableService::getUpcomingClasses('Faculty', $facultyId);
        jsonResponse(true, 'Upcoming classes for faculty.', $data);
    } elseif ($role === 'Student') {
        $studentId = (int)($user['student_id'] ?? 0);
        $data = TimetableService::getUpcomingClasses('Student', $studentId);
        jsonResponse(true, 'Upcoming classes for student.', $data);
    } else {
        // Admin: can query by faculty_id or section_id
        if (!empty($_GET['faculty_id'])) {
            $data = TimetableService::getUpcomingClasses('Faculty', (int)$_GET['faculty_id']);
        } else {
            $secId = (int)($_GET['section_id'] ?? 1);
            $db = getDBConnection();
            $sStmt = $db->prepare("SELECT id FROM students WHERE section_id = ? LIMIT 1");
            $sStmt->execute([$secId]);
            $dummyStudentId = (int)$sStmt->fetchColumn() ?: 1;
            $data = TimetableService::getUpcomingClasses('Student', $dummyStudentId);
        }
        jsonResponse(true, 'Upcoming classes.', $data);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
