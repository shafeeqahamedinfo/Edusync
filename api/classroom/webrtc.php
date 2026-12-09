<?php
/**
 * API: WebRTC Signaling for Live Audio/Video & Screen Sharing
 * Methods: GET (poll signals), POST (dispatch signal, toggle screen share)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$roleName = $user['role_name'] ?? 'Student';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId    = (int)($_GET['session_id'] ?? 0);
    $lastSignalId = (int)($_GET['last_signal_id'] ?? 0);

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        $signals = ClassroomService::getWebRTCSignals($sessionId, $userId, $lastSignalId);
        jsonResponse(true, 'Signals retrieved.', [
            'signals' => $signals,
            'count'   => count($signals)
        ]);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? 'signal';
    $sessionId = (int)($input['session_id'] ?? 0);

    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if ($action === 'toggle_share') {
            if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                jsonResponse(false, 'Only faculty can initiate screen sharing.', [], 403);
            }
            $active = isset($input['active']) ? (bool)$input['active'] : true;
            ClassroomService::toggleScreenShare($sessionId, $userId, $active);
            jsonResponse(true, 'Screen sharing status updated.', ['active_screen_share' => $active]);
        } else {
            // WebRTC signal dispatch (offer, answer, candidate, stop_share)
            $receiverId = !empty($input['receiver_id']) ? (int)$input['receiver_id'] : null;
            $signalType = trim($input['signal_type'] ?? 'candidate');
            $data       = (array)($input['data'] ?? []);

            $signalId = ClassroomService::sendWebRTCSignal($sessionId, $userId, $receiverId, $signalType, $data);
            jsonResponse(true, 'WebRTC signal transmitted.', ['signal_id' => $signalId]);
        }
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
