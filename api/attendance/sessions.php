<?php
/**
 * API: Attendance Sessions & Filtered Attendance Records Query
 * Complies with Section 19: Attendance History & Filtering
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$action = $_GET['action'] ?? 'list';
$db = getDBConnection();

if ($action === 'roster' || $action === 'get_attendees') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    if (!$sessionId) {
        jsonResponse(false, 'Session ID required.', [], 400);
    }
    require_once __DIR__ . '/../../services/AttendanceService.php';
    $session = AttendanceService::findSession($sessionId);
    if (!$session) {
        jsonResponse(false, 'Session not found.', [], 404);
    }

    $stmt = $db->prepare("SELECT s.id as student_id, s.name as student_name, s.register_number, s.email,
                                 a.id as attendance_id,
                                 COALESCE(a.attendance_status, a.status, CASE WHEN sess.status IN ('closed', 'completed') THEN 'Absent' ELSE 'Pending' END) as attendance_status,
                                 a.marked_at, a.remarks, a.verification_method,
                                 COALESCE(a.attendance_method, sess.attendance_method, 'QR') as attendance_method,
                                 COALESCE(a.calculated_distance, a.distance_meters, 0) as distance_meters,
                                 COALESCE(a.gps_accuracy, 8.00) as gps_accuracy,
                                 COALESCE(a.validation_status, 'verified') as validation_status,
                                 DATE_FORMAT(a.marked_at, '%h:%i %p') as time_formatted,
                                 DATE_FORMAT(a.marked_at, '%h:%i:%s %p') as marked_at_formatted
                          FROM students s
                          JOIN attendance_sessions sess ON sess.id = ?
                          LEFT JOIN attendance a ON (a.session_id = sess.id OR a.attendance_session_id = sess.id) AND a.student_id = s.id
                          WHERE s.section_id = sess.section_id AND s.status = 'active'
                          ORDER BY s.register_number ASC, s.name ASC");
    $stmt->execute([$sessionId]);
    $roster = $stmt->fetchAll();

    jsonResponse(true, 'Roster and attendees retrieved.', [
        'session' => $session,
        'roster'  => $roster
    ]);
} elseif ($action === 'records') {
    // Individual Attendance Records with Section 19 filters:
    $date        = trim($_GET['date'] ?? '');
    $subjectId   = (int)($_GET['subject_id'] ?? 0);
    $sectionId   = (int)($_GET['section_id'] ?? 0);
    $classroomId = (int)($_GET['classroom_id'] ?? 0);
    $method      = trim($_GET['attendance_method'] ?? '');
    $studentQ    = trim($_GET['student'] ?? '');
    $status      = trim($_GET['status'] ?? '');

    $query = "SELECT a.*, 
                     s.name as student_name, s.register_number,
                     sub.subject_name, sub.subject_code,
                     sec.name as section_name,
                     COALESCE(c.classroom_name, c.room_number) as classroom_name,
                     c.room_number,
                     COALESCE(a.attendance_method, sess.attendance_method, 'QR') as attendance_method,
                     COALESCE(a.qr_verified, 'N/A') as qr_verified,
                     COALESCE(a.pin_verified, 'N/A') as pin_verified,
                     COALESCE(a.geo_verified, 'YES') as geo_verified,
                     COALESCE(a.distance_from_classroom, a.calculated_distance, a.distance_meters, 0) as distance_meters,
                     COALESCE(a.gps_accuracy, 8.00) as gps_accuracy,
                     COALESCE(a.validation_status, 'verified') as validation_status,
                     COALESCE(a.attendance_status, a.status, 'Present') as attendance_status,
                     DATE_FORMAT(a.marked_at, '%h:%i %p') as time_formatted,
                     DATE_FORMAT(a.marked_at, '%h:%i:%s %p') as marked_at_formatted,
                     DATE_FORMAT(a.marked_at, '%Y-%m-%d') as date_formatted
              FROM attendance a
              JOIN students s ON a.student_id = s.id
              LEFT JOIN attendance_sessions sess ON COALESCE(a.attendance_session_id, a.session_id) = sess.id
              JOIN subjects sub ON a.subject_id = sub.id
              JOIN sections sec ON a.section_id = sec.id
              LEFT JOIN classrooms c ON COALESCE(a.classroom_id, sess.classroom_id) = c.id
              WHERE 1=1";

    $params = [];

    if ($user['role_name'] === 'Faculty') {
        $query .= " AND COALESCE(a.faculty_id, sess.faculty_id) = ?";
        $params[] = (int)($user['faculty_id'] ?? 0);
    }

    if (!empty($date)) {
        $query .= " AND (a.attendance_date = ? OR a.date = ? OR DATE(a.marked_at) = ?)";
        $params[] = $date;
        $params[] = $date;
        $params[] = $date;
    }

    if ($subjectId > 0) {
        $query .= " AND a.subject_id = ?";
        $params[] = $subjectId;
    }

    if ($sectionId > 0) {
        $query .= " AND a.section_id = ?";
        $params[] = $sectionId;
    }

    if ($classroomId > 0) {
        $query .= " AND sess.classroom_id = ?";
        $params[] = $classroomId;
    }

    if (!empty($method)) {
        $query .= " AND a.attendance_method = ?";
        $params[] = $method;
    }

    if (!empty($studentQ)) {
        $query .= " AND (s.name LIKE ? OR s.register_number LIKE ?)";
        $params[] = "%$studentQ%";
        $params[] = "%$studentQ%";
    }

    if (!empty($status)) {
        $query .= " AND (a.attendance_status = ? OR a.status = ?)";
        $params[] = $status;
        $params[] = $status;
    }

    $query .= " ORDER BY a.marked_at DESC LIMIT 200";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    // Summary calculation for Section 19
    $qrCount = 0;
    $pinCount = 0;
    $qrPinCount = 0;
    $presentCount = 0;
    $absentCount = 0;

    foreach ($records as $r) {
        $m = $r['attendance_method'];
        if ($m === 'QR') $qrCount++;
        elseif ($m === 'PIN') $pinCount++;
        elseif ($m === 'QR_PIN') $qrPinCount++;

        if (strtolower($r['attendance_status']) === 'present' || strtolower($r['status']) === 'present') {
            $presentCount++;
        } else {
            $absentCount++;
        }
    }

    $totalStudents = count($records);
    $pct = $totalStudents > 0 ? round(($presentCount / $totalStudents) * 100, 1) : 100.0;

    jsonResponse(true, 'Attendance records retrieved.', [
        'records'       => $records,
        'summary'       => [
            'total_records' => $totalStudents,
            'present'       => $presentCount,
            'absent'        => $absentCount,
            'percentage'    => $pct,
            'qr_count'      => $qrCount,
            'pin_count'     => $pinCount,
            'qr_pin_count'  => $qrPinCount
        ]
    ]);
} elseif ($action === 'active_session') {
    // Check if faculty currently has an active QR session
    $facultyId = $user['faculty_id'] ?? 0;
    if (!$facultyId) {
        jsonResponse(false, 'Not a faculty account.', [], 403);
    }

    $stmt = $db->prepare("SELECT s.*, sub.subject_name, sec.name as section_name, 
                                 COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                 c.room_number 
                          FROM attendance_sessions s
                          JOIN subjects sub ON s.subject_id = sub.id
                          JOIN sections sec ON s.section_id = sec.id
                          JOIN classrooms c ON s.classroom_id = c.id
                          WHERE s.faculty_id = ? AND s.status = 'active'
                          ORDER BY s.started_at DESC LIMIT 1");
    $stmt->execute([$facultyId]);
    $session = $stmt->fetch();

    jsonResponse(true, 'Active session check', $session ?: null);
} elseif ($action === 'audit_logs') {
    $limit = (int)($_GET['limit'] ?? 100);
    $stmt = $db->prepare("SELECT att.*, 
                                 s.name as student_name, s.register_number,
                                 sess.session_code,
                                 COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                 DATE_FORMAT(att.attempted_at, '%b %d, %h:%i %p') as attempted_at_formatted
                          FROM attendance_attempts att
                          JOIN students s ON att.student_id = s.id
                          LEFT JOIN attendance_sessions sess ON att.session_id = sess.id
                          LEFT JOIN classrooms c ON sess.classroom_id = c.id
                          ORDER BY att.attempted_at DESC LIMIT ?");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $attempts = $stmt->fetchAll();

    jsonResponse(true, 'Security audit attempts retrieved.', $attempts);
} elseif ($action === 'corrections') {
    $limit = (int)($_GET['limit'] ?? 100);
    $stmt = $db->prepare("SELECT c.*, 
                                 s.name as student_name, s.register_number,
                                 u.username as changed_by_user,
                                 sess.session_code, sess.session_date,
                                 sub.subject_name, sub.subject_code,
                                 t.period_number,
                                 DATE_FORMAT(c.created_at, '%b %d, %Y %h:%i %p') as formatted_date
                          FROM attendance_corrections c
                          JOIN students s ON c.student_id = s.id
                          JOIN users u ON c.changed_by_user_id = u.id
                          JOIN attendance_sessions sess ON c.session_id = sess.id
                          JOIN subjects sub ON sess.subject_id = sub.id
                          LEFT JOIN timetables t ON sess.timetable_id = t.id
                          ORDER BY c.created_at DESC LIMIT ?");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $corrections = $stmt->fetchAll();

    jsonResponse(true, 'Attendance corrections retrieved.', $corrections);
} else {
    // List historical sessions
    $limit = (int)($_GET['limit'] ?? 50);
    $query = "SELECT s.*, sub.subject_name, sec.name as section_name, 
                     COALESCE(c.classroom_name, c.room_number) as classroom_name,
                     c.room_number, fac.name as faculty_name,
                     (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) as total_present
              FROM attendance_sessions s
              JOIN subjects sub ON s.subject_id = sub.id
              JOIN sections sec ON s.section_id = sec.id
              JOIN classrooms c ON s.classroom_id = c.id
              JOIN faculty fac ON s.faculty_id = fac.id";

    $params = [];
    if ($user['role_name'] === 'Faculty') {
        $query .= " WHERE s.faculty_id = ?";
        $params[] = $user['faculty_id'];
    }

    $query .= " ORDER BY s.started_at DESC LIMIT " . $limit;
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $sessions = $stmt->fetchAll();

    jsonResponse(true, 'Sessions listed.', $sessions);
}
