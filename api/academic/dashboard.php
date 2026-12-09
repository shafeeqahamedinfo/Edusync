<?php
/**
 * EduSync 2.0 API: Unified Academic Intelligence Dashboard
 * Serves role-tailored real database analytics:
 * - Admin: Institution-wide academic telemetry, comparisons & at-risk monitoring
 * - Faculty: Authorized subjects, classes, shortages, declining marks & grading progress
 * - Student: Personal academic center, attendance history, CIE marks, study suggestions
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AcademicIntelligenceService.php';

$user = requireAuth();
$role = $user['role_name'] ?? '';

try {
    if ($role === 'Admin') {
        $filters = [
            'department_id' => $_GET['department_id'] ?? null,
            'class_id'      => $_GET['class_id'] ?? null,
            'section_id'    => $_GET['section_id'] ?? null,
            'subject_id'    => $_GET['subject_id'] ?? null,
            'date_from'     => $_GET['date_from'] ?? null,
            'date_to'       => $_GET['date_to'] ?? null
        ];
        $data = AcademicIntelligenceService::getInstitutionAnalytics($filters);
        jsonResponse(true, 'Institution Academic Intelligence Analytics', $data);

    } elseif ($role === 'Faculty') {
        $facultyId = (int)($user['faculty_id'] ?? 0);
        if (!$facultyId) {
            jsonResponse(false, 'Faculty record not found for logged-in user.', [], 400);
        }
        $filters = [
            'subject_id' => $_GET['subject_id'] ?? null,
            'section_id' => $_GET['section_id'] ?? null
        ];
        $data = AcademicIntelligenceService::getStaffAnalytics($facultyId, $filters);
        jsonResponse(true, 'Faculty Academic Intelligence Analytics', $data);

    } elseif ($role === 'Student') {
        $studentId = (int)($user['student_id'] ?? 0);
        if (!$studentId) {
            jsonResponse(false, 'Student record not found for logged-in user.', [], 400);
        }
        $data = AcademicIntelligenceService::getStudentAcademicIntelligence($studentId);
        jsonResponse(true, 'Student Personal Academic Intelligence', $data);

    } else {
        jsonResponse(false, 'Forbidden. Unknown role.', [], 403);
    }

} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
