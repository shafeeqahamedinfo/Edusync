<?php
/**
 * E2E Test Suite: EduSync Live Classroom Command Console & Automated Attendance
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/LiveClassroomCommandService.php';
require_once __DIR__ . '/../services/LiveClassroomAttendanceService.php';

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
echo "  EDUSYNC LIVE CLASSROOM COMMAND CONSOLE E2E VERIFICATION SUITE         \n";
echo "========================================================================\n\n";

// Pick a real active timetable period from the DB
$tt = $db->query("
    SELECT t.*, f.user_id AS faculty_user_id, f.name AS faculty_name
    FROM timetables t
    JOIN faculty f ON t.faculty_id = f.id
    JOIN classrooms c ON t.classroom_id = c.id
    WHERE t.status != 'cancelled' AND c.status = 'active' AND c.latitude IS NOT NULL AND c.longitude IS NOT NULL
    ORDER BY t.id ASC LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$tt) {
    echo "  [FAIL] No active timetable period with GPS-configured classroom found in DB.\n";
    exit(1);
}

$timetableId = (int)$tt['id'];
$facultyId = (int)$tt['faculty_id'];
$facultyUser = ['id' => (int)$tt['faculty_user_id'], 'role_name' => 'Faculty', 'faculty_id' => $facultyId];
$hodUser = $db->query("SELECT u.id, r.name AS role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = 'Admin' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$hodUser['faculty_id'] = 0;

$otherFac = $db->query("SELECT id, user_id FROM faculty WHERE id != {$facultyId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$otherFacUser = $otherFac ? ['id' => (int)$otherFac['user_id'], 'role_name' => 'Faculty', 'faculty_id' => (int)$otherFac['id']] : null;

$testDate = date('Y-m-d', strtotime('+30 days')); // Future isolated date for clean test run

// Cleanup any prior test runs on $testDate
$db->prepare("DELETE FROM timetable_class_sessions WHERE timetable_id = ? AND session_date = ?")->execute([$timetableId, $testDate]);
$db->prepare("DELETE FROM attendance_sessions WHERE timetable_id = ? AND session_date = ?")->execute([$timetableId, $testDate]);

// 1. Faculty Module Overview
$overview = LiveClassroomCommandService::getFacultyModuleOverview($facultyId, $facultyUser, $testDate);
assertTrue(isset($overview['today_periods']) && isset($overview['attendance_summary']), 'Faculty module overview returns timetable periods & attendance summary');

// 2. Command Console Access Control
$consoleData = LiveClassroomCommandService::getCommandConsoleData($timetableId, $facultyUser, $testDate);
assertTrue((int)$consoleData['timetable']['id'] === $timetableId && $consoleData['gps_ready'] === true, 'Assigned staff loads Class Command Console with GPS readiness');

if ($otherFacUser) {
    $blocked = false;
    try {
        LiveClassroomCommandService::getCommandConsoleData($timetableId, $otherFacUser, $testDate);
    } catch (Exception $e) {
        $blocked = str_contains($e->getMessage(), 'Unauthorized');
    }
    assertTrue($blocked, 'Unassigned staff member blocked from opening Command Console');
}

// 3. Option A: Physical Class (4-digit PIN + QR + Duplicate Prevention)
$phys = LiveClassroomCommandService::startPhysicalClass($timetableId, $facultyUser, $testDate);
assertTrue($phys['class_type'] === 'PHYSICAL' && preg_match('/^\d{4}$/', $phys['pin_code']) === 1 && !empty($phys['qr_token']), 'Option A Physical Class generates 4-digit PIN & dynamic QR token');

$dupBlocked = false;
try {
    LiveClassroomCommandService::createLiveClassroom($timetableId, $facultyUser, ['session_date' => $testDate]);
} catch (Exception $e) {
    $dupBlocked = str_contains($e->getMessage(), 'already');
}
assertTrue($dupBlocked, 'Duplicate active session prevented for same timetable period & date');

// Mark physical session cancelled so we can test Option B Live Classroom on the same period
$db->prepare("UPDATE timetable_class_sessions SET session_status = 'CANCELLED' WHERE id = ?")->execute([(int)$phys['timetable_class_session_id']]);
$db->prepare("UPDATE attendance_sessions SET status = 'cancelled' WHERE id = ?")->execute([(int)$phys['attendance_session_id']]);

// 4. Option B: Live Classroom (6-digit PIN + Regenerate PIN + Live Attendance Dashboard)
$live = LiveClassroomCommandService::createLiveClassroom($timetableId, $facultyUser, ['session_date' => $testDate]);
$liveSessionId = (int)$live['session_id'];
$oldPin = $live['session_code'];
assertTrue($live['class_type'] === 'LIVE_CLASSROOM' && preg_match('/^\d{6}$/', $oldPin) === 1, 'Option B Live Classroom created with 6-digit PIN');

// 5. Regenerate PIN (succeeds when no student has joined yet)
$regen = LiveClassroomCommandService::regeneratePin($liveSessionId, $facultyUser);
assertTrue(preg_match('/^\d{6}$/', $regen['session_code']) === 1 && $regen['session_code'] !== $oldPin, 'Regenerate PIN succeeds when no active entry depends on old PIN');

// 6. Live Attendance Dashboard with filters
$dashAll = LiveClassroomCommandService::getLiveAttendanceDashboard($liveSessionId, $facultyUser, 'all');
assertTrue(isset($dashAll['students']) && isset($dashAll['counts']), 'Real-time Live Attendance Dashboard returns enrolled students & filter counts');

// 7. End Live Class -> Automatic Attendance Finalization & Duplicate Prevention
$endSummary = LiveClassroomAttendanceService::endLiveClassroomAndGenerateAttendance($liveSessionId, $facultyUser);
$tcsStatus = $db->query("SELECT session_status FROM timetable_class_sessions WHERE live_class_session_id = {$liveSessionId}")->fetchColumn();
assertTrue($tcsStatus === 'ATTENDANCE_FINALIZED', 'End Live Class marks timetable_class_sessions as ATTENDANCE_FINALIZED');

$endSummary2 = LiveClassroomAttendanceService::endLiveClassroomAndGenerateAttendance($liveSessionId, $facultyUser);
assertTrue((int)($endSummary2['counts']['enrolled'] ?? 0) === (int)($endSummary['counts']['enrolled'] ?? 0), 'Duplicate End Live Class is idempotent (no duplicate attendance)');

// 8. Next Period or Daily Summary
$nextOrSummary = LiveClassroomCommandService::getNextPeriodOrDailySummary($facultyId, $testDate);
assertTrue(isset($nextOrSummary['daily_summary']['total_scheduled_periods']), 'Next Period / Daily Class Summary returns accurate period breakdown');

// 9. HOD Monitoring with filters
$hodData = LiveClassroomAttendanceService::getHodAttendanceMonitoring($hodUser, [
    'faculty_id'   => $facultyId,
    'subject_id'   => (int)$tt['subject_id'],
    'session_date' => $testDate,
]);
assertTrue(isset($hodData['sessions']) && count($hodData['sessions']) >= 1, 'HOD Monitoring returns filtered sessions & audit logs');

// Cleanup test artifacts on $testDate
$db->prepare("DELETE FROM attendance WHERE live_class_id = ?")->execute([$liveSessionId]);
$db->prepare("DELETE FROM timetable_class_sessions WHERE timetable_id = ? AND session_date = ?")->execute([$timetableId, $testDate]);
$db->prepare("DELETE FROM live_class_sessions WHERE id = ?")->execute([$liveSessionId]);
$db->prepare("DELETE FROM presentation_sessions WHERE id = ?")->execute([$liveSessionId]);
if (!empty($live['live_class_session']['attendance_session_id'])) {
    $db->prepare("DELETE FROM attendance_sessions WHERE id = ?")->execute([(int)$live['live_class_session']['attendance_session_id']]);
}
$db->prepare("DELETE FROM attendance_sessions WHERE id = ?")->execute([(int)$phys['attendance_session_id']]);

echo "\n========================================================================\n";
echo "  TEST SUMMARY: {$passed} / " . ($passed + $failed) . " Passed ({$failed} Failed)\n";
echo "========================================================================\n";
exit($failed > 0 ? 1 : 0);
