<?php
/**
 * API: Get Classroom Participants List
 * Method: GET
 * Parameters: session_id
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $participants = ClassroomService::getParticipantsList($sessionId);
    
    // Privacy protection for students viewing other students (Requirement 6: "Do not display unnecessary personal information to other students.")
    if ($user['role_name'] === 'Student') {
        $participants = array_map(function($p) {
            return [
                'student_id'        => $p['student_id'],
                'name'              => $p['name'],
                'joined_at'         => $p['joined_at'],
                'hand_raised'       => $p['hand_raised'],
                'drawing_permitted' => $p['drawing_permitted'],
                'connection_status' => $p['connection_status']
            ];
        }, $participants);
    }

    jsonResponse(true, 'Participants retrieved.', [
        'count'        => count($participants),
        'participants' => $participants
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
