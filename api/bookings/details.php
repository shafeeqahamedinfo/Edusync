<?php
/**
 * API: Booking Details & Audit History
 * Method: GET
 * Parameters: id=123
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$userRole = $user['role_name'] ?? 'User';

$bookingId = (int)($_GET['id'] ?? 0);
if ($bookingId <= 0) {
    jsonResponse(false, 'Booking ID is required.', [], 400);
}

try {
    $details = ClassroomBookingService::getBookingDetails($bookingId);
    if (!$details) {
        jsonResponse(false, 'Booking not found.', [], 404);
    }

    // Permission check: Students & Faculty can only view their own; Admin can view all
    if ($userRole === 'Faculty') {
        $facId = (int)($user['faculty_id'] ?? 0);
        if ($details['requester_type'] !== 'faculty' || $facId !== (int)$details['requested_by']) {
            jsonResponse(false, 'Forbidden: You can only view your own booking details.', [], 403);
        }
    } elseif ($userRole === 'Student') {
        $studId = (int)($user['student_id'] ?? 0);
        if ($details['requester_type'] !== 'student' || $studId !== (int)$details['requested_by']) {
            jsonResponse(false, 'Forbidden: You can only view your own booking details.', [], 403);
        }
    } elseif ($userRole !== 'Admin') {
        jsonResponse(false, 'Forbidden: Insufficient privileges.', [], 403);
    }

    jsonResponse(true, 'Booking details retrieved successfully.', $details);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to fetch details: ' . $e->getMessage(), [], 500);
}
