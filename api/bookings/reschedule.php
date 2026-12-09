<?php
/**
 * API: Reschedule Classroom Booking
 * Method: POST
 * Role: Admin ONLY (Enforced on backend)
 * Body: {
 *   "booking_id": 123,
 *   "new_classroom_id": 2,
 *   "new_date": "2026-10-20",
 *   "new_start_time": "11:00",
 *   "new_end_time": "12:30",
 *   "reason": "Classroom LH-101 AC repair"
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireRole('Admin');
$adminUserId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$bookingId       = (int)($input['booking_id'] ?? 0);
$newClassroomId  = (int)($input['new_classroom_id'] ?? 0);
$newDate         = trim($input['new_date'] ?? '');
$newStartTime    = trim($input['new_start_time'] ?? '');
$newEndTime      = trim($input['new_end_time'] ?? '');
$reason          = !empty($input['reason']) ? trim($input['reason']) : null;

if ($bookingId <= 0 || $newClassroomId <= 0 || empty($newDate) || empty($newStartTime) || empty($newEndTime)) {
    jsonResponse(false, 'All reschedule parameters (room, date, times) are required.', [], 400);
}

try {
    $result = ClassroomBookingService::rescheduleBooking(
        $bookingId,
        $adminUserId,
        $newClassroomId,
        $newDate,
        $newStartTime,
        $newEndTime,
        $reason
    );
    jsonResponse(true, $result['message'], $result);
} catch (RuntimeException $e) {
    jsonResponse(false, $e->getMessage(), [], 409);
} catch (Exception $e) {
    jsonResponse(false, 'Rescheduling failed: ' . $e->getMessage(), [], 500);
}
