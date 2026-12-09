<?php
/**
 * API: Render Institutional Timetable Matrix
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/TimetableService.php';
require_once __DIR__ . '/../../includes/institutional_timetable.php';

$user = requireAuth();
$db = getDBConnection();

$sectionId = isset($_GET['section_id']) ? (int)$_GET['section_id'] : 0;
$facultyId = isset($_GET['faculty_id']) ? (int)$_GET['faculty_id'] : 0;
$mode      = $_GET['mode'] ?? 'dynamic';

// Role-based security check: Students can ONLY view their own assigned section
if ($user['role_name'] === 'Student') {
    $sectionId = (int)($user['profile']['section_id'] ?? 1);
    $facultyId = 0;
}

if ($mode === 'official') {
    $html = renderInstitutionalTimetable([
        'mode'        => 'official',
        'class_name'  => 'B.E(CSE)',
        'semester'    => 'VII',
        'batch'       => 'B Batch',
        'date_range'  => '[From 22.07.2026 to Semester End]',
        'hall'        => 'Hall -',
        'place'       => 'Annamalainagar',
        'date'        => '21.07.2026',
        'head_title'  => 'Head',
        'department'  => 'Dept. of Computer Science & Engineering'
    ], true);

    jsonResponse(true, 'Archival matrix sheet rendered.', ['html' => $html]);
    exit;
}

if ($facultyId > 0) {
    // Render Faculty Personal Teaching Timetable
    $facStmt = $db->prepare("SELECT f.*, d.name as dept_name FROM faculty f JOIN departments d ON f.department_id = d.id WHERE f.id = ?");
    $facStmt->execute([$facultyId]);
    $faculty = $facStmt->fetch();
    $facultyName = $faculty['name'] ?? 'Faculty Member';
    $deptName = $faculty['dept_name'] ?? 'Dept. of Computer Science & Engineering';

    $stmt = $db->prepare("SELECT t.*, sub.subject_name, sub.subject_code, sec.name as section_name, c.room_number 
                          FROM timetables t
                          JOIN subjects sub ON t.subject_id = sub.id
                          JOIN sections sec ON t.section_id = sec.id
                          JOIN classrooms c ON t.classroom_id = c.id
                          WHERE t.faculty_id = ? AND t.status != 'cancelled'
                          ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time ASC");
    $stmt->execute([$facultyId]);
    $entries = $stmt->fetchAll();

    $html = renderInstitutionalTimetable([
        'mode'            => 'dynamic',
        'dynamic_entries' => $entries,
        'is_faculty_view' => true,
        'class_name'      => htmlspecialchars($facultyName),
        'semester'        => 'Faculty Timetable',
        'batch'           => htmlspecialchars($faculty['designation'] ?? 'Professor'),
        'date_range'      => '[Academic Year 2026-2027]',
        'hall'            => 'Academic Block',
        'place'           => 'Main Campus',
        'date'            => date('d.m.Y'),
        'head_title'      => 'Head of Department',
        'department'      => htmlspecialchars($deptName)
    ], true);

    jsonResponse(true, 'Faculty matrix sheet rendered.', ['html' => $html, 'title' => $facultyName]);
    exit;
}

// Section Timetable
if ($sectionId <= 0) {
    $sectionId = 1;
}

$secStmt = $db->prepare("SELECT s.*, d.name as dept_name, ay.year_name, sem.semester_name 
                         FROM sections s
                         JOIN departments d ON s.department_id = d.id
                         JOIN academic_years ay ON s.academic_year_id = ay.id
                         JOIN semesters sem ON s.semester_id = sem.id
                         WHERE s.id = ?");
$secStmt->execute([$sectionId]);
$sec = $secStmt->fetch();

$secName = $sec['name'] ?? ('Section ' . $sectionId);
$deptName = $sec['dept_name'] ?? 'Dept. of Computer Science & Engineering';
$yearName = $sec['year_name'] ?? '2026-2027';

$stmt = $db->prepare("SELECT t.*, sub.subject_name, sub.subject_code, fac.name as faculty_name, c.room_number 
                      FROM timetables t
                      JOIN subjects sub ON t.subject_id = sub.id
                      JOIN faculty fac ON t.faculty_id = fac.id
                      JOIN classrooms c ON t.classroom_id = c.id
                      WHERE t.section_id = ? AND t.status != 'cancelled'
                      ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time ASC");
$stmt->execute([$sectionId]);
$entries = $stmt->fetchAll();

$html = renderInstitutionalTimetable([
    'mode'            => 'dynamic',
    'dynamic_entries' => $entries,
    'class_name'      => 'B.E(CSE)',
    'semester'        => 'VII',
    'batch'           => htmlspecialchars($secName),
    'date_range'      => '[Academic Year ' . htmlspecialchars($yearName) . ']',
    'hall'            => 'Academic Block',
    'place'           => 'Main Campus',
    'date'            => date('d.m.Y'),
    'head_title'      => 'Head of Department',
    'department'      => htmlspecialchars($deptName)
], true);

jsonResponse(true, 'Section matrix sheet rendered.', ['html' => $html, 'section_name' => $secName]);
