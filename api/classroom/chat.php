<?php
/**
 * API: Classroom Chat (Messages & Moderation)
 * Methods: GET (poll messages), POST (send message or moderate)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$userName = $user['name'] ?? 'User';
$roleName = $user['role_name'] ?? 'Student';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    $lastId    = (int)($_GET['last_id'] ?? 0);

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if ($roleName === 'Student') {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        $messages = ClassroomService::getChatMessages($sessionId, $lastId);
        jsonResponse(true, 'Chat messages retrieved.', [
            'messages' => $messages,
            'count'    => count($messages)
        ]);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? 'send';
    $sessionId = (int)($input['session_id'] ?? 0);

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if ($roleName === 'Student') {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        if ($action === 'moderate') {
            // Only faculty can moderate chat
            if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                jsonResponse(false, 'Unauthorized to moderate chat messages.', [], 403);
            }
            $msgId = (int)($input['message_id'] ?? 0);
            if (!$msgId) {
                jsonResponse(false, 'Message ID is required.', [], 400);
            }
            ClassroomService::moderateChatMessage($sessionId, $userId, $msgId);
            jsonResponse(true, 'Message has been moderated.');
        } else {
            // Send new message
            $message = trim($input['message'] ?? '');
            if (empty($message)) {
                jsonResponse(false, 'Message content cannot be empty.', [], 400);
            }
            $res = ClassroomService::sendChatMessage($sessionId, $userId, $userName, $roleName, $message);
            jsonResponse(true, 'Message sent.', $res);
        }
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
