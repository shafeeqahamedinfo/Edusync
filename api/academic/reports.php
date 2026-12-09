<?php
/**
 * EduSync 2.0 API: Academic Reports Provider
 * Handles 7 report types with strict Role-Based Access Control:
 * 1. individual_student
 * 2. subject_class
 * 3. dept_semester
 * 4. attendance_shortage
 * 5. assignment_completion
 * 6. assessment_results
 * 7. followup_required
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AcademicIntelligenceService.php';

$user = requireAuth();
$reportType = $_GET['type'] ?? 'subject_class';

try {
    $filters = [
        'student_id'    => $_GET['student_id'] ?? null,
        'department_id' => $_GET['department_id'] ?? null,
        'class_id'      => $_GET['class_id'] ?? null,
        'section_id'    => $_GET['section_id'] ?? null,
        'subject_id'    => $_GET['subject_id'] ?? null,
        'faculty_id'    => $_GET['faculty_id'] ?? null,
        'status'        => $_GET['status'] ?? null,
        'severity'      => $_GET['severity'] ?? null,
        'format'        => $_GET['format'] ?? 'view'
    ];

    $report = AcademicIntelligenceService::getAcademicReports($reportType, $filters, $user);
    jsonResponse(true, "Academic Report: {$reportType}", $report);

} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
