<?php
/**
 * API: Delete Notification(s)
 * Method: POST
 * Body: { "id": 123 } OR { "delete_all_read": true }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$userRole = $user['role_name'] ?? 'Student';

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$roleScope = trim($input['role_scope'] ?? $input['scope'] ?? 'me');
$category  = !empty($input['category']) && $input['category'] !== 'all' ? trim($input['category']) : null;

try {
    if (!empty($input['delete_all_read'])) {
        $deletedCount = NotificationService::deleteAllRead($userId, $userRole, $roleScope, $category);
        $unreadCount = NotificationService::getUnreadCount($userId);
        jsonResponse(true, "Cleared {$deletedCount} read notification(s).", [
            'deleted_count' => $deletedCount,
            'unread_count'  => $unreadCount
        ]);
    } else {
        $notifId = (int)($input['id'] ?? 0);
        if (!$notifId) {
            jsonResponse(false, 'Notification ID is required.', [], 400);
        }
        $ok = NotificationService::deleteNotification($notifId, $userId, $userRole);
        $unreadCount = NotificationService::getUnreadCount($userId);
        if ($ok) {
            jsonResponse(true, 'Notification deleted successfully.', [
                'id'           => $notifId,
                'unread_count' => $unreadCount
            ]);
        } else {
            jsonResponse(false, 'Notification not found or access denied.', [], 404);
        }
    }
} catch (Exception $e) {
    jsonResponse(false, 'Failed to delete notification: ' . $e->getMessage(), [], 500);
}
