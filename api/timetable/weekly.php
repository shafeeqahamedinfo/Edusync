<?php
/**
 * API: Weekly Timetable Grid View
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();

$filters = [
    'department_id' => $_GET['department_id'] ?? null,
    'semester_id'   => $_GET['semester_id'] ?? null,
    'section_id'    => $_GET['section_id'] ?? null,
    'faculty_id'    => $_GET['faculty_id'] ?? null,
    'classroom_id'  => $_GET['classroom_id'] ?? null
];

if ($user['role_name'] === 'Student') {
    $filters['section_id'] = (int)($user['profile']['section_id'] ?? 0);
} elseif ($user['role_name'] === 'Faculty' && empty($filters['section_id']) && !isset($_GET['all_faculty'])) {
    $filters['faculty_id'] = (int)($user['faculty_id'] ?? 0);
}

try {
    $gridData = TimetableService::getWeeklyGrid($filters);
    jsonResponse(true, 'Weekly timetable grid retrieved.', $gridData);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
