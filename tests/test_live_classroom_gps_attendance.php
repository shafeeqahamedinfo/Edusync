<?php
/**
 * EduSync Test Suite: Automated Live Classroom Attendance with GPS Verification
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/LiveClassroomAttendanceService.php';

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
echo "  EDUSYNC LIVE CLASSROOM AUTOMATED GPS ATTENDANCE VERIFICATION SUITE   \n";
echo "========================================================================\n\n";

// 1. Login Faculty 1 (HOD), Faculty 2 (Assigned Staff), Students 1..3 + Temp Short-Duration Student
$fac1Cookie = tempnam(sys_get_temp_dir(), 'ga_f1_');
$fac2Cookie = tempnam(sys_get_temp_dir(), 'ga_f2_');
api('POST', '/api/auth/login.php', ['username' => 'faculty', 'password' => 'faculty123'], $fac1Cookie);
api('POST', '/api/auth/login.php', ['username' => 'ada', 'password' => 'faculty123'], $fac2Cookie);

$db->exec("DELETE FROM students WHERE register_number = 'TMPGPS001'");
$db->exec("DELETE FROM users WHERE username = 'tmp_gps_short'");
$tmpPass = password_hash('testpass123', PASSWORD_BCRYPT);
$db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES ('tmp_gps_short', 'tmpgps@edusync.edu', ?, 3, 'Student', 'active')")->execute([$tmpPass]);
$tmpUserId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO students (user_id, register_number, name, email, department_id, section_id, academic_year_id, semester_id, status) VALUES (?, 'TMPGPS001', 'Tmp Short Student', 'tmpgps@edusync.edu', 1, 1, 2, 5, 'active')")->execute([$tmpUserId]);
$tmpStuId = (int)$db->lastInsertId();

// 2. Staff starts live classroom with registered classroom 1 (LH-101: 12.97159870, 77.59456270, 50m)
$startTime = date('H:i', strtotime('-60 minutes'));
$endTime   = date('H:i');
$startRes = api('POST', '/api/classroom/start.php', [
    'subject_id'        => 2,
    'section_id'        => 1,
    'classroom_id'      => 1,
    'class_date'        => date('Y-m-d'),
    'start_time'        => $startTime,
    'expected_end_time' => $endTime,
], $fac2Cookie);

$sessionId = (int)($startRes['json']['data']['session_id'] ?? 0);
$pinCode   = $startRes['json']['data']['session_code'] ?? '';
$lcs       = $startRes['json']['data']['live_class_session'] ?? [];
check("Staff launches live classroom with registered classroom GPS & LIVE status",
    $startRes['status'] === 200 && $sessionId > 0 && ($lcs['session_status'] ?? '') === 'LIVE' && (float)($lcs['latitude'] ?? 0) > 12.0 && (int)($lcs['allowed_radius'] ?? 0) === 50);

// 3. Students join (first 3 entries allowed) and perform GPS verification
$s1C = tempnam(sys_get_temp_dir(), 'ga_s1_');
$s1L = api('POST', '/api/auth/login.php', ['username' => 'student', 'password' => 'student123'], $s1C);
$s1Csrf = $s1L['json']['data']['csrf_token'] ?? '';
api('POST', '/api/classroom/join.php', ['code' => $pinCode], $s1C, ["X-CSRF-Token: {$s1Csrf}"]);

$s2C = tempnam(sys_get_temp_dir(), 'ga_s2_');
$s2L = api('POST', '/api/auth/login.php', ['username' => 'REG2026002', 'password' => 'student123'], $s2C);
$s2Csrf = $s2L['json']['data']['csrf_token'] ?? '';
api('POST', '/api/classroom/join.php', ['code' => $pinCode], $s2C, ["X-CSRF-Token: {$s2Csrf}"]);

$s3C = tempnam(sys_get_temp_dir(), 'ga_s3_');
$s3L = api('POST', '/api/auth/login.php', ['username' => 'REG2026003', 'password' => 'student123'], $s3C);
$s3Csrf = $s3L['json']['data']['csrf_token'] ?? '';
api('POST', '/api/classroom/join.php', ['code' => $pinCode], $s3C, ["X-CSRF-Token: {$s3Csrf}"]);

$s4C = tempnam(sys_get_temp_dir(), 'ga_s4_');
$s4L = api('POST', '/api/auth/login.php', ['username' => 'tmp_gps_short', 'password' => 'testpass123'], $s4C);
$s4Csrf = $s4L['json']['data']['csrf_token'] ?? '';
api('POST', '/api/classroom/join.php', ['code' => $pinCode], $s4C, ["X-CSRF-Token: {$s4Csrf}"]);

// Student 1: Valid GPS inside 50m radius -> LOCATION_VERIFIED (and NO attendance row yet!)
$g1 = api('POST', '/api/classroom/verify-location.php', [
    'session_id' => $sessionId, 'check_type' => 'INITIAL', 'permission_status' => 'GRANTED',
    'latitude' => 12.971605, 'longitude' => 77.594570, 'accuracy' => 15
], $s1C, ["X-CSRF-Token: {$s1Csrf}"]);
$attBeforeEnd = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE live_class_id = {$sessionId}")->fetchColumn();
check("Student 1 passes server Haversine GPS verification (LOCATION_VERIFIED) without premature attendance",
    $g1['status'] === 200 && ($g1['json']['data']['verification_status'] ?? '') === 'LOCATION_VERIFIED' && $attBeforeEnd === 0);

// Student 2: Outside radius (twice -> notifies staff without cheating violation)
$g2a = api('POST', '/api/classroom/verify-location.php', [
    'session_id' => $sessionId, 'check_type' => 'INITIAL', 'permission_status' => 'GRANTED',
    'latitude' => 12.975000, 'longitude' => 77.594570, 'accuracy' => 18
], $s2C, ["X-CSRF-Token: {$s2Csrf}"]);
$g2b = api('POST', '/api/classroom/verify-location.php', [
    'session_id' => $sessionId, 'check_type' => 'PERIODIC', 'permission_status' => 'GRANTED',
    'latitude' => 12.975200, 'longitude' => 77.594570, 'accuracy' => 20
], $s2C, ["X-CSRF-Token: {$s2Csrf}"]);
$s2ViolCount = (int)$db->query("SELECT violation_count FROM live_class_participation WHERE live_class_id = {$sessionId} AND student_id = 2 LIMIT 1")->fetchColumn();
check("Outside-radius GPS marks LOCATION_FAILED & increments fail_count without cheating strike",
    $g2a['status'] === 200 && ($g2a['json']['data']['verification_status'] ?? '') === 'LOCATION_FAILED'
    && ($g2b['json']['data']['fail_count'] ?? 0) === 2 && $s2ViolCount === 0);

// Student 3: Location permission denied -> LOCATION_NOT_GRANTED
$g3 = api('POST', '/api/classroom/verify-location.php', [
    'session_id' => $sessionId, 'check_type' => 'INITIAL', 'permission_status' => 'DENIED'
], $s3C, ["X-CSRF-Token: {$s3Csrf}"]);
check("Denied location permission recorded as LOCATION_NOT_GRANTED",
    $g3['status'] === 200 && ($g3['json']['data']['verification_status'] ?? '') === 'LOCATION_NOT_GRANTED');

// Student 4: Low accuracy flagged suspicious (ACCURACY_TOO_LOW), then verified inside radius with short 20m duration
$g4BadAcc = api('POST', '/api/classroom/verify-location.php', [
    'session_id' => $sessionId, 'check_type' => 'INITIAL', 'permission_status' => 'GRANTED',
    'latitude' => 12.971605, 'longitude' => 77.594570, 'accuracy' => 450
], $s4C, ["X-CSRF-Token: {$s4Csrf}"]);
$g4Ok = api('POST', '/api/classroom/verify-location.php', [
    'session_id' => $sessionId, 'check_type' => 'PERIODIC', 'permission_status' => 'GRANTED',
    'latitude' => 12.971605, 'longitude' => 77.594570, 'accuracy' => 12
], $s4C, ["X-CSRF-Token: {$s4Csrf}"]);
check("Inaccurate GPS reading (450m) flagged ACCURACY_TOO_LOW & suspicious",
    ($g4BadAcc['json']['data']['verification_status'] ?? '') === 'ACCURACY_TOO_LOW' && ($g4BadAcc['json']['data']['is_suspicious'] ?? false) === true && ($g4Ok['json']['data']['verification_status'] ?? '') === 'LOCATION_VERIFIED');

// Set realistic joined_at timestamps for 60-min class (75% = 45 min required):
// Students 1, 2, 3: 55 min ago; Student 4: 20 min ago (insufficient duration)
$db->prepare("UPDATE live_class_participation SET joined_at = DATE_SUB(NOW(), INTERVAL 55 MINUTE) WHERE live_class_id = ? AND student_id IN (1, 2, 3)")->execute([$sessionId]);
$db->prepare("UPDATE live_class_participation SET joined_at = DATE_SUB(NOW(), INTERVAL 20 MINUTE) WHERE live_class_id = ? AND student_id = ?")->execute([$sessionId, $tmpStuId]);

// 4. Staff ends classroom -> attendance generated once in transaction
$endRes = api('POST', '/api/classroom/end.php', ['session_id' => $sessionId], $fac2Cookie);
$endDup = api('POST', '/api/classroom/end.php', ['session_id' => $sessionId], $fac2Cookie);
$sum = $endRes['json']['data']['attendance_summary'] ?? [];
$byStu = [];
foreach (($sum['students'] ?? []) as $row) {
    $byStu[(int)$row['student_id']] = $row;
}

check("End class sets ENDED & generates attendance: Stu1=PRESENT, Stu2=ABSENT(GPS), Stu3=PENDING_REVIEW, Stu4=ABSENT(Duration)",
    $endRes['status'] === 200
    && ($sum['live_class_session']['session_status'] ?? '') === 'ENDED'
    && ($byStu[1]['attendance_status'] ?? '') === 'PRESENT'
    && ($byStu[2]['attendance_status'] ?? '') === 'ABSENT'
    && ($byStu[3]['attendance_status'] ?? '') === 'PENDING_REVIEW'
    && ($byStu[$tmpStuId]['attendance_status'] ?? '') === 'ABSENT',
    "status=" . $endRes['status'] . " lcs=" . ($sum['live_class_session']['session_status'] ?? 'n/a') . " cnt=" . count($sum['students'] ?? []) . " raw=" . substr($endRes['raw'], 0, 120));

$attCountAfterEnd = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE live_class_id = {$sessionId}")->fetchColumn();
$attCountAfterDup = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE live_class_id = {$sessionId}")->fetchColumn();
check("Duplicate end call prevents duplicate attendance rows",
    $endDup['status'] === 200 && $attCountAfterEnd > 0 && $attCountAfterEnd === $attCountAfterDup);

// 5. Staff reviews PENDING_REVIEW Student 3 -> PRESENT with audit trail; Student blocked 403
$stuEditDenied = api('POST', '/api/classroom/review-attendance.php', [
    'session_id' => $sessionId, 'student_id' => 3, 'decision' => 'PRESENT', 'reason' => 'Self-edit attempt'
], $s3C, ["X-CSRF-Token: {$s3Csrf}"]);
$staffReview = api('POST', '/api/classroom/review-attendance.php', [
    'session_id' => $sessionId, 'student_id' => 3, 'decision' => 'PRESENT', 'reason' => 'Verified physical presence in LH-101'
], $fac2Cookie);
$auditRows = (int)$db->query("SELECT COUNT(*) FROM attendance_audit_logs WHERE action = 'STAFF_REVIEW_ATTENDANCE'")->fetchColumn();
check("Staff reviews PENDING_REVIEW with audit trail; student edit rejected (403)",
    $stuEditDenied['status'] === 403 && $staffReview['status'] === 200 && ($staffReview['json']['data']['status'] ?? '') === 'PRESENT' && $auditRows > 0);

// 6. HOD Monitoring & Policy Configuration (non-HOD staff blocked 403)
$nonHodPolicy = api('POST', '/api/classroom/attendance-policy.php', ['default_allowed_radius' => 60], $fac2Cookie);
$hodPolicy = api('POST', '/api/classroom/attendance-policy.php', ['default_allowed_radius' => 50, 'default_min_attendance_pct' => 75], $fac1Cookie);
$hodMon = api('GET', "/api/classroom/hod-attendance.php?live_class_id={$sessionId}", [], $fac1Cookie);
check("HOD monitors institution GPS attendance & configures policy; regular staff blocked (403)",
    $nonHodPolicy['status'] === 403 && $hodPolicy['status'] === 200 && $hodMon['status'] === 200 && count($hodMon['json']['data']['records'] ?? []) > 0);

// Cleanup test session & temp student
$db->prepare("DELETE FROM attendance WHERE live_class_id = ?")->execute([$sessionId]);
$db->prepare("DELETE FROM presentation_sessions WHERE id = ?")->execute([$sessionId]);
$db->prepare("DELETE FROM students WHERE id = ?")->execute([$tmpStuId]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([$tmpUserId]);

foreach ([$fac1Cookie, $fac2Cookie, $s1C, $s2C, $s3C, $s4C] as $ck) @unlink($ck);

echo "\n========================================================================\n";
echo "  TEST SUMMARY: {$passed} / {$total} Passed ({$failed} Failed)\n";
echo "========================================================================\n";
exit($failed === 0 ? 0 : 1);
