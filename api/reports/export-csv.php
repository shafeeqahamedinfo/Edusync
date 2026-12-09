<?php
/**
 * API: Export Reports as CSV (Admin & Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireAnyRole(['Admin', 'Faculty']);
$db = getDBConnection();

$type      = $_GET['type'] ?? 'attendance';
$subjectId = (int)($_GET['subject_id'] ?? 0);
$sectionId = (int)($_GET['section_id'] ?? 0);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=edusync_' . $type . '_report_' . date('Ymd_His') . '.csv');

$output = fopen('php://output', 'w');

if ($type === 'attendance') {
    $method = trim($_GET['attendance_method'] ?? '');
    $date   = trim($_GET['date'] ?? '');
    $status = trim($_GET['status'] ?? '');

    fputcsv($output, ['Attendance ID', 'Session Code', 'Student Name', 'Register Number', 'Subject', 'Section', 'Classroom', 'Attendance Method', 'QR Verified', 'PIN Verified', 'Geo Verified', 'Distance from Classroom (m)', 'Allowed Radius (m)', 'GPS Accuracy (m)', 'Attendance Status', 'Marked Date', 'Marked Time']);

    $query = "SELECT a.id, s.session_code, stud.name as student_name, stud.register_number,
                     sub.subject_name, sec.name as section_name, 
                     COALESCE(c.classroom_name, c.room_number) as classroom_name,
                     COALESCE(a.attendance_method, s.attendance_method, 'QR') as attendance_method,
                     COALESCE(a.qr_verified, 'N/A') as qr_verified,
                     COALESCE(a.pin_verified, 'N/A') as pin_verified,
                     COALESCE(a.geo_verified, 'YES') as geo_verified,
                     COALESCE(a.distance_from_classroom, a.calculated_distance, a.distance_meters, 0) as distance_meters,
                     COALESCE(a.allowed_radius, 50) as allowed_radius,
                     COALESCE(a.gps_accuracy, 8.00) as gps_accuracy,
                     COALESCE(a.attendance_status, a.status, 'Present') as status,
                     COALESCE(a.date, a.attendance_date, DATE(a.marked_at)) as marked_date,
                     COALESCE(a.time, a.attendance_time, TIME(a.marked_at)) as marked_time
              FROM attendance a
              JOIN attendance_sessions s ON a.session_id = s.id
              JOIN students stud ON a.student_id = stud.id
              JOIN subjects sub ON a.subject_id = sub.id
              JOIN sections sec ON a.section_id = sec.id
              JOIN classrooms c ON s.classroom_id = c.id
              WHERE 1=1";
    $params = [];
    if ($subjectId) {
        $query .= " AND a.subject_id = ?";
        $params[] = $subjectId;
    }
    if ($sectionId) {
        $query .= " AND a.section_id = ?";
        $params[] = $sectionId;
    }
    if (!empty($method)) {
        $query .= " AND a.attendance_method = ?";
        $params[] = $method;
    }
    if (!empty($date)) {
        $query .= " AND (a.date = ? OR a.attendance_date = ? OR DATE(a.marked_at) = ?)";
        $params[] = $date;
        $params[] = $date;
        $params[] = $date;
    }
    if (!empty($status)) {
        $query .= " AND (a.attendance_status = ? OR a.status = ?)";
        $params[] = $status;
        $params[] = $status;
    }
    $query .= " ORDER BY a.marked_at DESC";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        fputcsv($output, $row);
    }
} elseif ($type === 'marks') {
    fputcsv($output, ['Register Number', 'Student Name', 'Subject Code', 'Subject Name', 'Internal Test 1', 'Internal Test 2', 'Assignment', 'Attendance', 'Model Exam', 'Other', 'Total Marks']);

    $query = "SELECT stud.register_number, stud.name as student_name, sub.subject_code, sub.subject_name,
                     m.internal_test_1, m.internal_test_2, m.assignment_marks, m.attendance_marks, m.model_exam, m.other_marks, m.total_marks
              FROM internal_marks m
              JOIN students stud ON m.student_id = stud.id
              JOIN subjects sub ON m.subject_id = sub.id
              WHERE 1=1";
    $params = [];
    if ($subjectId) {
        $query .= " AND m.subject_id = ?";
        $params[] = $subjectId;
    }
    $query .= " ORDER BY stud.register_number ASC";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        fputcsv($output, $row);
    }
}

fclose($output);
exit;
