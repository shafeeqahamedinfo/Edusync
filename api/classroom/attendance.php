<?php
/**
 * API: Classroom Period Attendance Integration
 * Methods: GET (status), POST (open period attendance session)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$roleName = $user['role_name'] ?? 'Student';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT ps.attendance_session_id, att.session_code, att.attendance_method, att.status, att.expires_at,
                   (SELECT COUNT(*) FROM attendance_records WHERE session_id = att.id) as marked_count
            FROM presentation_sessions ps
            LEFT JOIN attendance_sessions att ON ps.attendance_session_id = att.id
            WHERE ps.id = ?
        ");
        $stmt->execute([$sessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        jsonResponse(true, 'Attendance link status.', $row ?: []);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else if ($method === 'POST') {
    if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
        jsonResponse(false, 'Only faculty can open period attendance sessions.', [], 403);
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $sessionId = (int)($input['session_id'] ?? 0);
    $attMethod = trim($input['method'] ?? 'QR');
    $radius    = (int)($input['radius'] ?? 50);

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        $res = ClassroomService::openPeriodAttendanceSession($sessionId, $userId, $attMethod, $radius);
        jsonResponse(true, 'Period attendance session launched and linked.', $res);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
