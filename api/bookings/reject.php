<?php
/**
 * API: Reject Classroom Booking
 * Method: POST
 * Role: Admin ONLY (Enforced on backend)
 * Body: { "booking_id": 123, "reason": "Conflict with scheduled exam" }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireRole('Admin');
$adminUserId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$bookingId = (int)($input['booking_id'] ?? 0);
$reason = trim($input['reason'] ?? '');

if ($bookingId <= 0) {
    jsonResponse(false, 'Booking ID is required.', [], 400);
}
if (empty($reason)) {
    jsonResponse(false, 'Rejection reason is mandatory.', [], 400);
}

try {
    $result = ClassroomBookingService::rejectBooking($bookingId, $adminUserId, $reason);
    jsonResponse(true, $result['message'], $result);
} catch (InvalidArgumentException $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
} catch (RuntimeException $e) {
    jsonResponse(false, $e->getMessage(), [], 409);
} catch (Exception $e) {
    jsonResponse(false, 'Rejection failed: ' . $e->getMessage(), [], 500);
}
