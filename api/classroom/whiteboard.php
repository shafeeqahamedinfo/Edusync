<?php
/**
 * API: Classroom Whiteboard & Canvas Annotations
 * Methods: GET (snapshots), POST (draw stroke, clear canvas, save snapshot)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$roleName = $user['role_name'] ?? 'Student';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if ($roleName === 'Student') {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        $snapshots = ClassroomService::getWhiteboardSnapshots($sessionId);
        jsonResponse(true, 'Whiteboard snapshots retrieved.', [
            'snapshots' => $snapshots,
            'count'     => count($snapshots)
        ]);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? 'stroke';
    $sessionId = (int)($input['session_id'] ?? 0);

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if ($roleName === 'Student') {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        switch ($action) {
            case 'stroke':
                $strokeData = (array)($input['stroke'] ?? $input['data'] ?? []);
                ClassroomService::broadcastStroke($sessionId, $userId, $strokeData);
                jsonResponse(true, 'Stroke broadcasted.');
                break;

            case 'clear':
                ClassroomService::clearWhiteboard($sessionId, $userId);
                jsonResponse(true, 'Whiteboard canvas cleared.');
                break;

            case 'save_snapshot':
                $base64 = $input['image_data'] ?? '';
                $slideNum = isset($input['slide_number']) ? (int)$input['slide_number'] : null;
                if (empty($base64)) {
                    jsonResponse(false, 'Image data is required.', [], 400);
                }
                $url = ClassroomService::saveWhiteboardSnapshot($sessionId, $userId, $base64, $slideNum);
                jsonResponse(true, 'Snapshot saved successfully.', ['url' => $url]);
                break;

            default:
                jsonResponse(false, "Unknown whiteboard action: {$action}", [], 400);
                break;
        }
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
