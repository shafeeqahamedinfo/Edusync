<?php
/**
 * API: List User Notifications
 * Method: GET
 * Parameters:
 *   - category: 'all' | 'unread' | 'classes' | 'attendance' | 'assignments' | 'exams' | 'system'
 *   - unread_only: 0 | 1
 *   - priority: 'low' | 'normal' | 'high' | 'urgent'
 *   - search: string
 *   - page: int (default 1)
 *   - limit: int (default 15)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';
require_once __DIR__ . '/../../services/ReminderService.php';

$user = requireAuth();
$userId = (int)$user['id'];

// On notification fetch, trigger automatic pending reminder processing seamlessly
ReminderService::processDueReminders();

$category   = $_GET['category'] ?? 'all';
$unreadOnly = !empty($_GET['unread_only']) ? (int)$_GET['unread_only'] : 0;
$priority   = $_GET['priority'] ?? null;
$search     = $_GET['search'] ?? null;
$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = max(5, min(100, (int)($_GET['limit'] ?? 15)));

$roleScope  = $_GET['role_scope'] ?? $_GET['scope'] ?? 'me';

$filters = [
    'category'    => $category,
    'unread_only' => $unreadOnly,
    'priority'    => $priority,
    'search'      => $search,
    'role_scope'  => $roleScope
];

try {
    $result = NotificationService::getUserNotifications($userId, $filters, $page, $limit);
    jsonResponse(true, 'Notifications retrieved successfully.', $result);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to fetch notifications: ' . $e->getMessage(), [], 500);
}
