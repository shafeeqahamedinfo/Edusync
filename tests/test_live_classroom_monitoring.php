<?php
/**
 * EduSync Test Suite: Live Classroom Fullscreen Lock, Three-Strike Monitoring,
 * First 3 Entries Without Staff Approval, All Students Logged, and Staff Approval After 3.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/ClassroomService.php';
require_once __DIR__ . '/../services/ClassroomMonitorService.php';

$db = getDBConnection();
$baseUrl = 'http://localhost/edu';

$total = 0;
$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void {
    global $total, $passed, $failed;
    $total++;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$name}" . ($detail ? " | {$detail}" : '') . "\n";
    }
}

function api(string $method, string $path, array $body = [], string $cookie = '', array $headers = []): array {
    global $baseUrl;
    $ch = curl_init($baseUrl . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
    }
    $hdrs = $headers;
    if ($method === 'POST' || $method === 'DELETE' || $method === 'PUT') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $hdrs[] = 'Content-Type: application/json';
    }
    if (!empty($hdrs)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrs);
    }
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $code, 'raw' => $raw, 'json' => json_decode($raw, true) ?: []];
}

echo "========================================================================\n";
echo "  EDUSYNC LIVE CLASSROOM: 3 FREE ENTRIES + STAFF APPROVAL AFTER 3 TESTS \n";
echo "========================================================================\n\n";

// -----------------------------------------------------------------------------
// Phase 1: Schema, Accounts & Live Classroom Launch
// -----------------------------------------------------------------------------
echo "--- Phase 1: Schema, Accounts & Live Classroom Launch ---\n";
foreach (['live_class_entry_requests', 'live_class_participation', 'live_class_violations'] as $tbl) {
    $exists = $db->query("SHOW TABLES LIKE '{$tbl}'")->fetchColumn();
    check("Database table '{$tbl}' exists", !empty($exists));
}

$attCountBefore = (int)$db->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
$marksCountBefore = (int)$db->query("SELECT COUNT(*) FROM internal_marks")->fetchColumn();

$fac1Cookie = tempnam(sys_get_temp_dir(), 'lc_fac1_');
$f1Login = api('POST', '/api/auth/login.php', ['username' => 'faculty', 'password' => 'faculty123'], $fac1Cookie);
check("Faculty 1 (HOD) login succeeds", $f1Login['status'] === 200 && ($f1Login['json']['success'] ?? false));

$fac2Cookie = tempnam(sys_get_temp_dir(), 'lc_fac2_');
$f2Login = api('POST', '/api/auth/login.php', ['username' => 'ada', 'password' => 'faculty123'], $fac2Cookie);
check("Faculty 2 (Assigned Staff) login succeeds", $f2Login['status'] === 200 && ($f2Login['json']['success'] ?? false));

$startRes = ClassroomService::startSession(2, null, null, 2, 1, 1, null);
$sessionId = (int)$startRes['session_id'];
$pinCode = $startRes['session_code'];
check("Live classroom launched by Staff (ID 2) with 6-digit PIN ({$pinCode})", strlen($pinCode) === 6 && $sessionId > 0);

// -----------------------------------------------------------------------------
// Phase 2: First 3 Entries Without Staff Approval + All Students Logged
// -----------------------------------------------------------------------------
echo "\n--- Phase 2: First 3 Entries Without Approval & Full Staff Log ---\n";
$stud1Cookie = tempnam(sys_get_temp_dir(), 'lc_st1_');
$s1Login = api('POST', '/api/auth/login.php', ['username' => 'student', 'password' => 'student123'], $stud1Cookie);
$s1Csrf = $s1Login['json']['data']['csrf_token'] ?? '';
check("Student 1 login succeeds", $s1Login['status'] === 200 && $s1Csrf !== '');

// Create temp Section 2 student (unauthorized section)
$tmpPassHash = password_hash('testpass123', PASSWORD_BCRYPT);
$db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES ('tmp_sec2_stud', 'tmpsec2@edusync.edu', ?, 3, 'Student', 'active')")->execute([$tmpPassHash]);
$tmpSec2UserId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO students (user_id, register_number, name, email, department_id, section_id, academic_year_id, semester_id, status) VALUES (?, 'TMPSEC2001', 'Tmp Sec2 Student', 'tmpsec2@edusync.edu', 1, 2, 2, 5, 'active')")->execute([$tmpSec2UserId]);

$studBCookie = tempnam(sys_get_temp_dir(), 'lc_stb_');
api('POST', '/api/auth/login.php', ['username' => 'tmp_sec2_stud', 'password' => 'testpass123'], $studBCookie);
$sbVal = api('POST', '/api/classroom/validate-pin.php', ['code' => $pinCode], $studBCookie);
check("Unauthorized section student rejected during PIN validation (403)", $sbVal['status'] === 403);

// URL bypass before joining still redirects to join confirmation page
$preUrl = api('GET', "/student/classroom.php?session_id={$sessionId}", [], $stud1Cookie);
check("Direct URL before PIN confirmation redirects to join-classroom.php (302)", $preUrl['status'] === 302);

// Student 1 enters immediately WITHOUT staff approval (Entry #1)
$joinRes = api('POST', '/api/classroom/join.php', [
    'code' => $pinCode, 'device_type' => 'Desktop', 'browser_name' => 'Chrome',
    'fullscreen_supported' => true, 'fullscreen_active' => true
], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
$partId = (int)($joinRes['json']['data']['participation_id'] ?? 0);
$partUid = $joinRes['json']['data']['participation_uid'] ?? '';
check("Student 1 enters Entry #1 immediately without staff approval (Period 1)",
    $joinRes['status'] === 200 && $partId > 0 && ($joinRes['json']['data']['period_number'] ?? 0) === 1);

// Student 2 (iPhone Safari without fullscreen support) tests 3 direct entries -> 4th blocked awaiting staff approval!
$stud2Cookie = tempnam(sys_get_temp_dir(), 'lc_st2_');
$s2Login = api('POST', '/api/auth/login.php', ['username' => 'REG2026002', 'password' => 'student123'], $stud2Cookie);
$s2Csrf = $s2Login['json']['data']['csrf_token'] ?? '';

$s2E1 = api('POST', '/api/classroom/join.php', ['code' => $pinCode, 'device_type' => 'iPhone', 'browser_name' => 'Safari', 'fullscreen_supported' => false], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
api('POST', '/api/classroom/leave.php', ['session_id' => $sessionId], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
$s2E2 = api('POST', '/api/classroom/join.php', ['code' => $pinCode, 'device_type' => 'iPhone', 'browser_name' => 'Safari', 'fullscreen_supported' => false], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
api('POST', '/api/classroom/leave.php', ['session_id' => $sessionId], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
$s2E3 = api('POST', '/api/classroom/join.php', ['code' => $pinCode, 'device_type' => 'iPhone', 'browser_name' => 'Safari', 'fullscreen_supported' => false], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
api('POST', '/api/classroom/leave.php', ['session_id' => $sessionId], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
$s2E4Blocked = api('POST', '/api/classroom/join.php', ['code' => $pinCode, 'device_type' => 'iPhone', 'browser_name' => 'Safari', 'fullscreen_supported' => false], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
check("First 3 entries succeed without staff approval; 4th entry blocked pending staff approval (403)",
    $s2E1['status'] === 200 && ($s2E1['json']['data']['period_number'] ?? 0) === 1
    && $s2E2['status'] === 200 && ($s2E2['json']['data']['period_number'] ?? 0) === 2
    && $s2E3['status'] === 200 && ($s2E3['json']['data']['period_number'] ?? 0) === 3
    && $s2E4Blocked['status'] === 403);

// Student 2 requests re-entry after 3 entries & Staff rejects -> stays BLOCKED (403)
$s2ReReq = api('POST', '/api/classroom/request-reentry.php', ['session_id' => $sessionId], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
$s2ReReqId = (int)($s2ReReq['json']['data']['request_id'] ?? 0);
$fac2Rej = api('POST', '/api/classroom/reject-request.php', ['request_id' => $s2ReReqId, 'reason' => 'Exceeded 3 entries'], $fac2Cookie);
$s2BlockedAfterRej = api('POST', '/api/classroom/join.php', ['code' => $pinCode], $stud2Cookie, ["X-CSRF-Token: {$s2Csrf}"]);
check("Rejected re-entry after 3 entries blocks Student 2 from re-entering (403)",
    $s2ReReq['status'] === 200 && $fac2Rej['status'] === 200 && $s2BlockedAfterRej['status'] === 403);

// Student 3 (Android Chrome) enters directly without staff approval
$stud3Cookie = tempnam(sys_get_temp_dir(), 'lc_st3_');
$s3Login = api('POST', '/api/auth/login.php', ['username' => 'REG2026003', 'password' => 'student123'], $stud3Cookie);
$s3Csrf = $s3Login['json']['data']['csrf_token'] ?? '';
$s3Join = api('POST', '/api/classroom/join.php', ['code' => $pinCode, 'device_type' => 'Android Phone', 'browser_name' => 'Chrome', 'fullscreen_supported' => true, 'fullscreen_active' => true], $stud3Cookie, ["X-CSRF-Token: {$s3Csrf}"]);
check("Android Chrome student enters directly without approval", $s3Join['status'] === 200);

// Confirm ALL 3 students appear immediately in Staff Log
$logMon = api('GET', "/api/classroom/monitoring.php?session_id={$sessionId}", [], $fac2Cookie);
$loggedStuIds = array_unique(array_map(fn($r) => (int)$r['student_id'], $logMon['json']['data']['records'] ?? []));
check("All entered students immediately visible in Staff Live Classroom Log",
    $logMon['status'] === 200 && in_array(1, $loggedStuIds, true) && in_array(2, $loggedStuIds, true) && in_array(3, $loggedStuIds, true));

// -----------------------------------------------------------------------------
// Phase 3: Exit Timestamp Tracking, Dedup & 3rd-Strike REENTRY_APPROVAL_REQUIRED
// -----------------------------------------------------------------------------
echo "\n--- Phase 3: Violations, Exit Timestamps, Notifications & 3rd-Strike Lock ---\n";

$noCsrfRes = api('POST', '/api/classroom/violation.php', [
    'session_id' => $sessionId, 'participation_id' => $partId, 'violation_type' => 'FULLSCREEN_EXIT', 'event_id' => 'evt_csrf_fail'
], $stud1Cookie);
check("CSRF protection rejects violation POST without valid token (403)", $noCsrfRes['status'] === 403);

$evt1 = 'evt_s1_' . uniqid();
$v1 = api('POST', '/api/classroom/violation.php', [
    'session_id' => $sessionId, 'participation_id' => $partId, 'violation_type' => 'FULLSCREEN_EXIT',
    'event_id' => $evt1, 'device_type' => 'Desktop', 'browser_name' => 'Chrome'
], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
check("Strike 1 recorded (Warning 1/3) with first_exit_time",
    $v1['status'] === 200 && ($v1['json']['data']['violation_count'] ?? 0) === 1 && !empty($v1['json']['data']['first_exit_time']));

// Duplicate event_id + 3s burst window
$v1Dup = api('POST', '/api/classroom/violation.php', [
    'session_id' => $sessionId, 'participation_id' => $partId, 'violation_type' => 'FULLSCREEN_EXIT',
    'event_id' => $evt1, 'device_type' => 'Desktop', 'browser_name' => 'Chrome'
], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
$v1Burst = api('POST', '/api/classroom/violation.php', [
    'session_id' => $sessionId, 'participation_id' => $partId, 'violation_type' => 'WINDOW_BLUR',
    'event_id' => 'evt_burst_' . uniqid(), 'device_type' => 'Desktop', 'browser_name' => 'Chrome'
], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
check("Duplicate event_id & 3s burst events deduplicated (count stays 1)",
    ($v1Dup['json']['data']['deduplicated'] ?? false) === true && ($v1Burst['json']['data']['deduplicated'] ?? false) === true && ($v1Burst['json']['data']['violation_count'] ?? 0) === 1);

sleep(4);

$fac2UserId = (int)$db->query("SELECT user_id FROM faculty WHERE id = 2")->fetchColumn();
$notifsBeforeS2 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$fac2UserId}")->fetchColumn();

$v2 = api('POST', '/api/classroom/violation.php', [
    'session_id' => $sessionId, 'participation_id' => $partId, 'violation_type' => 'TAB_SWITCH',
    'event_id' => 'evt_s2_' . uniqid(), 'device_type' => 'Desktop', 'browser_name' => 'Chrome'
], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
$notifsAfterS2 = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$fac2UserId}")->fetchColumn();
check("Strike 2 recorded with second_exit_time and triggers staff notification",
    $v2['status'] === 200 && ($v2['json']['data']['violation_count'] ?? 0) === 2 && !empty($v2['json']['data']['second_exit_time']) && $notifsAfterS2 > $notifsBeforeS2);

$restRes = api('POST', '/api/classroom/restore.php', ['session_id' => $sessionId, 'device_type' => 'Desktop', 'browser_name' => 'Chrome'], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
check("Session restore preserves participation_uid & violation_count=2",
    $restRes['status'] === 200 && ($restRes['json']['data']['participation_uid'] ?? '') === $partUid && ($restRes['json']['data']['violation_count'] ?? 0) === 2);

sleep(4);

// Strike 3 -> REENTRY_APPROVAL_REQUIRED
$v3 = api('POST', '/api/classroom/violation.php', [
    'session_id' => $sessionId, 'participation_id' => $partId, 'violation_type' => 'FULLSCREEN_EXIT',
    'event_id' => 'evt_s3_' . uniqid(), 'device_type' => 'Desktop', 'browser_name' => 'Chrome'
], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
check("Strike 3 sets REENTRY_APPROVAL_REQUIRED with third_exit_time",
    $v3['status'] === 200
    && ($v3['json']['data']['violation_count'] ?? 0) === 3
    && ($v3['json']['data']['requires_reentry'] ?? false) === true
    && ($v3['json']['data']['participation_status'] ?? '') === 'REENTRY_APPROVAL_REQUIRED'
    && !empty($v3['json']['data']['third_exit_time'])
    && str_contains($v3['json']['data']['warning_message'] ?? '', 'Warning 3/3'));

// Blocked from ALL APIs + shown Re-entry Request Screen on classroom.php
$presBlocked = api('GET', "/api/classroom/presentation.php?session_id={$sessionId}", [], $stud1Cookie);
$posBlocked = api('GET', "/api/classroom/position.php?session_id={$sessionId}", [], $stud1Cookie);
$evBlocked = api('GET', "/api/classroom/events.php?session_id={$sessionId}&last_event_id=0", [], $stud1Cookie);
$joinBlocked = api('POST', '/api/classroom/join.php', ['code' => $pinCode], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
$presJoinBlocked = api('POST', '/api/presentation/join-session.php', ['code' => $pinCode], $stud1Cookie);
$reentryPage = api('GET', "/student/classroom.php?session_id={$sessionId}", [], $stud1Cookie);
check("Blocked student denied APIs & direct join (403) and shown Re-entry Request Screen on classroom.php",
    $presBlocked['status'] === 403 && $posBlocked['status'] === 403 && $evBlocked['status'] === 403
    && $joinBlocked['status'] === 403 && $presJoinBlocked['status'] === 403
    && $reentryPage['status'] === 200 && str_contains($reentryPage['raw'], 'classroom-reentry-view') && !str_contains($reentryPage['raw'], 'student-theatre-container'));

// -----------------------------------------------------------------------------
// Phase 4: Re-entry Request, Configurable Policy, Staff Approval & Period #2
// -----------------------------------------------------------------------------
echo "\n--- Phase 4: Re-entry Request, Staff Approval, Preserved History & Custom Limit ---\n";

$polRes = api('POST', '/api/classroom/reentry-policy.php', [
    'session_id' => $sessionId, 'reentry_max_violations' => 2, 'allow_student_reentry' => true
], $fac2Cookie);
check("Staff configures post-reentry max violations policy (2 strikes)",
    $polRes['status'] === 200 && ($polRes['json']['data']['reentry_max_violations'] ?? 0) === 2);

$re1 = api('POST', '/api/classroom/request-reentry.php', ['session_id' => $sessionId], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
$re1Id = (int)($re1['json']['data']['request_id'] ?? 0);
$re1Dup = api('POST', '/api/classroom/request-reentry.php', ['session_id' => $sessionId], $stud1Cookie, ["X-CSRF-Token: {$s1Csrf}"]);
check("Student 1 submits REENTRY request (PENDING) & duplicate prevented",
    $re1['status'] === 200 && $re1Id > 0 && ($re1['json']['data']['request_status'] ?? '') === 'PENDING' && ($re1Dup['json']['data']['duplicate_prevented'] ?? false) === true);

$stuSelfApp = api('POST', '/api/classroom/approve-request.php', ['request_id' => $re1Id], $stud1Cookie);
$hodReApp = api('POST', '/api/classroom/approve-request.php', ['request_id' => $re1Id], $fac1Cookie);
check("Student self-approval and non-assigned HOD approval blocked (403)",
    $stuSelfApp['status'] === 403 && $hodReApp['status'] === 403);

$fac2ReApp = api('POST', '/api/classroom/approve-request.php', ['request_id' => $re1Id], $fac2Cookie);
$part2Id = (int)($fac2ReApp['json']['data']['participation_id'] ?? 0);
check("Assigned staff approves REENTRY and starts Period #2 (preserving Period #1 & history)",
    $fac2ReApp['status'] === 200 && $part2Id > $partId && ($fac2ReApp['json']['data']['period_number'] ?? 0) === 2);

$presRestored = api('GET', "/api/classroom/presentation.php?session_id={$sessionId}", [], $stud1Cookie);
$vHist = api('GET', "/api/classroom/violations.php?session_id={$sessionId}", [], $stud1Cookie);
check("Re-approved student regains presentation access with 3 prior violations preserved & limit=2",
    $presRestored['status'] === 200
    && ($vHist['json']['data']['max_violations'] ?? 0) === 2
    && ($vHist['json']['data']['total_violations_session'] ?? 0) === 3
    && count($vHist['json']['data']['violations'] ?? []) === 3);

$attCountAfter = (int)$db->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
$marksCountAfter = (int)$db->query("SELECT COUNT(*) FROM internal_marks")->fetchColumn();
check("Side-effect isolation: Attendance and internal marks tables completely unmodified",
    $attCountAfter === $attCountBefore && $marksCountAfter === $marksCountBefore);

// -----------------------------------------------------------------------------
// Phase 5: Staff Approval Dashboard, HOD Audit Scope & UI Checks
// -----------------------------------------------------------------------------
echo "\n--- Phase 5: Staff & HOD Dashboards and UI Verification ---\n";

$fac2Mon = api('GET', "/api/classroom/monitoring.php?session_id={$sessionId}", [], $fac2Cookie);
$hodMon = api('GET', '/api/classroom/monitoring.php', [], $fac1Cookie);
$delMon = api('DELETE', "/api/classroom/monitoring.php?session_id={$sessionId}", [], $fac2Cookie);
$delViol = api('DELETE', "/api/classroom/violations.php?session_id={$sessionId}", [], $fac2Cookie);

$hasP1 = false;
$hasP2 = false;
foreach (($fac2Mon['json']['data']['records'] ?? []) as $rec) {
    if ((int)$rec['participation_id'] === $partId) $hasP1 = true;
    if ((int)$rec['participation_id'] === $part2Id && !empty($rec['approved_by_name'])) $hasP2 = true;
}
check("Staff log displays both Period 1 (exit times) and staff-approved Period 2", $fac2Mon['status'] === 200 && $hasP1 && $hasP2);
check("Violation & monitoring audit endpoints remain immutable (405 DELETE)", $delMon['status'] === 405 && $delViol['status'] === 405);
check("HOD monitors all requests & participation records institution-wide",
    $hodMon['status'] === 200 && ($hodMon['json']['data']['is_hod'] ?? false) === true && !empty($hodMon['json']['data']['entry_requests']));

$joinPage = api('GET', '/student/join-classroom.php', [], $stud3Cookie);
$clsPage = api('GET', "/student/classroom.php?session_id={$sessionId}", [], $stud3Cookie);
$facDash = api('GET', '/faculty/dashboard.php', [], $fac2Cookie);
$facStart = api('GET', "/faculty/start-classroom.php?session_id={$sessionId}", [], $fac2Cookie);
$adminCookie = tempnam(sys_get_temp_dir(), 'lc_adm_');
api('POST', '/api/auth/login.php', ['username' => 'admin', 'password' => 'admin123'], $adminCookie);
$adminPres = api('GET', '/admin/presentations.php', [], $adminCookie);

check("student/join-classroom.php renders first-3-entry confirmation modal",
    $joinPage['status'] === 200 && str_contains($joinPage['raw'], 'classroomConfirmModal') && str_contains($joinPage['raw'], 'First 3 Entries'));
check("student/classroom.php renders active classroom with dynamic violation counter",
    $clsPage['status'] === 200 && str_contains($clsPage['raw'], 'student-violation-badge') && str_contains($clsPage['raw'], 'classroomWarningModal'));
check("faculty/dashboard.php renders All Students Log & Re-entry Approval Queue",
    $facDash['status'] === 200 && str_contains($facDash['raw'], 'liveClassroomMonitoringBody') && str_contains($facDash['raw'], 'liveClassroomRequestsBody'));
check("faculty/start-classroom.php renders live Entry & Re-entry Queue & Re-entry policy controls",
    $facStart['status'] === 200 && str_contains($facStart['raw'], 'live-entry-approvals-list') && str_contains($facStart['raw'], 'reentry-max-violations-select'));
check("admin/presentations.php renders HOD exit monitoring & period columns",
    $adminPres['status'] === 200 && str_contains($adminPres['raw'], 'adminMonitoringBody'));

// Cleanup test session & temporary users
ClassroomService::endSession($sessionId, 2);
$db->prepare("DELETE FROM presentation_sessions WHERE id = ?")->execute([$sessionId]);
$db->prepare("DELETE FROM students WHERE user_id = ?")->execute([$tmpSec2UserId]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$tmpSec2UserId]);

@unlink($fac1Cookie);
@unlink($fac2Cookie);
@unlink($stud1Cookie);
@unlink($stud2Cookie);
@unlink($stud3Cookie);
@unlink($studBCookie);
@unlink($adminCookie);

echo "\n========================================================================\n";
echo "  TEST SUMMARY: {$passed} / {$total} Passed ({$failed} Failed)\n";
echo "========================================================================\n";
exit($failed === 0 ? 0 : 1);
