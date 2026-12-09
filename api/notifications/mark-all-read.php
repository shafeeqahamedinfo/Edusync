<?php
/**
 * API: Mark All Notifications as Read
 * Method: POST
 * Body: { "category": "all" | "classes" | ... } (optional)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$userRole = $user['role_name'] ?? 'Student';

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$category  = !empty($input['category']) && $input['category'] !== 'all' ? trim($input['category']) : null;
$roleScope = trim($input['role_scope'] ?? $input['scope'] ?? 'me');

try {
    $updatedCount = NotificationService::markAllAsRead($userId, $category, $userRole, $roleScope);
    $unreadCount = NotificationService::getUnreadCount($userId);

    jsonResponse(true, "Marked {$updatedCount} notification(s) as read.", [
        'updated_count' => $updatedCount,
        'unread_count'  => $unreadCount
    ]);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to update notifications: ' . $e->getMessage(), [], 500);
}
