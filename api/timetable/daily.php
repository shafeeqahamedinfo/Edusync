<?php
/**
 * API: Daily Timetable View
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireAuth();

$day = trim($_GET['day'] ?? date('l'));
$validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
if (!in_array($day, $validDays)) {
    $day = 'Monday';
}

$filters = [
    'day_of_week'   => $day,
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
    $entries = TimetableService::listEntries($filters);
    jsonResponse(true, "Daily timetable for {$day} retrieved.", [
        'day'     => $day,
        'count'   => count($entries),
        'entries' => $entries
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
