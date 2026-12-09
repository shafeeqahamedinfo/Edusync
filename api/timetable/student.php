<?php
/**
 * API: Student Timetable Data (Strictly Own Class & Section Only)
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/TimetableService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);
$studentProfile = $user['profile'] ?? [];
$sectionId = (int)($studentProfile['section_id'] ?? 0);
$departmentId = (int)($studentProfile['department_id'] ?? 0);
$semesterId = (int)($studentProfile['semester_id'] ?? 0);
$academicYearId = (int)($studentProfile['academic_year_id'] ?? 0);

if (!$sectionId) {
    jsonResponse(false, 'No active section enrollment found for this student.', [], 404);
}

try {
    $db = getDBConnection();

    // Fetch recent timetable notifications for this student
    $notifStmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND type = 'timetable' ORDER BY created_at DESC LIMIT 5");
    $notifStmt->execute([(int)$user['id']]);
    $recentNotifications = $notifStmt->fetchAll();

    // Check if the timetable for this section is published
    $pubStmt = $db->prepare("SELECT COALESCE(MIN(is_published), 1) FROM timetables WHERE section_id = ? AND status != 'cancelled'");
    $pubStmt->execute([$sectionId]);
    $pubVal = $pubStmt->fetchColumn();
    $isPublished = ($pubVal !== false && $pubVal !== null) ? (int)$pubVal : 1;

    $studentMeta = [
        'name'            => $studentProfile['name'] ?? '',
        'register_number' => $studentProfile['register_number'] ?? '',
        'department_name' => $studentProfile['department_name'] ?? '',
        'section_name'    => $studentProfile['section_name'] ?? '',
        'semester'        => $studentProfile['semester_name'] ?? ('Semester ' . $semesterId),
        'academic_year'   => $studentProfile['academic_year_name'] ?? '2026-2027'
    ];

    if ($isPublished === 0) {
        jsonResponse(true, 'Timetable has not been published yet.', [
            'is_published'  => false,
            'message'       => 'Your class timetable has not been published yet. Please check back later or contact your department administrator.',
            'student'       => $studentMeta,
            'entries'       => [],
            'weekly_grid'   => ['days' => ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'], 'periods' => [], 'grid' => []],
            'upcoming'      => ['current_class' => null, 'next_class' => null, 'today_classes' => []],
            'notifications' => $recentNotifications
        ]);
        exit;
    }

    $filters = [
        'section_id'       => $sectionId,
        'department_id'    => $departmentId,
        'semester_id'      => $semesterId,
        'academic_year_id' => $academicYearId,
        'day_of_week'      => $_GET['day'] ?? null
    ];

    $entries = TimetableService::listEntries($filters);
    $upcoming = TimetableService::getUpcomingClasses('Student', $studentId, 6);
    $weeklyGrid = TimetableService::getWeeklyGrid(['section_id' => $sectionId]);

    jsonResponse(true, 'Student timetable retrieved.', [
        'is_published'  => true,
        'student'       => $studentMeta,
        'entries'       => $entries,
        'weekly_grid'   => $weeklyGrid,
        'upcoming'      => $upcoming,
        'notifications' => $recentNotifications
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
