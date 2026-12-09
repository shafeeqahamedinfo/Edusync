<?php
/**
 * E2E Test Suite: Student 15-Minute Login Lock & Mentor-Generated 4-Digit Unlock PIN
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/StudentLoginLockService.php';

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
echo "  EDUSYNC STUDENT 15-MINUTE LOGIN LOCK E2E VERIFICATION SUITE           \n";
echo "========================================================================\n\n";

// Find an active student with an active assigned mentor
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
    echo "  [FAIL] No student with an active mentor assignment found in DB.\n";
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

// Clean state for test student
$db->prepare("DELETE FROM student_unlock_pins WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_unlock_messages WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_unlock_requests WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_locks WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_sessions WHERE student_id = ?")->execute([$studentId]);

// Test 1-3: Early logout after 5m, 10m, 14m -> locks account
foreach ([5, 10, 14] as $mins) {
    $db->prepare("DELETE FROM student_login_locks WHERE student_id = ?")->execute([$studentId]);
    $loginRes = StudentLoginLockService::recordStudentLogin($studentId, 'sess_' . $mins);
    $loginTs = strtotime($db->query("SELECT login_at FROM student_login_sessions WHERE id = " . (int)$loginRes['login_session_id'])->fetchColumn());
    $outRes = StudentLoginLockService::handleExplicitStudentLogout($studentId, 'sess_' . $mins, false, $loginTs + ($mins * 60));
    assertTrue($outRes['locked'] === true && StudentLoginLockService::isStudentLocked($studentId), "Early logout after {$mins} minutes locks student account");
}

// Test 4: Logout after 15m -> normal logout, remains unlocked
$db->prepare("DELETE FROM student_login_locks WHERE student_id = ?")->execute([$studentId]);
$login15 = StudentLoginLockService::recordStudentLogin($studentId, 'sess_15');
$login15Ts = strtotime($db->query("SELECT login_at FROM student_login_sessions WHERE id = " . (int)$login15['login_session_id'])->fetchColumn());
$out15 = StudentLoginLockService::handleExplicitStudentLogout($studentId, 'sess_15', false, $login15Ts + (15 * 60));
assertTrue($out15['locked'] === false && !StudentLoginLockService::isStudentLocked($studentId), 'Logout after 15 minutes remains unlocked');

// Test 12 & 13: Network drop / session timeout (no explicit logout) & Admin forced logout -> no false lock
$loginNet = StudentLoginLockService::recordStudentLogin($studentId, 'sess_net');
$loginNet2 = StudentLoginLockService::recordStudentLogin($studentId, 'sess_net2'); // Simulates new session after expiry/disconnect
assertTrue(!StudentLoginLockService::isStudentLocked($studentId), 'Session expiry / network disconnect does not trigger false lock');
$outAdmin = StudentLoginLockService::handleExplicitStudentLogout($studentId, 'sess_net2', true, time() + 60);
assertTrue($outAdmin['locked'] === false && !StudentLoginLockService::isStudentLocked($studentId), 'Admin-forced logout does not lock account');

// Now lock student via early logout (5m) for remaining tests
$loginLock = StudentLoginLockService::recordStudentLogin($studentId, 'sess_lock');
$loginLockTs = strtotime($db->query("SELECT login_at FROM student_login_sessions WHERE id = " . (int)$loginLock['login_session_id'])->fetchColumn());
StudentLoginLockService::handleExplicitStudentLogout($studentId, 'sess_lock', false, $loginLockTs + 300);

// Test 11: Persistent DB lock (enforced across browsers/sessions)
$loginBlocked = false;
try {
    StudentLoginLockService::recordStudentLogin($studentId, 'another_browser_sess');
} catch (Exception $e) {
    $loginBlocked = str_contains($e->getMessage(), 'locked');
}
assertTrue($loginBlocked, 'Locked account blocked on new login attempt (cross-browser enforcement)');

// Test 5: Student requests unlock PIN -> assigned mentor receives request
$reqState = StudentLoginLockService::submitUnlockRequest($studentId);
$reqId = (int)$reqState['latest_request']['id'];
$mentorInbox = StudentLoginLockService::getMentorUnlockRequests($mentorId, $mentorUser);
assertTrue($reqId > 0 && $mentorInbox['pending_count'] >= 1, 'Student unlock request saved & visible to assigned mentor');

// Test 14: Unassigned staff tries to generate PIN -> access denied
if ($otherFacUser) {
    $unauthBlocked = false;
    try {
        StudentLoginLockService::generateAndSendUnlockPin($reqId, $otherFacUser);
    } catch (Exception $e) {
        $unauthBlocked = str_contains($e->getMessage(), 'Forbidden');
    }
    assertTrue($unauthBlocked, 'Unassigned staff blocked from generating unlock PIN');
}

// Test 6: Assigned mentor views & generates 4-digit PIN -> student receives private message
StudentLoginLockService::viewUnlockRequest($reqId, $mentorUser);
$gen = StudentLoginLockService::generateAndSendUnlockPin($reqId, $mentorUser);
$plainPin = $gen['pin'];
$afterGenState = StudentLoginLockService::getStudentLockState($studentId);
$hasPrivateMsg = false;
foreach ($afterGenState['messages'] as $m) {
    if ((int)$m['is_pin_delivery'] === 1 && str_contains($m['message_text'], $plainPin)) {
        $hasPrivateMsg = true;
    }
}
assertTrue(preg_match('/^\d{4}$/', $plainPin) === 1 && $hasPrivateMsg, 'Mentor generates 4-digit PIN & delivers via private message');

// Test 15: Another student attempts to unlock this student's account -> denied
$otherBlocked = false;
try {
    StudentLoginLockService::verifyUnlockPin($otherStudentId, $plainPin);
} catch (Exception $e) {
    $otherBlocked = true;
}
assertTrue($otherBlocked, 'Other student cannot use PIN to unlock another account');

// Test 8: Student enters incorrect PIN -> error and remains locked
$wrongPin = ($plainPin === '9999') ? '1000' : str_pad((string)((int)$plainPin + 1), 4, '0', STR_PAD_LEFT);
$wrongCaught = false;
try {
    StudentLoginLockService::verifyUnlockPin($studentId, $wrongPin);
} catch (Exception $e) {
    $wrongCaught = str_contains($e->getMessage(), 'Incorrect');
}
assertTrue($wrongCaught && StudentLoginLockService::isStudentLocked($studentId), 'Incorrect PIN rejected and account remains locked');

// Test 7: Student enters correct PIN -> account unlocks
$unlockRes = StudentLoginLockService::verifyUnlockPin($studentId, $plainPin);
assertTrue($unlockRes['unlocked'] === true && !StudentLoginLockService::isStudentLocked($studentId), 'Valid 4-digit PIN unlocks student account');

// Test 10: Student tries to reuse the same PIN -> rejected
$reuseBlocked = false;
try {
    StudentLoginLockService::verifyUnlockPin($studentId, $plainPin);
} catch (Exception $e) {
    $reuseBlocked = true;
}
assertTrue($reuseBlocked, 'Used PIN cannot be reused');

// Test 9: Expired PIN -> rejected
$loginExp = StudentLoginLockService::recordStudentLogin($studentId, 'sess_exp');
$loginExpTs = strtotime($db->query("SELECT login_at FROM student_login_sessions WHERE id = " . (int)$loginExp['login_session_id'])->fetchColumn());
StudentLoginLockService::handleExplicitStudentLogout($studentId, 'sess_exp', false, $loginExpTs + 120);
$db->prepare("UPDATE student_unlock_requests SET requested_at = DATE_SUB(NOW(), INTERVAL 120 SECOND) WHERE student_id = ?")->execute([$studentId]);
$reqExpState = StudentLoginLockService::submitUnlockRequest($studentId);
$reqExpId = (int)$reqExpState['latest_request']['id'];
$genExp = StudentLoginLockService::generateAndSendUnlockPin($reqExpId, $mentorUser);
$db->prepare("UPDATE student_unlock_pins SET expires_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE unlock_request_id = ?")->execute([$reqExpId]);
$expBlocked = false;
try {
    StudentLoginLockService::verifyUnlockPin($studentId, $genExp['pin']);
} catch (Exception $e) {
    $expBlocked = str_contains($e->getMessage(), 'expired');
}
assertTrue($expBlocked, 'Expired PIN is rejected');

// HOD monitoring check
$hodMon = StudentLoginLockService::getHodMonitoringData($hodUser);
assertTrue(isset($hodMon['policy']) && isset($hodMon['locked_students']) && isset($hodMon['audits']), 'HOD monitoring returns policy, locked students & audit trail');

// Cleanup test artifacts
$db->prepare("DELETE FROM student_unlock_pins WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_unlock_messages WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_unlock_requests WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_locks WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_sessions WHERE student_id = ?")->execute([$studentId]);
$db->prepare("DELETE FROM student_login_lock_audit WHERE student_id = ?")->execute([$studentId]);

echo "\n========================================================================\n";
echo "  TEST SUMMARY: {$passed} / " . ($passed + $failed) . " Passed ({$failed} Failed)\n";
echo "========================================================================\n";
exit($failed > 0 ? 1 : 0);
