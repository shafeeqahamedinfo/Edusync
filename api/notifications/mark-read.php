<?php
/**
 * API: Mark Individual Notification as Read
 * Method: POST
 * Body: { "id": 123 }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

header('Content-Type: application/json; charset=UTF-8');

$user = requireAuth();
$userId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$notifId = (int)($input['id'] ?? 0);

if (!$notifId) {
    jsonResponse(false, 'Notification ID is required.', [], 400);
}

try {
    $ok = NotificationService::markAsRead($notifId, $userId);
    $unreadCount = NotificationService::getUnreadCount($userId);

    if ($ok) {
        jsonResponse(true, 'Notification marked as read.', [
            'id'           => $notifId,
            'unread_count' => $unreadCount
        ]);
    } else {
        jsonResponse(false, 'Notification not found or access denied.', [], 404);
    }
} catch (Exception $e) {
    jsonResponse(false, 'Failed to update notification: ' . $e->getMessage(), [], 500);
}
