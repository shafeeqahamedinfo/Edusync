<?php
/**
 * API: Classroom Bookings & Schedule Calendar Feed
 * Method: GET
 * Parameters:
 *   - start_date: string (YYYY-MM-DD)
 *   - end_date: string (YYYY-MM-DD)
 *   - classroom_id: int (optional)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireAuth();

$startDate   = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$endDate     = $_GET['end_date'] ?? date('Y-m-d', strtotime('+30 days'));
$classroomId = !empty($_GET['classroom_id']) ? (int)$_GET['classroom_id'] : null;

try {
    $events = ClassroomBookingService::getCalendarEvents($startDate, $endDate, $classroomId);
    jsonResponse(true, 'Calendar schedule retrieved successfully.', [
        'start_date' => $startDate,
        'end_date'   => $endDate,
        'events'     => $events
    ]);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to fetch calendar: ' . $e->getMessage(), [], 500);
}
