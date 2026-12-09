<?php
/**
 * API: List Timetable Entries with Filters
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();

$filters = [
    'department_id'    => !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null,
    'semester_id'      => !empty($_GET['semester_id']) ? (int)$_GET['semester_id'] : null,
    'academic_year_id' => !empty($_GET['academic_year_id']) ? (int)$_GET['academic_year_id'] : null,
    'class_id'         => !empty($_GET['class_id']) ? (int)$_GET['class_id'] : null,
    'section_id'       => !empty($_GET['section_id']) ? (int)$_GET['section_id'] : null,
    'faculty_id'       => (!empty($_GET['faculty_id']) && $_GET['faculty_id'] !== 'all') ? (int)$_GET['faculty_id'] : null,
    'subject_id'       => !empty($_GET['subject_id']) ? (int)$_GET['subject_id'] : null,
    'classroom_id'     => !empty($_GET['classroom_id']) ? (int)$_GET['classroom_id'] : null,
    'day_of_week'      => !empty($_GET['day_of_week']) ? trim($_GET['day_of_week']) : (!empty($_GET['day']) ? trim($_GET['day']) : null),
    'status'           => !empty($_GET['status']) ? trim($_GET['status']) : null,
    'is_published'     => isset($_GET['is_published']) ? (int)$_GET['is_published'] : null
];

// Role-based security restrictions
if ($user['role_name'] === 'Student') {
    // Students can ONLY view their own class/section timetable
    $filters['section_id'] = (int)($user['profile']['section_id'] ?? 0);
    $filters['department_id'] = (int)($user['profile']['department_id'] ?? 0);
    $filters['semester_id'] = (int)($user['profile']['semester_id'] ?? 0);
    $filters['classroom_id'] = null;
    $filters['faculty_id'] = null;
    $filters['is_published'] = 1;
} elseif ($user['role_name'] === 'Faculty') {
    if (isset($_GET['my_schedule']) && $_GET['my_schedule'] == '1') {
        $filters['faculty_id'] = (int)($user['faculty_id'] ?? 0);
    }
}

try {
    $entries = TimetableService::listEntries($filters);
    jsonResponse(true, 'Timetable entries retrieved.', $entries);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
