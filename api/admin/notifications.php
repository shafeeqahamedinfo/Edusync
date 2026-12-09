<?php
/**
 * API: Admin Notifications Center
 * Method: GET
 * Role: Admin ONLY (Strict session-enforced authorization)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/NotificationService.php';

header('Content-Type: application/json; charset=UTF-8');

// Strict role verification: only authenticated Admin can access
$user = requireRole('Admin');
$userId = (int)$user['id'];

$filters = [
    'role_scope' => isset($_GET['role_scope']) ? trim($_GET['role_scope']) : 'me',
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
    $data = NotificationService::getAdminNotifications($userId, $filters, $page, $limit);

    // Add admin specific category badge counts
    $db = getDBConnection();
    $scopeSql = ($filters['role_scope'] === 'all_system' || $filters['role_scope'] === 'institution') 
        ? "1=1" 
        : "user_id = {$userId}";

    $catCounts = [
        'all'           => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql")->fetchColumn(),
        'unread'        => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND is_read = 0")->fetchColumn(),
        'urgent'        => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND priority = 'urgent'")->fetchColumn(),
        'timetable'     => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND category IN ('timetable', 'classes')")->fetchColumn(),
        'attendance'    => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND category = 'attendance'")->fetchColumn(),
        'bookings'      => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND category IN ('bookings', 'booking')")->fetchColumn(),
        'academic'      => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND category IN ('academic', 'assignments', 'exams')")->fetchColumn(),
        'classroom'     => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND category IN ('classroom', 'interactive_classroom')")->fetchColumn(),
        'system'        => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE $scopeSql AND category = 'system'")->fetchColumn()
    ];
    $data['category_counts'] = $catCounts;

    jsonResponse(true, 'Admin notifications fetched successfully.', $data);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to fetch admin notifications: ' . $e->getMessage(), [], 500);
}
