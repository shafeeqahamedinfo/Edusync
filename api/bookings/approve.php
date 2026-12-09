<?php
/**
 * API: Approve Classroom Booking
 * Method: POST
 * Role: Admin ONLY (Enforced on backend)
 * Body: { "booking_id": 123, "admin_note": "Optional note" }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireRole('Admin');
$adminUserId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$bookingId = (int)($input['booking_id'] ?? 0);
$adminNote = !empty($input['admin_note']) ? trim($input['admin_note']) : null;

if ($bookingId <= 0) {
    jsonResponse(false, 'Booking ID is required.', [], 400);
}

try {
    $result = ClassroomBookingService::approveBooking($bookingId, $adminUserId, $adminNote);
    jsonResponse(true, $result['message'], $result);
} catch (RuntimeException $e) {
    jsonResponse(false, $e->getMessage(), [], 409); // Conflict or invalid state
} catch (Exception $e) {
    jsonResponse(false, 'Approval failed: ' . $e->getMessage(), [], 500);
}
