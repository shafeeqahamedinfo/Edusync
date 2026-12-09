<?php
/**
 * API: Attendance Session Status & Real-time Live Metrics
 * Endpoint: /api/attendance/status.php
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$db = getDBConnection();

$sessionId = (int)($_GET['session_id'] ?? ($_POST['session_id'] ?? 0));
$sessionCode = trim($_GET['session_code'] ?? ($_POST['session_code'] ?? ''));

// If student is checking status:
if ($user['role_name'] === 'Student') {
    $studentId = (int)($user['student_id'] ?? 0);
    $sectionId = (int)($user['profile']['section_id'] ?? 0);

    // Look for active session in student's section
    if ($sessionId) {
        $session = AttendanceService::findSession($sessionId);
    } elseif (!empty($sessionCode)) {
        $session = AttendanceService::findSession($sessionCode);
    } else {
        $stmt = $db->prepare("SELECT s.*, 
                                     COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                     COALESCE(c.building_name, c.building) as building_name,
                                     c.latitude as class_lat, c.longitude as class_lon,
                                     COALESCE(c.allowed_radius, c.allowed_radius_meters, 50) as allowed_radius,
                                     c.max_gps_accuracy,
                                     sub.subject_name, sub.subject_code,
                                     fac.name as faculty_name
                              FROM attendance_sessions s
                              JOIN classrooms c ON s.classroom_id = c.id
                              JOIN subjects sub ON s.subject_id = sub.id
                              JOIN faculty fac ON s.faculty_id = fac.id
                              WHERE s.section_id = ? AND s.status = 'active'
                              ORDER BY s.started_at DESC LIMIT 1");
        $stmt->execute([$sectionId]);
        $session = $stmt->fetch();
    }

    if (!$session) {
        jsonResponse(true, 'No active attendance session found for your section.', [
            'has_active_session' => false,
            'session'            => null,
            'already_marked'     => false
        ]);
    }

    // Check if student has already marked attendance
    $chkStmt = $db->prepare("SELECT a.*, 
                                    DATE_FORMAT(a.marked_at, '%h:%i:%s %p') as marked_at_formatted
                             FROM attendance a
                             WHERE a.session_id = ? AND a.student_id = ?");
    $chkStmt->execute([$session['id'], $studentId]);
    $attendanceRecord = $chkStmt->fetch();

    jsonResponse(true, 'Session status retrieved.', [
        'has_active_session' => ($session['status'] === 'active'),
        'already_marked'     => ($attendanceRecord !== false),
        'attendance_record'  => $attendanceRecord ?: null,
        'session'            => [
            'id'                => (int)$session['id'],
            'session_code'      => $session['session_code'],
            'attendance_method' => $session['attendance_method'] ?? 'QR',
            'subject_name'      => $session['subject_name'],
            'classroom_name'    => $session['classroom_name'] ?? $session['room_number'],
            'building_name'     => $session['building_name'] ?? $session['building'],
            'class_latitude'    => (float)$session['class_lat'],
            'class_longitude'   => (float)$session['class_lon'],
            'allowed_radius'    => (int)$session['allowed_radius'],
            'max_gps_accuracy'  => (int)($session['max_gps_accuracy'] ?? 100),
            'start_time'        => $session['start_time'] ?? null,
            'end_time'          => $session['end_time'] ?? null,
            'expires_at'        => $session['qr_expires_at'] ?? $session['token_expires_at'],
            'status'            => $session['status']
        ]
    ]);
}

// If faculty or admin is querying session stats:
if (!$sessionId && !empty($sessionCode)) {
    $sess = AttendanceService::findSession($sessionCode);
    $sessionId = $sess ? (int)$sess['id'] : 0;
}

if (!$sessionId) {
    // If faculty wants their currently active session
    $facultyId = (int)($user['faculty_id'] ?? 0);
    $activeStmt = $db->prepare("SELECT id FROM attendance_sessions WHERE faculty_id = ? AND status = 'active' ORDER BY started_at DESC LIMIT 1");
    $activeStmt->execute([$facultyId]);
    $sessionId = (int)$activeStmt->fetchColumn();

    if (!$sessionId) {
        jsonResponse(true, 'No active session found.', ['active' => false]);
    }
}

try {
    $stats = AttendanceService::getSessionStats($sessionId);
    jsonResponse(true, 'Session status retrieved.', $stats);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
