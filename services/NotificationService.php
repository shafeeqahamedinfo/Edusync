<?php
/**
 * NotificationService
 * Core service for notification management, preferences, and multi-channel dispatch.
 * Fully supports Role-Based Individual Notification Centers for Student, Staff, and Admin.
 */
require_once __DIR__ . '/../config/database.php';

class NotificationService {

    /**
     * Allowed notification categories
     */
    public const CATEGORIES = [
        'classes',
        'timetable',
        'attendance',
        'assignments',
        'exams',
        'bookings',
        'booking',
        'classroom',
        'academic',
        'announcements',
        'system'
    ];

    /**
     * Allowed priority levels
     */
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /**
     * Map category aliases to standardized grouped names
     */
    public static function resolveCategoryGroup(string $cat): array {
        $cat = strtolower(trim($cat));
        return match ($cat) {
            'timetable', 'classes' => ['timetable', 'classes'],
            'attendance'           => ['attendance'],
            'assignments'          => ['assignments', 'assignment'],
            'exams'                => ['exams', 'marks'],
            'bookings', 'booking'  => ['bookings', 'booking'],
            'classroom'            => ['classroom', 'interactive_classroom'],
            'academic'             => ['academic'],
            'announcements'        => ['announcements', 'announcement', 'general'],
            'system'               => ['system'],
            default                => [$cat]
        };
    }

