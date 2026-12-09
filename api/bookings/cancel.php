<?php
/**
 * API: Cancel Classroom Booking
 * Method: POST
 * Role: Faculty (own bookings) or Admin
 * Body: { "booking_id": 123, "reason": "No longer needed" }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireAnyRole(['Faculty', 'Admin', 'Student']);
$userId = (int)$user['id'];
$role = $user['role_name'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$bookingId = (int)($input['booking_id'] ?? 0);
$reason = !empty($input['reason']) ? trim($input['reason']) : null;

if ($bookingId <= 0) {
    jsonResponse(false, 'Booking ID is required.', [], 400);
}

try {
    $result = ClassroomBookingService::cancelBooking($bookingId, $userId, $role, $reason);
    jsonResponse(true, $result['message'], $result);
} catch (InvalidArgumentException $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
} catch (RuntimeException $e) {
    jsonResponse(false, $e->getMessage(), [], 403);
} catch (Exception $e) {
    jsonResponse(false, 'Cancellation failed: ' . $e->getMessage(), [], 500);
}
