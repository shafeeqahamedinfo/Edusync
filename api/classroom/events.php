<?php
/**
 * API: Classroom Real-Time Events Stream (SSE / Polling Fallback)
 * Method: GET
 * Parameters:
 *   - session_id: int
 *   - last_event_id: int
 *   - stream: 1 for SSE, 0 for JSON polling
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);
$lastId    = (int)($_GET['last_event_id'] ?? $_GET['last_id'] ?? 0);
$isStream  = !empty($_GET['stream']) && $_GET['stream'] == '1';

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

if ($isStream) {
    if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
        try {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
        } catch (Exception $e) {
            jsonResponse(false, $e->getMessage(), ['terminated' => true], 403);
        }
    }
    // Server-Sent Events mode
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no');

    // Send initial ping
    echo "event: ping\ndata: " . json_encode(['time' => time()]) . "\n\n";
    @ob_flush();
    @flush();

    $events = ClassroomService::getEvents($sessionId, $lastId);
    foreach ($events as $ev) {
        echo "id: {$ev['id']}\n";
        echo "event: {$ev['event_type']}\n";
        echo "data: " . json_encode($ev) . "\n\n";
        $lastId = $ev['id'];
    }
    @ob_flush();
    @flush();
    exit;
} else {
    // Fast Polling / Fallback JSON mode
    try {
        if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
        }
        $events = ClassroomService::getEvents($sessionId, $lastId);
        $state  = ClassroomService::getSessionState($sessionId, (int)$user['id'], $user['role_name']);

        jsonResponse(true, 'Events fetched.', [
            'events'         => $events,
            'count'          => count($events),
            'last_event_id'  => !empty($events) ? end($events)['id'] : $lastId,
            'session_status' => $state['status'],
            'presentation_id'=> $state['presentation_id'] ?? null,
            'title'          => $state['title'],
            'file_path'      => $state['file_path'],
            'total_slides'   => $state['total_slides'],
            'current_slide'  => $state['current_slide'],
            'participants'   => $state['participants_count'],
            'hands_raised'   => $state['hands_raised_count'],
            'is_drawing'     => $state['is_drawing_permitted'],
            'student_slide_control_enabled' => $state['student_slide_control_enabled'] ?? false,
            'violation_count' => $state['violation_count'] ?? 0,
            'participation_status' => $state['participation_status'] ?? 'ACTIVE',
            'active_poll'    => $state['active_poll'],
            'screen_share'   => $state['active_screen_share'],
            'attendance_id'  => $state['attendance_session_id'],
            'manual_attendance_open' => $state['manual_attendance_open'] ?? false
        ]);
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $isForbidden = str_contains($msg, 'Access') || str_contains($msg, 'Approval') || str_contains($msg, 'required');
        $code = $isForbidden ? 403 : 400;
        jsonResponse(false, $msg, [
            'terminated'       => ($code === 403),
            'requires_reentry' => str_contains($msg, 'Re-entry'),
        ], $code);
    }
}
