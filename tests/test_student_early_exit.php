<?php
/**
 * E2E Test Suite: 15-Minute Student Login Exit Restriction with Mentor PIN Approval
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/StudentEarlyExitService.php';

$db = getDBConnection();
$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "========================================================================\n";
echo "  EDUSYNC 15-MIN STUDENT EXIT RESTRICTION E2E VERIFICATION SUITE        \n";
echo "========================================================================\n\n";

$row = $db->query("
    SELECT s.id AS student_id, s.user_id AS student_user_id, ma.mentor_id,
           f.user_id AS mentor_user_id
    FROM students s
    JOIN mentor_assignments ma ON ma.student_id = s.id AND ma.assignment_status = 'active'
    JOIN faculty f ON ma.mentor_id = f.id
    WHERE s.status = 'active'
    ORDER BY s.id ASC LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo "  [FAIL] No student with active mentor assignment found.\n";
    exit(1);
}

$studentId = (int)$row['student_id'];
$mentorId = (int)$row['mentor_id'];
$mentorUser = ['id' => (int)$row['mentor_user_id'], 'role_name' => 'Faculty', 'faculty_id' => $mentorId];

$otherFac = $db->query("SELECT id, user_id FROM faculty WHERE id != {$mentorId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$otherFacUser = $otherFac ? ['id' => (int)$otherFac['user_id'], 'role_name' => 'Faculty', 'faculty_id' => (int)$otherFac['id']] : null;

$otherStu = $db->query("SELECT id FROM students WHERE id != {$studentId} AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$otherStudentId = $otherStu ? (int)$otherStu['id'] : 999999;

$hodUser = $db->query("SELECT u.id, r.name AS role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = 'Admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$hodUser['faculty_id'] = 0;

// Clean state
$db->prepare("DELETE FROM student_early_exit_pins WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_early_exit_messages WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_early_exit_requests WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_early_exit_audit WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_sessions WHERE student_id = ?")->execute([$studentId]);

// Start login session
$start = StudentEarlyExitService::startLoginSession($studentId, 'ee_sess_1');
$sessId = (int)$start['login_session_id'];
$loginTs = strtotime($db->query("SELECT login_at FROM student_login_sessions WHERE id = {$sessId}")->fetchColumn());

// Tests 1-3: Attempt normal logout at 2m, 5m, 14m -> blocked
foreach ([2, 5, 14] as $mins) {
    $res = StudentEarlyExitService::attemptNormalLogout($studentId, $sessId, false, $loginTs + ($mins * 60));
    assertTrue($res['allowed'] === false && $res['remaining_seconds'] > 0, "Normal logout blocked after {$mins} minutes");
}

// Tests 11 & 12: Preserved original login timestamp across refreshes / module navigation
$state1 = StudentEarlyExitService::getActiveSessionState($studentId, $sessId, $loginTs + 300);
$state2 = StudentEarlyExitService::getActiveSessionState($studentId, null, $loginTs + 360);
assertTrue((int)$state1['login_session_id'] === $sessId && (int)$state2['login_session_id'] === $sessId && $state2['remaining_seconds'] === 540, 'Original login timer preserved across refreshes & module navigation');

// Test 4: Complete 15 minutes -> normal logout allowed
$res15 = StudentEarlyExitService::attemptNormalLogout($studentId, $sessId, false, $loginTs + (15 * 60));
assertTrue($res15['allowed'] === true && $res15['exit_method'] === 'NORMAL_AFTER_15M', 'Normal logout allowed after completing 15 minutes');

// Start fresh session for Early Exit PIN tests
$start2 = StudentEarlyExitService::startLoginSession($studentId, 'ee_sess_2');
$sessId2 = (int)$start2['login_session_id'];

// Test 5: Student requests early exit PIN -> mentor receives request
$reqState = StudentEarlyExitService::submitEarlyExitRequest($studentId, $sessId2);
$reqId = (int)$reqState['latest_request']['id'];
$mentorInbox = StudentEarlyExitService::getMentorRequests($mentorId, $mentorUser);
assertTrue($reqId > 0 && $mentorInbox['pending_count'] >= 1, 'Early logout PIN request visible to assigned mentor');

// Test 13: Unassigned staff tries generating PIN -> denied
if ($otherFacUser) {
    $denied = false;
    try {
        StudentEarlyExitService::generateAndSendPin($reqId, $otherFacUser);
    } catch (Exception $e) {
        $denied = str_contains($e->getMessage(), 'Forbidden');
    }
    assertTrue($denied, 'Unassigned staff denied from generating early logout PIN');
}

// Test 6: Assigned mentor views & generates 4-digit PIN -> private message delivered
StudentEarlyExitService::viewRequest($reqId, $mentorUser);
$gen = StudentEarlyExitService::generateAndSendPin($reqId, $mentorUser);
$pin = $gen['pin'];
$afterGen = StudentEarlyExitService::getActiveSessionState($studentId, $sessId2);
$hasMsg = false;
foreach ($afterGen['messages'] as $m) {
    if ((int)$m['is_pin_delivery'] === 1 && str_contains($m['message_text'], $pin)) $hasMsg = true;
}
assertTrue(preg_match('/^\d{4}$/', $pin) === 1 && $hasMsg, 'Mentor generates 4-digit PIN & sends via private message');

// Test 14: Another student tries using PIN -> denied
$otherBlocked = false;
try {
    StudentEarlyExitService::verifyPinAndAuthorizeLogout($otherStudentId, $pin);
} catch (Exception $e) {
    $otherBlocked = true;
}
assertTrue($otherBlocked, 'Other student cannot use PIN to authorize their logout');

// Test 8: Incorrect PIN -> session remains active
$wrongPin = ($pin === '9999') ? '1000' : str_pad((string)((int)$pin + 1), 4, '0', STR_PAD_LEFT);
$wrongCaught = false;
try {
    StudentEarlyExitService::verifyPinAndAuthorizeLogout($studentId, $wrongPin, $sessId2);
} catch (Exception $e) {
    $wrongCaught = str_contains($e->getMessage(), 'Incorrect');
}
$sessStatus = $db->query("SELECT session_status FROM student_login_sessions WHERE id = {$sessId2}")->fetchColumn();
assertTrue($wrongCaught && $sessStatus === 'ACTIVE', 'Incorrect PIN keeps student session active');

// Test 7: Valid PIN -> immediate logout authorized
$authRes = StudentEarlyExitService::verifyPinAndAuthorizeLogout($studentId, $pin, $sessId2);
$sessRow = $db->query("SELECT session_status, exit_method FROM student_login_sessions WHERE id = {$sessId2}")->fetch(PDO::FETCH_ASSOC);
assertTrue($authRes['authorized'] === true && $sessRow['session_status'] === 'COMPLETED_NORMAL' && $sessRow['exit_method'] === 'MENTOR_PIN_APPROVED', 'Valid 4-digit PIN authorizes immediate early logout');

// Test 10: Reuse PIN -> rejected
$reuseBlocked = false;
try {
    StudentEarlyExitService::verifyPinAndAuthorizeLogout($studentId, $pin, $sessId2);
} catch (Exception $e) {
    $reuseBlocked = true;
}
assertTrue($reuseBlocked, 'Used PIN cannot be reused');

// Test 9: Expired PIN -> rejected and session stays active
$start3 = StudentEarlyExitService::startLoginSession($studentId, 'ee_sess_3');
$sessId3 = (int)$start3['login_session_id'];
$req3 = StudentEarlyExitService::submitEarlyExitRequest($studentId, $sessId3);
$reqId3 = (int)$req3['latest_request']['id'];
$gen3 = StudentEarlyExitService::generateAndSendPin($reqId3, $mentorUser);
$db->prepare("UPDATE student_early_exit_pins SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE request_id = ?")->execute([$reqId3]);
$expBlocked = false;
try {
    StudentEarlyExitService::verifyPinAndAuthorizeLogout($studentId, $gen3['pin'], $sessId3);
} catch (Exception $e) {
    $expBlocked = str_contains($e->getMessage(), 'expired');
}
$sessStatus3 = $db->query("SELECT session_status FROM student_login_sessions WHERE id = {$sessId3}")->fetchColumn();
assertTrue($expBlocked && $sessStatus3 === 'ACTIVE', 'Expired PIN rejected and session stays active');

// HOD monitoring check
$hodMon = StudentEarlyExitService::getHodMonitoringData($hodUser);
assertTrue(isset($hodMon['policy']) && isset($hodMon['requests']) && isset($hodMon['audits']), 'HOD monitoring returns policy, requests & audit trail');

// Cleanup
$db->prepare("DELETE FROM student_early_exit_pins WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_early_exit_messages WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_early_exit_requests WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_early_exit_audit WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_sessions WHERE student_id = ?")->execute([$studentId]);

echo "\n========================================================================\n";
echo "  TEST SUMMARY: {$passed} / " . ($passed + $failed) . " Passed ({$failed} Failed)\n";
echo "========================================================================\n";
exit($failed > 0 ? 1 : 0);
