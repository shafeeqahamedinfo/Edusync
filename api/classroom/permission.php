<?php
/**
 * API: Classroom Controls & Permissions (Faculty Only)
 * Method: POST
 * Body: {
 *   "session_id": 1,
 *   "action": "whiteboard" | "chat" | "student_drawing" | "participant_drawing" | "lower_hands" | "anonymous_questions",
 *   "value": true | false,
 *   "student_id": 12 (for participant_drawing)
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireRole('Faculty');
$facultyUserId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);
$action    = trim($input['action'] ?? '');
$value     = isset($input['value']) ? (bool)$input['value'] : true;

if (!$sessionId || empty($action)) {
    jsonResponse(false, 'Session ID and action are required.', [], 400);
}

try {
    $db = getDBConnection();

    switch ($action) {
        case 'whiteboard':
            ClassroomService::toggleWhiteboard($sessionId, $facultyUserId, $value);
            jsonResponse(true, 'Whiteboard state updated.', ['whiteboard_active' => $value]);
            break;

        case 'chat':
            ClassroomService::toggleChat($sessionId, $facultyUserId, $value);
            jsonResponse(true, 'Chat permissions updated.', ['chat_enabled' => $value]);
            break;

        case 'student_drawing':
            ClassroomService::toggleStudentDrawing($sessionId, $facultyUserId, $value);
            jsonResponse(true, 'Collaborative drawing permission updated.', ['student_drawing_enabled' => $value]);
            break;

        case 'participant_drawing':
            $studentId = (int)($input['student_id'] ?? 0);
            if (!$studentId) {
                jsonResponse(false, 'Student ID is required.', [], 400);
            }
            ClassroomService::setParticipantDrawingPermission($sessionId, $facultyUserId, $studentId, $value);
            jsonResponse(true, 'Student drawing permission updated.', ['student_id' => $studentId, 'drawing_permitted' => $value]);
            break;

        case 'lower_hands':
            ClassroomService::lowerAllHands($sessionId, $facultyUserId);
            jsonResponse(true, 'All raised hands have been lowered.');
            break;

        case 'anonymous_questions':
            $stmt = $db->prepare("UPDATE presentation_sessions SET anonymous_questions_enabled = ?, last_update = NOW() WHERE id = ?");
            $stmt->execute([$value ? 1 : 0, $sessionId]);
            ClassroomService::emitEvent($sessionId, $facultyUserId, 'anonymous_questions_toggle', ['enabled' => $value]);
            jsonResponse(true, 'Anonymous questions setting updated.', ['anonymous_questions_enabled' => $value]);
            break;

        case 'student_slide_control':
            $stmt = $db->prepare("UPDATE presentation_sessions SET student_slide_control_enabled = ?, last_update = NOW() WHERE id = ?");
            $stmt->execute([$value ? 1 : 0, $sessionId]);
            ClassroomService::emitEvent($sessionId, $facultyUserId, 'student_slide_control_toggle', ['enabled' => $value]);
            jsonResponse(true, 'Student slide navigation permission updated.', ['student_slide_control_enabled' => $value]);
            break;

        default:
            jsonResponse(false, "Unknown permission action: {$action}", [], 400);
            break;
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
