<?php
/**
 * API: Check Classroom Availability & Conflicts
 * Method: GET
 * Parameters:
 *   - classroom_id: int
 *   - date: string (YYYY-MM-DD)
 *   - start_time: string (HH:MM)
 *   - end_time: string (HH:MM)
 *   - expected_participants: int (optional)
 *   - ignore_id: int (optional, when editing)
 *   - all_rooms: 0 | 1 (optional, returns full catalog of rooms with availability flags)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireAuth();

$date      = $_GET['date'] ?? date('Y-m-d');
$startTime = $_GET['start_time'] ?? '09:00';
$endTime   = $_GET['end_time'] ?? '10:00';
$allRooms  = !empty($_GET['all_rooms']);
$minCap    = (int)($_GET['min_capacity'] ?? $_GET['expected_participants'] ?? 0);
$ignoreId  = !empty($_GET['ignore_id']) ? (int)$_GET['ignore_id'] : null;

try {
    if ($allRooms) {
        $facilities = [
            'projector'    => !empty($_GET['projector']),
            'smart_board'  => !empty($_GET['smart_board']),
            'ac'           => !empty($_GET['ac']),
            'audio_system' => !empty($_GET['audio_system']),
        ];
        $rooms = ClassroomBookingService::findAvailableClassrooms(
            $date,
            $startTime,
            $endTime,
            $minCap,
            $facilities,
            $ignoreId
        );
        jsonResponse(true, 'Classrooms availability retrieved.', [
            'date'       => $date,
            'start_time' => $startTime,
            'end_time'   => $endTime,
            'classrooms' => $rooms
        ]);
    } else {
        $classroomId = (int)($_GET['classroom_id'] ?? 0);
        if ($classroomId <= 0) {
            jsonResponse(false, 'Please select a classroom ID.', [], 400);
        }

        $result = ClassroomBookingService::checkAvailability(
            $classroomId,
            $date,
            $startTime,
            $endTime,
            $minCap,
            $ignoreId
        );

        $msg = $result['available'] 
            ? "Classroom is available for the requested time slot." 
            : implode(" ", $result['reasons']);

        jsonResponse($result['available'], $msg, $result);
    }
} catch (Exception $e) {
    jsonResponse(false, 'Availability check failed: ' . $e->getMessage(), [], 500);
}
