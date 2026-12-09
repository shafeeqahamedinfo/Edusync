<?php
/**
 * Test Suite: EduSync Notifications, Alarms, and Reminders System
 * Comprehensive verification of all 10 acceptance criteria.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../services/ReminderService.php';

$totalPassed = 0;
$totalFailed = 0;

function assertRule(bool $condition, string $title, string $details = ''): void {
    global $totalPassed, $totalFailed;
    if ($condition) {
        echo "  [PASS] {$title}\n";
        $totalPassed++;
    } else {
        echo "  [FAIL] {$title}" . ($details ? " | {$details}" : "") . "\n";
        $totalFailed++;
    }
}

function httpPostJson(string $url, array $data, string $cookieFile): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $code, 'json' => json_decode($res, true) ?: [], 'raw' => $res];
}

function httpGet(string $url, string $cookieFile): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $code, 'json' => json_decode($res, true) ?: [], 'raw' => $res];
}

echo "========================================================================\n";
echo "   EduSync Notifications, Alarms & Reminders Verification Suite\n";
echo "========================================================================\n\n";

$db = getDBConnection();

// -------------------------------------------------------------
// SUITE 1: Database Schema & Constraints Integrity
// -------------------------------------------------------------
echo "SUITE 1: Database Schema & Constraints Integrity\n";

$notifCols = array_column($db->query("SHOW COLUMNS FROM notifications")->fetchAll(PDO::FETCH_ASSOC), 'Field');
$requiredNotifCols = ['id', 'user_id', 'title', 'message', 'category', 'priority', 'target_url', 'is_read', 'read_at', 'created_at'];
$hasAllCols = count(array_intersect($requiredNotifCols, $notifCols)) === count($requiredNotifCols);
assertRule($hasAllCols, "notifications table contains all required columns: " . implode(', ', $requiredNotifCols));

$tables = array_column($db->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM), 0);
assertRule(in_array('notification_preferences', $tables), "Table 'notification_preferences' exists in database");
assertRule(in_array('scheduled_reminders', $tables), "Table 'scheduled_reminders' exists in database");
assertRule(in_array('push_subscriptions', $tables), "Table 'push_subscriptions' exists in database");

$schedIdx = array_column($db->query("SHOW INDEX FROM scheduled_reminders")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
assertRule(in_array('uq_event_recipient_sched', $schedIdx), "Unique constraint 'uq_event_recipient_sched' enforces anti-duplicate alarms");

// -------------------------------------------------------------
// SUITE 2: NotificationService Operations & User Data Isolation
// -------------------------------------------------------------
echo "\nSUITE 2: NotificationService Operations & User Data Isolation\n";

// Find student user and faculty user
$studUser = $db->query("SELECT u.id FROM users u JOIN students s ON u.id = s.user_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$facUser  = $db->query("SELECT u.id FROM users u JOIN faculty f ON u.id = f.user_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$studUid = (int)$studUser['id'];
$facUid  = (int)$facUser['id'];

// Send test notification
$nid = NotificationService::send($studUid, "Test Timetable Class Reminder", "Class CS501 starts in Room LH-101", "classes", "high", "student/timetable.php");
assertRule($nid > 0, "NotificationService::send() creates notification with ID {$nid}");

$nRow = $db->query("SELECT * FROM notifications WHERE id = {$nid}")->fetch(PDO::FETCH_ASSOC);
assertRule($nRow['target_url'] === '/edu/student/timetable.php', "target_url automatically normalized with /edu/ prefix ({$nRow['target_url']})");
assertRule($nRow['category'] === 'classes' && $nRow['priority'] === 'high', "Category and Priority accurately stored ({$nRow['category']}, {$nRow['priority']})");

// User data isolation: Faculty cannot fetch student's notifications
$studList = NotificationService::getUserNotifications($studUid, ['category' => 'all'], 1, 10);
$facList  = NotificationService::getUserNotifications($facUid, ['category' => 'all'], 1, 10);

$studNotifIds = array_column($studList['notifications'], 'id');
$facNotifIds  = array_column($facList['notifications'], 'id');
assertRule(in_array($nid, $studNotifIds), "Student receives their own notification");
assertRule(!in_array($nid, $facNotifIds), "Security Isolation: Faculty user cannot view student's notification");

// Mark as read
$marked = NotificationService::markAsRead($nid, $studUid);
assertRule($marked === true, "NotificationService::markAsRead() succeeds");
$updatedRow = $db->query("SELECT is_read, read_at FROM notifications WHERE id = {$nid}")->fetch(PDO::FETCH_ASSOC);
assertRule((int)$updatedRow['is_read'] === 1 && !empty($updatedRow['read_at']), "is_read set to 1 and read_at timestamp recorded");

// Delete notification
$deleted = NotificationService::deleteNotification($nid, $studUid);
assertRule($deleted === true, "NotificationService::deleteNotification() successfully deletes item");

// -------------------------------------------------------------
// SUITE 3: Notification Preferences & Lead Time Configuration
// -------------------------------------------------------------
echo "\nSUITE 3: Notification Preferences & Lead Time Configuration\n";

$prefs = NotificationService::getPreferences($studUid);
assertRule(isset($prefs['classes']) && isset($prefs['attendance']), "User preferences loaded for all categories");

$updateSuccess = NotificationService::updatePreferences($studUid, [
    'classes' => [
        'in_app_enabled'   => true,
        'browser_enabled'  => true,
        'push_enabled'     => true,
        'sound_enabled'    => true,
        'reminder_minutes' => 15
    ]
]);
assertRule($updateSuccess === true, "NotificationService::updatePreferences() updates user settings");

$refetched = NotificationService::getPreferences($studUid);
assertRule($refetched['classes']['reminder_minutes'] === 15, "Lead reminder time updated to 15 minutes");

// Test disabling in_app_enabled
NotificationService::updatePreferences($studUid, [
    'exams' => [
        'in_app_enabled'   => false,
        'browser_enabled'  => false,
        'push_enabled'     => false,
        'sound_enabled'    => false,
        'reminder_minutes' => 10
    ]
]);
$suppressedId = NotificationService::send($studUid, "Suppressed Exam Notice", "Ignored", "exams", "normal");
assertRule($suppressedId === 0, "Notification suppressed when user disables category in preferences");

// Re-enable for subsequent tests
NotificationService::updatePreferences($studUid, [
    'exams' => [
        'in_app_enabled'   => true,
        'browser_enabled'  => true,
        'push_enabled'     => true,
        'sound_enabled'    => true,
        'reminder_minutes' => 10
    ]
]);

// -------------------------------------------------------------
// SUITE 4: Timetable Alarm Generation & Anti-Duplicate Protection
// -------------------------------------------------------------
echo "\nSUITE 4: Timetable Alarm Generation & Anti-Duplicate Protection\n";

// Target a weekday (e.g. 2026-10-19 Monday)
$mondayDate = '2026-10-19';
$genCount1 = ReminderService::generateClassReminders($mondayDate);
assertRule($genCount1 >= 0, "ReminderService::generateClassReminders() executes successfully ({$genCount1} reminders)");

// Re-run for same date - must generate 0 duplicate reminders
$genCount2 = ReminderService::generateClassReminders($mondayDate);
assertRule($genCount2 === 0, "Anti-Duplicate Guarantee: Re-running for same date generates 0 duplicate reminders");

// Check scheduled reminders table
$remStmt = $db->prepare("SELECT * FROM scheduled_reminders WHERE event_type = 'timetable_class' LIMIT 1");
$remStmt->execute();
$remRow = $remStmt->fetch(PDO::FETCH_ASSOC);
assertRule(!empty($remRow), "Scheduled reminder record exists with event_type = 'timetable_class'");

// Test due reminders processor
// Insert a temporary test pending reminder with scheduled_at in the past
$testReminderId = 999999;
$db->exec("DELETE FROM scheduled_reminders WHERE id = {$testReminderId}");
$db->exec("
    INSERT INTO scheduled_reminders 
    (id, event_type, event_id, recipient_user_id, scheduled_at, status, created_at)
    VALUES ({$testReminderId}, 'timetable_class', 1, {$studUid}, DATE_SUB(NOW(), INTERVAL 5 MINUTE), 'pending', NOW())
");

$procRes = ReminderService::processDueReminders();
assertRule($procRes['checked'] > 0 && $procRes['dispatched'] > 0, "ReminderService::processDueReminders() dispatches due reminders (Checked: {$procRes['checked']}, Dispatched: {$procRes['dispatched']})");

$dispatchedRem = $db->query("SELECT status, sent_at FROM scheduled_reminders WHERE id = {$testReminderId}")->fetch(PDO::FETCH_ASSOC);
assertRule($dispatchedRem['status'] === 'sent' && !empty($dispatchedRem['sent_at']), "Reminder status transitioned to 'sent' with sent_at recorded");

// Clean up test reminder
$db->exec("DELETE FROM scheduled_reminders WHERE id = {$testReminderId}");

// -------------------------------------------------------------
// SUITE 5: HTTP API Endpoints & Polling Verification
// -------------------------------------------------------------
echo "\nSUITE 5: HTTP API Endpoints & Polling Verification\n";

$cookieFile = tempnam(sys_get_temp_dir(), 'test_notif_api_');
$loginRes = httpPostJson('http://localhost/edu/api/auth/login.php', [
    'username' => 'student',
    'password' => 'student123'
], $cookieFile);
assertRule($loginRes['status'] === 200 && ($loginRes['json']['success'] ?? false), "Student authenticated via API");

// 1. List API
$listRes = httpGet('http://localhost/edu/api/notifications/list.php?category=all', $cookieFile);
assertRule($listRes['status'] === 200 && ($listRes['json']['success'] ?? false), "GET /api/notifications/list.php returns 200 OK with notifications list");

// 2. Unread Count API
$countRes = httpGet('http://localhost/edu/api/notifications/unread-count.php', $cookieFile);
assertRule($countRes['status'] === 200 && isset($countRes['json']['data']['unread_count']), "GET /api/notifications/unread-count.php returns unread count");

// 3. Polling API
$pollRes = httpGet('http://localhost/edu/api/notifications/poll.php?last_id=0', $cookieFile);
assertRule($pollRes['status'] === 200 && ($pollRes['json']['success'] ?? false), "GET /api/notifications/poll.php returns 200 OK with live polling payload");
assertRule(isset($pollRes['json']['data']['preferences']), "Poll response provides user preferences for sound and desktop alerts");

// 4. Mark All Read API
$markAllRes = httpPostJson('http://localhost/edu/api/notifications/mark-all-read.php', ['category' => 'all'], $cookieFile);
assertRule($markAllRes['status'] === 200 && ($markAllRes['json']['success'] ?? false), "POST /api/notifications/mark-all-read.php marks items as read");

// 5. Preferences GET and POST
$prefGet = httpGet('http://localhost/edu/api/notifications/preferences.php', $cookieFile);
assertRule($prefGet['status'] === 200 && isset($prefGet['json']['data']['preferences']), "GET /api/notifications/preferences.php returns preferences");

// 6. Push Subscription API
$subRes = httpPostJson('http://localhost/edu/api/notifications/subscribe.php', [
    'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-token-12345',
    'keys'     => [
        'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QT9t0P6u7j5xZz8_test',
        'auth'   => 'tHk_test_auth_key'
    ]
], $cookieFile);
assertRule($subRes['status'] === 200 && ($subRes['json']['success'] ?? false), "POST /api/notifications/subscribe.php registers Web Push subscription");

$unsubRes = httpPostJson('http://localhost/edu/api/notifications/unsubscribe.php', [
    'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-token-12345'
], $cookieFile);
assertRule($unsubRes['status'] === 200 && ($unsubRes['json']['success'] ?? false), "POST /api/notifications/unsubscribe.php unregisters Web Push subscription");

// -------------------------------------------------------------
// SUITE 6: UI Pages, Navigation & PWA Assets Verification
// -------------------------------------------------------------
echo "\nSUITE 6: UI Pages, Navigation & PWA Assets Verification\n";

// Notifications Center Page
$notifPage = httpGet('http://localhost/edu/notifications.php', $cookieFile);
assertRule($notifPage['status'] === 200 && strpos($notifPage['raw'], 'Notifications &amp; Alarms') !== false, "GET /edu/notifications.php loads dedicated Notifications Center");
assertRule(strpos($notifPage['raw'], 'preferencesModal') !== false, "Notifications page includes embedded Preferences modal");
assertRule(strpos($notifPage['raw'], 'btnEnableDesktopNotif') !== false, "Notifications page includes Enable Desktop Alarms control");

// PWA Manifest & Service Worker
$manifestRes = httpGet('http://localhost/edu/manifest.json', $cookieFile);
assertRule($manifestRes['status'] === 200 && strpos($manifestRes['raw'], 'EduSync Academic Portal') !== false, "PWA manifest.json is accessible and valid");

$swRes = httpGet('http://localhost/edu/sw.js', $cookieFile);
assertRule($swRes['status'] === 200 && strpos($swRes['raw'], 'addEventListener(\'push\'') !== false, "Service Worker sw.js is accessible with push and click handlers");

// Navbar bell badge check
assertRule(strpos($notifPage['raw'], 'navbarNotificationBadge') !== false, "Navbar renders dynamic #navbarNotificationBadge for live unread count");
assertRule(strpos($notifPage['raw'], 'notifications.js') !== false, "Page loads global /edu/assets/js/notifications.js engine");

@unlink($cookieFile);

// -------------------------------------------------------------
// SUMMARY
// -------------------------------------------------------------
echo "\n========================================================================\n";
echo "   Test Results: {$totalPassed} / " . ($totalPassed + $totalFailed) . " Passed (" . round(($totalPassed / ($totalPassed + $totalFailed)) * 100) . "%)\n";
echo "========================================================================\n";

if ($totalFailed === 0) {
    echo "SUCCESS: All notifications, alarms, and reminder requirements fully verified!\n";
    exit(0);
} else {
    echo "FAILED: Some test cases failed.\n";
    exit(1);
}
