<?php
/**
 * API: Live Classroom GPS Attendance Policy (GET for Faculty/Admin, POST for HOD/Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/LiveClassroomAttendanceService.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    jsonResponse(true, 'Policy retrieved.', LiveClassroomAttendanceService::getPolicy());
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    try {
        $policy = LiveClassroomAttendanceService::updatePolicy($user, $input);
        jsonResponse(true, 'GPS attendance policy updated.', $policy);
    } catch (Exception $e) {
        $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
        jsonResponse(false, $e->getMessage(), [], $code);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
