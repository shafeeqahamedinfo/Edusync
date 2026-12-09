<?php
/**
 * API: Get Unread Notification Count
 * Method: GET
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];

try {
    $unreadCount = NotificationService::getUnreadCount($userId);
    jsonResponse(true, 'Unread count fetched.', [
        'unread_count' => $unreadCount
    ]);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to fetch unread count: ' . $e->getMessage(), [], 500);
}
