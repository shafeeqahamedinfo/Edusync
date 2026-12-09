<?php
/**
 * API: Notifications Live Polling
 * Method: GET
 * Parameters:
 *   - last_id: int (only notifications with id > last_id)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';
require_once __DIR__ . '/../../services/ReminderService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$lastId = max(0, (int)($_GET['last_id'] ?? 0));

// Process any pending reminders that have arrived
ReminderService::processDueReminders();

$db = getDBConnection();

// Fetch new unread notifications since last_id
$stmt = $db->prepare("
    SELECT id, title, message, category, priority, target_url, created_at 
    FROM notifications 
    WHERE user_id = ? 
      AND id > ? 
      AND is_read = 0 
    ORDER BY id ASC 
    LIMIT 10
");
$stmt->execute([$userId, $lastId]);
$newItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

$unreadCount = NotificationService::getUnreadCount($userId);
$prefs = NotificationService::getPreferences($userId);

jsonResponse(true, 'Poll results', [
    'new_notifications' => $newItems,
    'unread_count'      => $unreadCount,
    'preferences'       => $prefs,
    'server_time'       => date('Y-m-d H:i:s')
]);
