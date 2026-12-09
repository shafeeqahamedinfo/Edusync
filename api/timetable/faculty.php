<?php
/**
 * API: Faculty/Staff Timetable (Assigned Teaching Periods Only)
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!$facultyId) {
    jsonResponse(false, 'No active faculty profile found for this account.', [], 404);
}

try {
    $db = getDBConnection();

    $filters = [
        'faculty_id'  => $facultyId,
        'day_of_week' => $_GET['day'] ?? null
    ];

    $entries = TimetableService::listEntries($filters);
    $upcoming = TimetableService::getUpcomingClasses('Faculty', $facultyId, 6);
    $weeklyGrid = TimetableService::getWeeklyGrid(['faculty_id' => $facultyId]);

    // Active attendance or presentation sessions
    $attStmt = $db->prepare("SELECT * FROM attendance_sessions WHERE faculty_id = ? AND status = 'active' ORDER BY started_at DESC LIMIT 1");
    $attStmt->execute([$facultyId]);
    $activeAttendance = $attStmt->fetch();

    $presStmt = $db->prepare("SELECT * FROM presentation_sessions WHERE faculty_id = ? AND status IN ('active', 'paused') ORDER BY started_at DESC LIMIT 1");
    $presStmt->execute([$facultyId]);
    $activePresentation = $presStmt->fetch();

    jsonResponse(true, 'Staff teaching periods retrieved.', [
        'faculty' => [
            'id'              => $facultyId,
            'name'            => $user['profile']['name'] ?? '',
            'employee_id'     => $user['profile']['employee_id'] ?? '',
            'designation'     => $user['profile']['designation'] ?? '',
            'department_name' => $user['profile']['department_name'] ?? ''
        ],
        'total_periods'       => count($entries),
        'entries'             => $entries,
        'weekly_grid'         => $weeklyGrid,
        'upcoming'            => $upcoming,
        'active_attendance'   => $activeAttendance ?: null,
        'active_presentation' => $activePresentation ?: null
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
