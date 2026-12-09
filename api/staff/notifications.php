<?php
/**
 * API: Staff Notifications Center
 * Method: GET
 * Role: Faculty / Staff ONLY (Strict session-enforced data isolation)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/NotificationService.php';

header('Content-Type: application/json; charset=UTF-8');

// Strict role verification: only authenticated Faculty or Staff can access
$user = requireAnyRole(['Faculty', 'Staff']);
$userId = (int)$user['id'];

// Ignore any user_id passed in query string for security
$filters = [
    'category'   => isset($_GET['category']) ? trim($_GET['category']) : 'all',
    'priority'   => isset($_GET['priority']) ? trim($_GET['priority']) : '',
    'status'     => isset($_GET['status']) ? trim($_GET['status']) : 'all',
    'search'     => isset($_GET['search']) ? trim($_GET['search']) : '',
    'date_from'  => isset($_GET['date_from']) ? trim($_GET['date_from']) : '',
    'date_to'    => isset($_GET['date_to']) ? trim($_GET['date_to']) : '',
    'unread_only'=> (isset($_GET['status']) && $_GET['status'] === 'unread') || (isset($_GET['unread_only']) && $_GET['unread_only'] === '1')
];

$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = max(5, min(50, (int)($_GET['limit'] ?? 15)));

try {
    $data = NotificationService::getStaffNotifications($userId, $filters, $page, $limit);

    // Add staff specific category badge counts
    $db = getDBConnection();
    $catCounts = [
        'all'           => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId}")->fetchColumn(),
        'unread'        => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND is_read = 0")->fetchColumn(),
        'timetable'     => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND category IN ('timetable', 'classes')")->fetchColumn(),
        'attendance'    => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND category = 'attendance'")->fetchColumn(),
        'assignments'   => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND category IN ('assignments', 'assignment')")->fetchColumn(),
        'bookings'      => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND category IN ('bookings', 'booking')")->fetchColumn(),
        'classroom'     => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND category IN ('classroom', 'interactive_classroom')")->fetchColumn(),
        'announcements' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND category IN ('announcements', 'announcement', 'academic', 'system', 'general')")->fetchColumn()
    ];
    $data['category_counts'] = $catCounts;

    jsonResponse(true, 'Staff notifications fetched successfully.', $data);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to fetch staff notifications: ' . $e->getMessage(), [], 500);
}
