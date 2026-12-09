<?php
/**
 * API: Block Classroom for Maintenance or Exclusive Event
 * Method: POST
 * Role: Admin ONLY
 * Body: {
 *   "classroom_id": 1,
 *   "date": "2026-10-25",
 *   "start_time": "08:00",
 *   "end_time": "14:00",
 *   "title": "AV Equipment Overhaul",
 *   "reason": "Smart Board firmware update and projector lamp replacement"
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireRole('Admin');
$adminUserId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$classroomId = (int)($input['classroom_id'] ?? 0);
$date        = trim($input['date'] ?? '');
$startTime   = trim($input['start_time'] ?? '');
$endTime     = trim($input['end_time'] ?? '');
$title       = trim($input['title'] ?? 'Classroom Blocked');
$reason      = trim($input['reason'] ?? 'Administrative Block / Maintenance');

if ($classroomId <= 0 || empty($date) || empty($startTime) || empty($endTime)) {
    jsonResponse(false, 'Classroom, date, start time, and end time are required.', [], 400);
}

try {
    $result = ClassroomBookingService::blockClassroom(
        $classroomId,
        $date,
        $startTime,
        $endTime,
        $title,
        $reason,
        $adminUserId
    );
    jsonResponse(true, $result['message'], $result, 201);
} catch (RuntimeException $e) {
    jsonResponse(false, $e->getMessage(), [], 409);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to block classroom: ' . $e->getMessage(), [], 500);
}
