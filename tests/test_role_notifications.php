<?php
/**
 * Test Suite: EduSync Role-Based Individual Notification Pages
 * Verifies strict data isolation, role-specific endpoints, announcement broadcasting, and UI pages.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/NotificationService.php';

$totalPassed = 0;
$totalFailed = 0;

function assertTest(bool $condition, string $message): void {
    global $totalPassed, $totalFailed;
    if ($condition) {
        echo "  [PASS] {$message}\n";
        $totalPassed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $totalFailed++;
    }
}

function httpReq(string $method, string $url, array $data = [], ?string $cookieFile = null): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
    } else {
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
    }
    if ($cookieFile) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headers = curl_getinfo($ch);
    $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return [
        'status'       => $status,
        'redirect_url' => $redirectUrl,
        'json'         => json_decode($raw, true) ?: [],
        'raw'          => $raw
    ];
}

echo "========================================================================\n";
echo "   EduSync Role-Based Notification Pages Verification Suite\n";
echo "========================================================================\n\n";

$db = getDBConnection();

// Create session cookies
$adminCookie = tempnam(sys_get_temp_dir(), 'test_adm_');
$facCookie   = tempnam(sys_get_temp_dir(), 'test_fac_');
$studCookie  = tempnam(sys_get_temp_dir(), 'test_stu_');

// 1. Authenticate users
echo "1. AUTHENTICATION & LOGIN SETUP\n";
$admLog = httpReq('POST', 'http://localhost/edu/api/auth/login.php', ['username' => 'admin', 'password' => 'admin123'], $adminCookie);
assertTest($admLog['status'] === 200 && ($admLog['json']['success'] ?? false), "Admin logged in successfully");

$facLog = httpReq('POST', 'http://localhost/edu/api/auth/login.php', ['username' => 'faculty', 'password' => 'faculty123'], $facCookie);
assertTest($facLog['status'] === 200 && ($facLog['json']['success'] ?? false), "Faculty logged in successfully");

$stuLog = httpReq('POST', 'http://localhost/edu/api/auth/login.php', ['username' => 'student', 'password' => 'student123'], $studCookie);
assertTest($stuLog['status'] === 200 && ($stuLog['json']['success'] ?? false), "Student logged in successfully");

$adminUid = 1;
$facUid = 2;
$studUid = 5;

// Clean notifications test items
$db->exec("DELETE FROM notifications WHERE title LIKE '%TestRole%'");

// 2. Student Notification API & Isolation
echo "\n2. STUDENT NOTIFICATIONS API & ISOLATION\n";

// Insert test notification for student and faculty
$stuNotifId = NotificationService::send($studUid, "TestRole Student Alert", "Assignments deadline tomorrow", "assignments", "high", "/edu/student/assignments.php");
$facNotifId = NotificationService::send($facUid, "TestRole Faculty Class", "Class rescheduled to Room 204", "timetable", "normal", "/edu/faculty/timetable.php");

// Student fetches their notifications
$stuRes = httpReq('GET', 'http://localhost/edu/api/student/notifications.php?category=all', [], $studCookie);
assertTest($stuRes['status'] === 200 && ($stuRes['json']['success'] ?? false), "GET /api/student/notifications.php returns 200 OK for Student");

$stuItems = $stuRes['json']['data']['notifications'] ?? [];
$stuNotifIds = array_column($stuItems, 'id');
assertTest(in_array($stuNotifId, $stuNotifIds), "Student can see their own notification #{$stuNotifId}");
assertTest(!in_array($facNotifId, $stuNotifIds), "Student CANNOT see Faculty's notification #{$facNotifId} (Strict User Isolation)");

// Faculty trying to access Student API is blocked
$facOnStuApi = httpReq('GET', 'http://localhost/edu/api/student/notifications.php', [], $facCookie);
assertTest($facOnStuApi['status'] === 403, "Faculty access to /api/student/notifications.php returns 403 Forbidden");

// Student trying to mark read Faculty's notification is denied
$crossMark = httpReq('POST', 'http://localhost/edu/api/notifications/mark-read.php', ['id' => $facNotifId], $studCookie);
assertTest($crossMark['status'] === 404 || $crossMark['status'] === 403, "Student cannot mark another user's notification as read");

// 3. Staff Notification API & Schedule Reminders
echo "\n3. STAFF NOTIFICATIONS API & SCHEDULE REMINDERS\n";

$facRes = httpReq('GET', 'http://localhost/edu/api/staff/notifications.php?category=all', [], $facCookie);
assertTest($facRes['status'] === 200 && ($facRes['json']['success'] ?? false), "GET /api/staff/notifications.php returns 200 OK for Faculty");

$facItems = $facRes['json']['data']['notifications'] ?? [];
$facItemsIds = array_column($facItems, 'id');
assertTest(in_array($facNotifId, $facItemsIds), "Staff can see their own notification #{$facNotifId}");
assertTest(!in_array($stuNotifId, $facItemsIds), "Staff CANNOT see Student's private notification #{$stuNotifId}");

// Alias API check
$facAliasRes = httpReq('GET', 'http://localhost/edu/api/faculty/notifications.php?category=all', [], $facCookie);
assertTest($facAliasRes['status'] === 200 && ($facAliasRes['json']['success'] ?? false), "GET /api/faculty/notifications.php (alias) returns 200 OK");

// Student blocked from Staff API
$stuOnStaffApi = httpReq('GET', 'http://localhost/edu/api/staff/notifications.php', [], $studCookie);
assertTest($stuOnStaffApi['status'] === 403, "Student access to /api/staff/notifications.php returns 403 Forbidden");

// Upcoming schedule returned for staff
assertTest(isset($facRes['json']['data']['upcoming_schedule']), "Staff API provides today's upcoming schedule & attendance reminders");

// 4. Admin Notification API & Pending Actions Summary
echo "\n4. ADMIN NOTIFICATIONS API & PENDING ACTIONS\n";

$admRes = httpReq('GET', 'http://localhost/edu/api/admin/notifications.php?category=all', [], $adminCookie);
assertTest($admRes['status'] === 200 && ($admRes['json']['success'] ?? false), "GET /api/admin/notifications.php returns 200 OK for Admin");

$pendingActions = $admRes['json']['data']['pending_actions'] ?? [];
assertTest(isset($pendingActions['pending_bookings']), "Admin API returns pending classroom bookings summary");
assertTest(isset($pendingActions['attendance_alerts']), "Admin API returns attendance monitoring compliance summary");

// Student & Faculty blocked from Admin API
$stuOnAdmApi = httpReq('GET', 'http://localhost/edu/api/admin/notifications.php', [], $studCookie);
assertTest($stuOnAdmApi['status'] === 403, "Student access to /api/admin/notifications.php returns 403 Forbidden");

$facOnAdmApi = httpReq('GET', 'http://localhost/edu/api/admin/notifications.php', [], $facCookie);
assertTest($facOnAdmApi['status'] === 403, "Faculty access to /api/admin/notifications.php returns 403 Forbidden");

// 5. Admin Announcement Broadcast & Audit Trail
echo "\n5. ADMIN ANNOUNCEMENT BROADCAST & AUDIT TRAIL\n";

// Non-admin attempting to create announcement
$nonAdmAnnounce = httpReq('POST', 'http://localhost/edu/api/admin/announcements/create.php', [
    'title' => 'Hacked announcement',
    'message' => 'Unauthorized broadcast'
], $studCookie);
assertTest($nonAdmAnnounce['status'] === 403, "Student blocked from creating announcements (403 Forbidden)");

// Large group requires confirmation
$unconfirmedAnnounce = httpReq('POST', 'http://localhost/edu/api/admin/announcements/create.php', [
    'title' => 'TestRole Institution Alert',
    'message' => 'Campus closed for annual sports day',
    'target_audience' => 'all',
    'confirmed' => false
], $adminCookie);
assertTest($unconfirmedAnnounce['status'] === 422 && ($unconfirmedAnnounce['json']['data']['requires_confirmation'] ?? false), "Broadcasting to large group ('all') requires confirmation first");

// Admin confirms announcement
$confirmedAnnounce = httpReq('POST', 'http://localhost/edu/api/admin/announcements/create.php', [
    'title' => 'TestRole Institution Alert',
    'message' => 'Campus closed for annual sports day',
    'target_audience' => 'all',
    'priority' => 'urgent',
    'category' => 'announcements',
    'target_url' => '/edu/student/timetable.php',
    'confirmed' => true
], $adminCookie);
assertTest($confirmedAnnounce['status'] === 200 && ($confirmedAnnounce['json']['success'] ?? false), "Admin can dispatch confirmed announcement to all recipients");
$announceId = $confirmedAnnounce['json']['data']['id'] ?? 0;
assertTest($announceId > 0, "Announcement ID {$announceId} generated and stored");

// Verify audit log record
$auditCheck = $db->query("SELECT * FROM audit_logs WHERE action = 'CREATE_ANNOUNCEMENT' AND entity_id = {$announceId}")->fetch(PDO::FETCH_ASSOC);
assertTest($auditCheck !== false, "Audit trail logged for announcement #{$announceId}");

// Verify student received the announcement notification
$stuAfterAnnounce = httpReq('GET', 'http://localhost/edu/api/student/notifications.php?category=announcements', [], $studCookie);
$stuAnnounceList = $stuAfterAnnounce['json']['data']['notifications'] ?? [];
$foundAnnounce = false;
foreach ($stuAnnounceList as $item) {
    if (strpos($item['title'], 'TestRole Institution Alert') !== false) {
        $foundAnnounce = true;
        break;
    }
}
assertTest($foundAnnounce, "Student received the broadcast announcement in real-time");

// 6. Navigation Pages & Legacy Redirects
echo "\n6. NAVIGATION PAGES & LEGACY REDIRECTS\n";

// Student loads student/notifications.php
$stuPage = httpReq('GET', 'http://localhost/edu/student/notifications.php', [], $studCookie);
assertTest($stuPage['status'] === 200 && strpos($stuPage['raw'], 'Student Notifications') !== false, "GET /student/notifications.php loads Student Notification Center");

// Staff loads staff/notifications.php
$staffPage = httpReq('GET', 'http://localhost/edu/staff/notifications.php', [], $facCookie);
assertTest($staffPage['status'] === 200 && strpos($staffPage['raw'], 'Staff Notifications') !== false, "GET /staff/notifications.php loads Staff Notification Center");

// Faculty alias loads
$facAliasPage = httpReq('GET', 'http://localhost/edu/faculty/notifications.php', [], $facCookie);
assertTest($facAliasPage['status'] === 200 && strpos($facAliasPage['raw'], 'Staff Notifications') !== false, "GET /faculty/notifications.php loads Staff Notification Center");

// Admin loads admin/notifications.php
$admPage = httpReq('GET', 'http://localhost/edu/admin/notifications.php', [], $adminCookie);
assertTest($admPage['status'] === 200 && strpos($admPage['raw'], 'Admin Notification Center') !== false, "GET /admin/notifications.php loads Admin Notification Center");
assertTest(strpos($admPage['raw'], 'Send Announcement') !== false, "Admin page includes 'Send Announcement' broadcast trigger");

// Legacy redirect for student: GET /notifications.php -> 302 to /student/notifications.php
$legacyStu = httpReq('GET', 'http://localhost/edu/notifications.php', [], $studCookie);
assertTest($legacyStu['status'] === 302 && strpos($legacyStu['redirect_url'], 'student/notifications.php') !== false, "GET /notifications.php redirects Student to /student/notifications.php");

// Legacy redirect for faculty: GET /notifications.php -> 302 to /staff/notifications.php
$legacyFac = httpReq('GET', 'http://localhost/edu/notifications.php', [], $facCookie);
assertTest($legacyFac['status'] === 302 && strpos($legacyFac['redirect_url'], 'staff/notifications.php') !== false, "GET /notifications.php redirects Faculty to /staff/notifications.php");

// Legacy redirect for admin: GET /notifications.php -> 302 to /admin/notifications.php
$legacyAdm = httpReq('GET', 'http://localhost/edu/notifications.php', [], $adminCookie);
assertTest($legacyAdm['status'] === 302 && strpos($legacyAdm['redirect_url'], 'admin/notifications.php') !== false, "GET /notifications.php redirects Admin to /admin/notifications.php");

// 7. Cleanup
$db->exec("DELETE FROM notifications WHERE title LIKE '%TestRole%'");
$db->exec("DELETE FROM announcements WHERE title LIKE '%TestRole%'");
@unlink($adminCookie);
@unlink($facCookie);
@unlink($studCookie);

echo "\n========================================================================\n";
echo "   Verification Results: {$totalPassed} PASSED, {$totalFailed} FAILED\n";
echo "========================================================================\n";

if ($totalFailed > 0) {
    exit(1);
}