    /**
     * Send a notification to a specific user
     */
    public static function send(
        int $userId,
        string $title,
        string $message,
        string $category = 'system',
        string $priority = 'normal',
        ?string $targetUrl = null,
        ?string $type = null
    ): int {
        $db = getDBConnection();

        $category = strtolower(trim($category));
        if (!in_array($category, self::CATEGORIES)) {
            $category = 'system';
        }

        $priority = strtolower(trim($priority));
        if (!in_array($priority, self::PRIORITIES)) {
            $priority = 'normal';
        }

        // Backward compatibility mapping for type
        if (!$type) {
            $type = match($category) {
                'classes', 'timetable' => 'timetable',
                'attendance'           => 'attendance',
                'assignments'          => 'assignment',
                'exams'                => 'marks',
                'bookings', 'booking'  => 'booking',
                'classroom'            => 'classroom',
                'announcements'        => 'announcement',
                default                => 'general'
            };
        }

        // Sanitize and normalize target_url to prevent open redirects and ensure /edu/ prefix
        $normalizedUrl = self::normalizeUrl($targetUrl);

        // Check user preferences: is in-app notification enabled for this category?
        $prefStmt = $db->prepare("SELECT in_app_enabled FROM notification_preferences WHERE user_id = ? AND category = ?");
        $prefStmt->execute([$userId, $category]);
        $pref = $prefStmt->fetch(PDO::FETCH_ASSOC);
        if ($pref && (int)$pref['in_app_enabled'] === 0) {
            // User disabled in-app notifications for this category
            return 0;
        }

        // Determine recipient role for faster filtering & auditing
        $roleStmt = $db->prepare("SELECT role_name FROM users WHERE id = ?");
        $roleStmt->execute([$userId]);
        $recipientRole = $roleStmt->fetchColumn() ?: 'Student';

        $stmt = $db->prepare("
            INSERT INTO notifications 
            (user_id, recipient_role, title, message, category, priority, target_url, type, link, is_read, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())
        ");
        $stmt->execute([
            $userId,
            $recipientRole,
            $title,
            $message,
            $category,
            $priority,
            $normalizedUrl,
            $type,
            $normalizedUrl
        ]);

        return (int)$db->lastInsertId();
    }

    /**
     * Send notification to multiple users
     */
    public static function sendBulk(
        array $userIds,
        string $title,
        string $message,
        string $category = 'system',
        string $priority = 'normal',
        ?string $targetUrl = null
    ): int {
        $count = 0;
        $uniqueIds = array_unique(array_filter(array_map('intval', $userIds)));
        foreach ($uniqueIds as $uid) {
            if ($uid > 0) {
                $id = self::send($uid, $title, $message, $category, $priority, $targetUrl);
                if ($id > 0) $count++;
            }
        }
        return $count;
    }

    /**
     * Broadcast notification to a target role or audience
     */
    public static function broadcast(
        string $targetAudience, // 'all', 'students', 'faculty', 'admin', 'section', 'class'
        string $title,
        string $message,
        string $category = 'announcements',
        string $priority = 'normal',
        ?string $targetUrl = null,
        ?int $targetId = null, // section_id or class_id
        ?int $senderUserId = null
    ): array {
        $db = getDBConnection();
        $targetAudience = strtolower(trim($targetAudience));
        $userIds = [];

        if ($targetAudience === 'all' || $targetAudience === 'everyone') {
            $stmt = $db->query("SELECT id FROM users WHERE status = 'active'");
            $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($targetAudience === 'students' || $targetAudience === 'student') {
            $stmt = $db->query("SELECT user_id FROM students WHERE status = 'active'");
            $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($targetAudience === 'faculty' || $targetAudience === 'staff') {
            $stmt = $db->query("SELECT user_id FROM faculty WHERE status = 'active'");
            $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($targetAudience === 'admin') {
            $stmt = $db->query("SELECT id FROM users WHERE role_name = 'Admin' AND status = 'active'");
            $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($targetAudience === 'section' && $targetId > 0) {
            $stmt = $db->prepare("SELECT user_id FROM students WHERE section_id = ? AND status = 'active'");
            $stmt->execute([$targetId]);
            $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($targetAudience === 'class' && $targetId > 0) {
            $stmt = $db->prepare("
                SELECT s.user_id FROM students s
                JOIN sections sec ON s.section_id = sec.id
                WHERE sec.class_id = ? AND s.status = 'active'
            ");
            $stmt->execute([$targetId]);
            $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }

        $userIds = array_unique(array_filter(array_map('intval', $userIds)));
        $count = self::sendBulk($userIds, $title, $message, $category, $priority, $targetUrl);

        if ($senderUserId) {
            logAudit($senderUserId, 'BROADCAST_NOTIFICATION', 'notifications', 0, "Broadcast to {$targetAudience} ({$count} recipients): {$title}");
        }

        return [
            'count'           => $count,
            'audience'        => $targetAudience,
            'recipient_count' => count($userIds)
        ];
    }

    /**
     * Create an official Admin Announcement with audit trail and delivery
     */
    public static function createAnnouncement(int $adminUserId, array $data): array {
        $db = getDBConnection();

        $title          = trim($data['title'] ?? '');
        $message        = trim($data['message'] ?? '');
        $targetAudience = strtolower(trim($data['target_audience'] ?? 'all'));
        $targetId       = !empty($data['target_id']) ? (int)$data['target_id'] : null;
        $category       = strtolower(trim($data['category'] ?? 'announcements'));
        $priority       = strtolower(trim($data['priority'] ?? 'normal'));
        $targetUrl      = !empty($data['target_url']) ? trim($data['target_url']) : null;

        if (empty($title)) {
            throw new InvalidArgumentException("Announcement title is required.");
        }
        if (empty($message)) {
            throw new InvalidArgumentException("Announcement message content is required.");
        }

        // Broadcast to audience
        $broadcastRes = self::broadcast(
            $targetAudience,
            $title,
            $message,
            $category,
            $priority,
            $targetUrl,
            $targetId,
            $adminUserId
        );

        $recipientCount = (int)($broadcastRes['count'] ?? 0);

        // Store into announcements table
        $stmt = $db->prepare("
            INSERT INTO announcements 
            (sender_id, target_audience, target_id, title, message, category, priority, target_url, recipient_count, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $adminUserId,
            $targetAudience,
            $targetId,
            $title,
            $message,
            $category,
            $priority,
            self::normalizeUrl($targetUrl),
            $recipientCount
        ]);
        $announcementId = (int)$db->lastInsertId();

        // Audit log
        logAudit(
            $adminUserId,
            'CREATE_ANNOUNCEMENT',
            'announcements',
            $announcementId,
            "Admin created announcement #{$announcementId} '{$title}' to {$targetAudience} ({$recipientCount} delivered)"
        );

        return [
            'id'              => $announcementId,
            'title'           => $title,
            'target_audience' => $targetAudience,
            'recipient_count' => $recipientCount,
            'created_at'      => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Normalize URL to ensure safe internal routing within /edu/
     */
    public static function normalizeUrl(?string $url): ?string {
        if (empty($url) || $url === '#') {
            return null;
        }
        $url = trim($url);
        // If absolute HTTP(S) URL, keep only if it matches localhost or EduSync domain
        if (preg_match('#^https?://#i', $url)) {
            $parsed = parse_url($url);
            $path = $parsed['path'] ?? '/edu/';
            if (!empty($parsed['query'])) {
                $path .= '?' . $parsed['query'];
            }
            $url = $path;
        }
        if (!str_starts_with($url, '/')) {
            $url = '/edu/' . ltrim($url, '/');
        } elseif (!str_starts_with($url, '/edu/')) {
            $url = '/edu' . $url;
        }
        return $url;
    }

    /**
     * Get Student Notifications (strictly student-isolated)
     */
    public static function getStudentNotifications(int $userId, array $filters = [], int $page = 1, int $limit = 20): array {
        // Enforce role scope strictly to this user
        $filters['strict_user_id'] = $userId;
        return self::getUserNotifications($userId, $filters, $page, $limit);
    }

    /**
     * Get Staff Notifications (strictly staff-isolated + live schedule reminders)
     */
    public static function getStaffNotifications(int $userId, array $filters = [], int $page = 1, int $limit = 20): array {
        $filters['strict_user_id'] = $userId;
        $result = self::getUserNotifications($userId, $filters, $page, $limit);
        $result['upcoming_schedule'] = self::getStaffScheduleReminders($userId);
        return $result;
    }

    /**
     * Get Admin Notifications (admin-specific + institution-wide monitoring)
     */
    public static function getAdminNotifications(int $userId, array $filters = [], int $page = 1, int $limit = 20): array {
        $result = self::getUserNotifications($userId, $filters, $page, $limit);
        $result['pending_actions'] = self::getAdminPendingActions();
        return $result;
    }

    /**
     * Get paginated and filtered notifications for a user (with role-scope auditing support)
     */
    public static function getUserNotifications(int $userId, array $filters = [], int $page = 1, int $limit = 20): array {
        $db = getDBConnection();
        $page = max(1, $page);
        $limit = max(5, min(100, $limit));
        $offset = ($page - 1) * $limit;

        // Determine current user's role
        $roleStmt = $db->prepare("SELECT role_name FROM users WHERE id = ?");
        $roleStmt->execute([$userId]);
        $userRole = $roleStmt->fetchColumn() ?: 'Student';

        $scope = strtolower(trim($filters['role_scope'] ?? $filters['scope'] ?? 'me'));
        $conditions = [];
        $params = [];

        // STRICT SECURITY: If strict_user_id is passed or user is Student/Faculty, NEVER allow viewing other users
        if (!empty($filters['strict_user_id']) || $userRole !== 'Admin') {
            $conditions[] = "n.user_id = ?";
            $params[] = $userId;
        } else {
            // Admin scope options
            if ($scope === 'staff' || $scope === 'faculty') {
                $conditions[] = "u.role_name = 'Faculty'";
            } elseif ($scope === 'student' || $scope === 'students') {
                $conditions[] = "u.role_name = 'Student'";
            } elseif ($scope === 'admin') {
                $conditions[] = "u.role_name = 'Admin'";
            } elseif ($scope === 'all_system' || $scope === 'institution') {
                // Institutional view: no user_id restriction
            } else {
                // Default 'me': Admin's personal notifications
                $conditions[] = "n.user_id = ?";
                $params[] = $userId;
            }
        }

        // Filter: Category
        if (!empty($filters['category']) && $filters['category'] !== 'all') {
            $cat = strtolower(trim($filters['category']));
            if ($cat === 'unread') {
                $conditions[] = "n.is_read = 0";
            } elseif ($cat === 'urgent') {
                $conditions[] = "n.priority = 'urgent'";
            } else {
                $categoryVariants = self::resolveCategoryGroup($cat);
                $placeholders = implode(',', array_fill(0, count($categoryVariants), '?'));
                $conditions[] = "n.category IN ($placeholders)";
                foreach ($categoryVariants as $variant) {
                    $params[] = $variant;
                }
            }
        }

        // Filter: Unread only or read status
        if (!empty($filters['unread_only']) || (isset($filters['status']) && $filters['status'] === 'unread')) {
            $conditions[] = "n.is_read = 0";
        } elseif (isset($filters['status']) && $filters['status'] === 'read') {
            $conditions[] = "n.is_read = 1";
        }

        // Filter: Priority
        if (!empty($filters['priority']) && in_array(strtolower($filters['priority']), self::PRIORITIES)) {
            $conditions[] = "n.priority = ?";
            $params[] = strtolower($filters['priority']);
        }

        // Filter: Date Range
        if (!empty($filters['date_from'])) {
            $conditions[] = "DATE(n.created_at) >= ?";
            $params[] = trim($filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $conditions[] = "DATE(n.created_at) <= ?";
            $params[] = trim($filters['date_to']);
        }

        // Filter: Search keyword
        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $conditions[] = "(n.title LIKE ? OR n.message LIKE ?)";
            $params[] = $term;
            $params[] = $term;
        }

        $whereClause = !empty($conditions) ? implode(" AND ", $conditions) : "1=1";

        // Count total matching
        $countSql = "SELECT COUNT(*) FROM notifications n JOIN users u ON n.user_id = u.id WHERE $whereClause";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $totalCount = (int)$countStmt->fetchColumn();

        // Count total unread for user
        $unreadStmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $unreadStmt->execute([$userId]);
        $unreadCount = (int)$unreadStmt->fetchColumn();

        // Calculate counts by role for Admin scope tabs
        $countsByRole = [
            'me'         => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId}")->fetchColumn(),
            'staff'      => (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON n.user_id = u.id WHERE u.role_name = 'Faculty'")->fetchColumn(),
            'student'    => (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON n.user_id = u.id WHERE u.role_name = 'Student'")->fetchColumn(),
            'admin'      => (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON n.user_id = u.id WHERE u.role_name = 'Admin'")->fetchColumn(),
            'all_system' => (int)$db->query("SELECT COUNT(*) FROM notifications")->fetchColumn()
        ];

        // Fetch paginated rows with enriched recipient metadata
        $sql = "SELECT n.id, n.user_id, n.title, n.message, n.category, n.priority, n.target_url, n.link, n.is_read, n.created_at, n.read_at,
                       u.role_name AS recipient_role, u.username AS recipient_username,
                       COALESCE(f.name, s.name, u.username) AS recipient_name,
                       sec.name AS recipient_section
                FROM notifications n
                JOIN users u ON n.user_id = u.id
                LEFT JOIN faculty f ON f.user_id = u.id
                LEFT JOIN students s ON s.user_id = u.id
                LEFT JOIN sections sec ON s.section_id = sec.id
                WHERE $whereClause 
                ORDER BY n.created_at DESC 
                LIMIT $limit OFFSET $offset";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Clean output rows
        $items = array_map(function($r) {
            $cat = $r['category'] ?? 'system';
            return [
                'id'                 => (int)$r['id'],
                'user_id'            => (int)$r['user_id'],
                'recipient_user_id'  => (int)$r['user_id'],
                'title'              => $r['title'],
                'message'            => $r['message'],
                'category'           => $cat,
                'category_label'     => self::getCategoryLabel($cat),
                'priority'           => $r['priority'] ?? 'normal',
                'target_url'         => $r['target_url'] ?? $r['link'] ?? '/edu/',
                'is_read'            => (bool)$r['is_read'],
                'created_at'         => $r['created_at'],
                'read_at'            => $r['read_at'],
                'time_ago'           => self::timeAgo($r['created_at']),
                'recipient_role'     => $r['recipient_role'] ?? 'User',
                'recipient_username' => $r['recipient_username'] ?? '',
                'recipient_name'     => $r['recipient_name'] ?? $r['recipient_username'] ?? 'User',
                'recipient_section'  => $r['recipient_section'] ?? null
            ];
        }, $rows);

        return [
            'notifications'  => $items,
            'pagination'     => [
                'current_page' => $page,
                'per_page'     => $limit,
                'total_items'  => $totalCount,
                'total_pages'  => (int)ceil($totalCount / $limit)
            ],
            'unread_count'   => $unreadCount,
            'counts_by_role' => $countsByRole,
            'current_role'   => $userRole,
            'current_scope'  => $scope
        ];
    }

    /**
     * Get user-friendly label for category
     */
    public static function getCategoryLabel(string $category): string {
        return match (strtolower($category)) {
            'timetable', 'classes' => 'Timetable',
            'attendance'           => 'Attendance',
            'assignments'          => 'Assignments',
            'exams'                => 'Examinations',
            'bookings', 'booking'  => 'Classroom Booking',
            'classroom'            => 'Interactive Classroom',
            'academic'             => 'Academic Notice',
            'announcements'        => 'Announcement',
            'system'               => 'System Alert',
            default                => ucfirst($category)
        };
    }

    /**
     * Mark single notification as read with strict ownership validation
     */
    public static function markAsRead(int $notificationId, int $userId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?");
        $stmt->execute([$notificationId, $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Mark all notifications as read based on user, role scope, and category.
     */
    public static function markAllAsRead(
        int $userId,
        ?string $category = null,
        string $userRole = 'Student',
        string $scope = 'me'
    ): int {
        $db = getDBConnection();

        $conditions = ["n.is_read = 0"];
        $params = [];

        if ($userRole === 'Admin') {
            if ($scope === 'staff' || $scope === 'faculty') {
                $conditions[] = "u.role_name = 'Faculty'";
            } elseif ($scope === 'student' || $scope === 'students') {
                $conditions[] = "u.role_name = 'Student'";
            } elseif ($scope === 'admin') {
                $conditions[] = "u.role_name = 'Admin'";
            } elseif ($scope === 'all_system') {
                // Institutional view
            } else {
                $conditions[] = "n.user_id = ?";
                $params[] = $userId;
            }
        } else {
            // Student and Faculty are always strictly scoped to themselves
            $conditions[] = "n.user_id = ?";
            $params[] = $userId;
        }

        if (!empty($category) && $category !== 'all') {
            $catVariants = self::resolveCategoryGroup($category);
            $placeholders = implode(',', array_fill(0, count($catVariants), '?'));
            $conditions[] = "n.category IN ($placeholders)";
            foreach ($catVariants as $v) {
                $params[] = $v;
            }
        }

        $where = implode(" AND ", $conditions);
        $sql = "UPDATE notifications n JOIN users u ON n.user_id = u.id SET n.is_read = 1, n.read_at = NOW() WHERE $where";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Delete an individual notification (with strict role-based ownership)
     */
    public static function deleteNotification(int $notificationId, int $userId, string $userRole = 'Student'): bool {
        $db = getDBConnection();
        if ($userRole === 'Admin') {
            $stmt = $db->prepare("DELETE FROM notifications WHERE id = ?");
            $stmt->execute([$notificationId]);
        } else {
            $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
            $stmt->execute([$notificationId, $userId]);
        }
        return $stmt->rowCount() > 0;
    }

    /**
     * Delete all read notifications based on user, role scope, and category.
     */
    public static function deleteAllRead(
        int $userId,
        string $userRole = 'Student',
        string $scope = 'me',
        ?string $category = null
    ): int {
        $db = getDBConnection();

        $conditions = ["n.is_read = 1"];
        $params = [];

        if ($userRole === 'Admin') {
            if ($scope === 'staff' || $scope === 'faculty') {
                $conditions[] = "u.role_name = 'Faculty'";
            } elseif ($scope === 'student' || $scope === 'students') {
                $conditions[] = "u.role_name = 'Student'";
            } elseif ($scope === 'admin') {
                $conditions[] = "u.role_name = 'Admin'";
            } elseif ($scope === 'all_system') {
                // Institutional view
            } else {
                $conditions[] = "n.user_id = ?";
                $params[] = $userId;
            }
        } else {
            $conditions[] = "n.user_id = ?";
            $params[] = $userId;
        }

        if (!empty($category) && $category !== 'all') {
            $catVariants = self::resolveCategoryGroup($category);
            $placeholders = implode(',', array_fill(0, count($catVariants), '?'));
            $conditions[] = "n.category IN ($placeholders)";
            foreach ($catVariants as $v) {
                $params[] = $v;
            }
        }

        $where = implode(" AND ", $conditions);
        $sql = "DELETE n FROM notifications n JOIN users u ON n.user_id = u.id WHERE $where";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Get unread notification count
     */
    public static function getUnreadCount(int $userId): int {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Fetch Admin Pending Actions summary
     */
    public static function getAdminPendingActions(): array {
        $db = getDBConnection();
        $actions = [
            'pending_bookings' => [
                'count' => 0,
                'items' => []
            ],
            'attendance_alerts' => [
                'count' => 0,
                'items' => []
            ],
            'system_issues' => [
                'count' => 0,
                'items' => []
            ]
        ];

        try {
            // 1. Pending classroom bookings
            $bStmt = $db->query("
                SELECT b.id, b.booking_title, b.booking_date, b.start_time, b.end_time,
                       c.room_number, COALESCE(f.name, u.username) AS requester_name
                FROM classroom_bookings b
                JOIN classrooms c ON b.classroom_id = c.id
                LEFT JOIN users u ON b.requester_user_id = u.id
                LEFT JOIN faculty f ON f.user_id = u.id
                WHERE b.status = 'pending'
                ORDER BY b.booking_date ASC, b.start_time ASC
                LIMIT 5
            ");
            $pendingBookings = $bStmt->fetchAll(PDO::FETCH_ASSOC);
            $totalPendingB = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'pending'")->fetchColumn();

            $actions['pending_bookings'] = [
                'count' => $totalPendingB,
                'items' => $pendingBookings
            ];
        } catch (Exception $e) {}

        try {
            // 2. Attendance monitoring: periods today without attendance opened
            $todayDay = date('l'); // e.g. Monday
            $todayDate = date('Y-m-d');
            $attStmt = $db->prepare("
                SELECT t.id, t.period_number, t.start_time, t.end_time,
                       sub.name AS subject_name, sec.name AS section_name, f.name AS faculty_name
                FROM timetables t
                JOIN subjects sub ON t.subject_id = sub.id
                JOIN sections sec ON t.section_id = sec.id
                LEFT JOIN faculty f ON t.faculty_id = f.id
                WHERE t.day_of_week = ?
                  AND t.id NOT IN (
                      SELECT timetable_id FROM attendance_sessions 
                      WHERE session_date = ? AND timetable_id IS NOT NULL
                  )
                ORDER BY t.start_time ASC
                LIMIT 5
            ");
            $attStmt->execute([$todayDay, $todayDate]);
            $missingAttendance = $attStmt->fetchAll(PDO::FETCH_ASSOC);

            $actions['attendance_alerts'] = [
                'count' => count($missingAttendance),
                'items' => $missingAttendance
            ];
        } catch (Exception $e) {}

        try {
            // 3. Urgent notifications or system alerts
            $sysStmt = $db->query("
                SELECT id, title, message, created_at, priority 
                FROM notifications 
                WHERE (category = 'system' OR priority = 'urgent') AND is_read = 0 
                ORDER BY created_at DESC 
                LIMIT 5
            ");
            $urgentAlerts = $sysStmt->fetchAll(PDO::FETCH_ASSOC);
            $actions['system_issues'] = [
                'count' => count($urgentAlerts),
                'items' => $urgentAlerts
            ];
        } catch (Exception $e) {}

        return $actions;
    }

    /**
     * Fetch Staff Schedule Reminders for today
     */
    public static function getStaffScheduleReminders(int $userId): array {
        $db = getDBConnection();
        $reminders = [];

        try {
            // Find faculty ID
            $fStmt = $db->prepare("SELECT id, name FROM faculty WHERE user_id = ?");
            $fStmt->execute([$userId]);
            $fac = $fStmt->fetch(PDO::FETCH_ASSOC);
            if (!$fac) {
                return [];
            }
            $facultyId = (int)$fac['id'];
            $todayDay = date('l');
            $todayDate = date('Y-m-d');

            $stmt = $db->prepare("
                SELECT t.id, t.period_number, t.start_time, t.end_time,
                       sub.name AS subject_name, sub.code AS subject_code,
                       sec.name AS section_name, c.room_number,
                       (SELECT COUNT(*) FROM attendance_sessions att 
                        WHERE att.timetable_id = t.id AND att.session_date = ?) AS attendance_taken
                FROM timetables t
                JOIN subjects sub ON t.subject_id = sub.id
                JOIN sections sec ON t.section_id = sec.id
                LEFT JOIN classrooms c ON t.classroom_id = c.id
                WHERE t.faculty_id = ? AND t.day_of_week = ?
                ORDER BY t.start_time ASC
            ");
            $stmt->execute([$todayDate, $facultyId, $todayDay]);
            $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $nowTime = date('H:i:s');
            foreach ($periods as $p) {
                $status = 'upcoming';
                if ($p['attendance_taken'] > 0) {
                    $status = 'attendance_completed';
                } elseif ($nowTime >= $p['start_time'] && $nowTime <= $p['end_time']) {
                    $status = 'in_progress';
                } elseif ($nowTime > $p['end_time']) {
                    $status = 'missed_attendance';
                }

                $reminders[] = [
                    'timetable_id'     => (int)$p['id'],
                    'period_number'    => (int)$p['period_number'],
                    'start_time'       => $p['start_time'],
                    'end_time'         => $p['end_time'],
                    'subject_name'     => $p['subject_name'],
                    'subject_code'     => $p['subject_code'],
                    'section_name'     => $p['section_name'],
                    'room_number'      => $p['room_number'] ?? 'TBA',
                    'status'           => $status,
                    'attendance_taken' => (bool)$p['attendance_taken']
                ];
            }
        } catch (Exception $e) {}

        return $reminders;
    }

    /**
     * Fetch user notification preferences
     */
    public static function getPreferences(int $userId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT * FROM notification_preferences WHERE user_id = ?");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $prefs = [];
        foreach ($rows as $r) {
            $prefs[$r['category']] = [
                'in_app_enabled'   => (bool)$r['in_app_enabled'],
                'browser_enabled'  => (bool)$r['browser_enabled'],
                'push_enabled'     => (bool)$r['push_enabled'],
                'sound_enabled'    => (bool)$r['sound_enabled'],
                'reminder_minutes' => (int)$r['reminder_minutes']
            ];
        }

        // Fill missing categories with defaults
        $baseCategories = ['classes', 'timetable', 'attendance', 'assignments', 'exams', 'bookings', 'classroom', 'announcements', 'system'];
        foreach ($baseCategories as $cat) {
            if (!isset($prefs[$cat])) {
                $prefs[$cat] = [
                    'in_app_enabled'   => true,
                    'browser_enabled'  => true,
                    'push_enabled'     => true,
                    'sound_enabled'    => true,
                    'reminder_minutes' => 10
                ];
            }
        }
        return $prefs;
    }

    /**
     * Save user notification preferences
     */
    public static function updatePreferences(int $userId, array $newPrefs): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("
            INSERT INTO notification_preferences 
            (user_id, category, in_app_enabled, browser_enabled, push_enabled, sound_enabled, reminder_minutes) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            in_app_enabled = VALUES(in_app_enabled),
            browser_enabled = VALUES(browser_enabled),
            push_enabled = VALUES(push_enabled),
            sound_enabled = VALUES(sound_enabled),
            reminder_minutes = VALUES(reminder_minutes)
        ");

        $baseCategories = ['classes', 'timetable', 'attendance', 'assignments', 'exams', 'bookings', 'classroom', 'announcements', 'system'];
        foreach ($baseCategories as $cat) {
            if (isset($newPrefs[$cat]) && is_array($newPrefs[$cat])) {
                $p = $newPrefs[$cat];
                $inApp   = isset($p['in_app_enabled']) ? ($p['in_app_enabled'] ? 1 : 0) : 1;
                $browser = isset($p['browser_enabled']) ? ($p['browser_enabled'] ? 1 : 0) : 1;
                $push    = isset($p['push_enabled']) ? ($p['push_enabled'] ? 1 : 0) : 1;
                $sound   = isset($p['sound_enabled']) ? ($p['sound_enabled'] ? 1 : 0) : 1;
                $mins    = isset($p['reminder_minutes']) ? max(1, min(60, (int)$p['reminder_minutes'])) : 10;

                $stmt->execute([$userId, $cat, $inApp, $browser, $push, $sound, $mins]);
            }
        }
        return true;
    }

    /**
     * Save Web Push subscription
     */
    public static function savePushSubscription(int $userId, string $endpoint, string $p256dh, string $auth): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, created_at)
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE auth = VALUES(auth), created_at = NOW()
        ");
        return $stmt->execute([$userId, $endpoint, $p256dh, $auth]);
    }

    /**
     * Delete Web Push subscription
     */
    public static function deletePushSubscription(int $userId, string $endpoint): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?");
        $stmt->execute([$userId, $endpoint]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Friendly time-ago formatter
     */
    public static function timeAgo(string $datetime): string {
        $time = strtotime($datetime);
        $diff = time() - $time;

        if ($diff < 60) return "Just now";
        if ($diff < 3600) return floor($diff / 60) . "m ago";
        if ($diff < 86400) return floor($diff / 3600) . "h ago";
        if ($diff < 604800) return floor($diff / 86400) . "d ago";
        return date('M j, Y', $time);
    }
}
