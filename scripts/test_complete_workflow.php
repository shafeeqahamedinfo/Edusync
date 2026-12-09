<?php
/**
 * Complete End-to-End Test Suite for EduSync Timetable-Based Attendance & Reports
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/AttendanceService.php';

$db = getDBConnection();
$passed = 0;
$failed = 0;

function assertTest(string $name, bool $condition, string $detail = '') {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] $name\n";
    } else {
        $failed++;
        echo "[FAIL] $name - $detail\n";
    }
}

echo "=== 1. Testing Timetable Daily Session Generation ===\n";
$testDate = '2026-10-19'; // Monday
AttendanceService::ensureDailySessions($testDate);

$stmt = $db->prepare("SELECT COUNT(*) FROM attendance_sessions WHERE session_date = ?");
$stmt->execute([$testDate]);
$count = (int)$stmt->fetchColumn();
assertTest("Daily sessions exist for $testDate", $count > 0, "Found $count sessions");

echo "\n=== 2. Testing Duplicate Session Prevention ===\n";
// Ensure calling ensureDailySessions again does NOT duplicate records
AttendanceService::ensureDailySessions($testDate);
$stmt->execute([$testDate]);
$countAfter = (int)$stmt->fetchColumn();
assertTest("Duplicate sessions prevented on re-run", $count === $countAfter, "Before: $count, After: $countAfter");

echo "\n=== 3. Testing Start Session (QR/PIN Generation) ===\n";
$sess = $db->query("SELECT * FROM attendance_sessions WHERE session_date = '$testDate' AND status = 'scheduled' LIMIT 1")->fetch();
if (!$sess) {
    // Reset one session for testing re-run
    $db->query("UPDATE attendance_sessions SET status = 'scheduled', started_at = NULL, ended_at = NULL, pin_code = NULL, qr_token = NULL WHERE session_date = '$testDate' LIMIT 1");
    $sess = $db->query("SELECT * FROM attendance_sessions WHERE session_date = '$testDate' AND status = 'scheduled' LIMIT 1")->fetch();
}
if ($sess) {
    $started = AttendanceService::startPeriodSession((int)$sess['id'], (int)$sess['faculty_id'], 'QR_PIN', 15);
    assertTest("Start period session generates QR and PIN", !empty($started['pin_code']) && !empty($started['qr_token']), "PIN: " . ($started['pin_code'] ?? ''));
    assertTest("Session status updated to active", $started['status'] === 'active', "Status: " . ($started['status'] ?? ''));
} else {
    assertTest("Start period session", false, "No scheduled session found");
}

echo "\n=== 4. Testing Student Roster Submission & Isolation ===\n";
$sessId = (int)$sess['id'];
$students = $db->query("SELECT * FROM students WHERE section_id = {$sess['section_id']} AND status = 'active' LIMIT 3")->fetchAll();
assertTest("Found students in section", count($students) > 0);

if (count($students) > 0) {
    $roster = [];
    $statuses = ['Present', 'Late', 'Excused', 'Absent'];
    foreach ($students as $idx => $st) {
        $roster[] = [
            'student_id' => $st['id'],
            'status'     => $statuses[$idx % count($statuses)],
            'remarks'    => 'Test entry ' . $idx
        ];
    }

    $subResult = AttendanceService::submitPeriodAttendance($sessId, (int)$sess['faculty_id'], $roster, true);
    assertTest("Faculty submitted attendance session", $subResult['session']['status'] === 'closed', "Status: " . $subResult['session']['status']);
    assertTest("Records processed matches roster count", $subResult['processed_count'] === count($roster), "Processed: " . $subResult['processed_count']);

    // Check duplicate student prevention
    $attCount = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE session_id = $sessId AND student_id = {$students[0]['id']}")->fetchColumn();
    assertTest("Duplicate student record prevented", $attCount === 1, "Count: $attCount");
}

echo "\n=== 5. Testing Admin Attendance Correction & Audit Trail ===\n";
if (count($students) > 0) {
    $testStudentId = $students[0]['id'];
    $adminUser = $db->query("SELECT id FROM users WHERE role_id = (SELECT id FROM roles WHERE name = 'Admin') LIMIT 1")->fetch();
    $adminUserId = (int)($adminUser['id'] ?? 1);

    $corr = AttendanceService::correctAttendance(
        $sessId,
        $testStudentId,
        'Excused',
        'Medical certificate provided by hospital',
        $adminUserId
    );
    assertTest("Attendance corrected with reason", $corr['new_status'] === 'Excused', "New status: " . $corr['new_status']);

    // Verify audit log entry
    $audit = $db->query("SELECT * FROM attendance_corrections WHERE session_id = $sessId AND student_id = $testStudentId ORDER BY id DESC LIMIT 1")->fetch();
    assertTest("Audit log recorded correction reason", !empty($audit) && $audit['reason'] === 'Medical certificate provided by hospital', "Audit reason: " . ($audit['reason'] ?? 'None'));
}

echo "\n=== 6. Testing Attendance Formula Calculation ===\n";
// Policy: Attended (Present + Late) / Eligible Recorded (excluding excused) * 100
// Test 1: 8 Present, 2 Late, 1 Excused, 1 Absent (Conducted = 12, Attended = 10, Eligible = 11)
$stats1 = AttendanceService::calculateAttendanceStats(8, 2, 1, 1, 12);
// 10 / 11 = 90.9%
assertTest("Formula calculation with excused exclusion", $stats1['percentage'] == 90.9, "Got: " . $stats1['percentage']);
assertTest("Formula display contains ratio", str_starts_with($stats1['formula_display'], '10 / 11'), "Display: " . $stats1['formula_display']);

// Test 2: Shortage (< 75%)
$stats2 = AttendanceService::calculateAttendanceStats(5, 0, 5, 0, 10);
// 5 / 10 = 50.0% -> Shortage
assertTest("Shortage flag (<75%) detected correctly", $stats2['is_shortage'] === true && $stats2['percentage'] == 50.0, "Got: " . $stats2['percentage']);

echo "\n=== 7. Testing All 12 Report Types ===\n";
$reportTypes = ['student', 'class', 'section', 'subject', 'faculty', 'period', 'daily', 'weekly', 'monthly', 'not_taken', 'shortage', 'method'];
foreach ($reportTypes as $rt) {
    $rep = AttendanceService::getAttendanceReports(['type' => $rt], 'Admin', null);
    assertTest("Report '$rt' generates data structure", isset($rep['report_type']) && isset($rep['summary']) && isset($rep['data']), "Type: " . ($rep['report_type'] ?? ''));
}

echo "\n=== 8. Testing Real Dashboard Telemetry ===\n";
$dash = AttendanceService::getDashboardStats();
assertTest("Dashboard total scheduled periods integer", is_int($dash['total_scheduled_today']));
assertTest("Dashboard sessions completed integer", is_int($dash['attendance_completed_today']));
assertTest("Dashboard sessions not taken integer", is_int($dash['attendance_not_taken_today']));
assertTest("Dashboard students present integer", is_int($dash['students_present_today']));
assertTest("Dashboard students absent integer", is_int($dash['students_absent_today']));
assertTest("Dashboard overall attendance percentage numeric", is_numeric($dash['overall_attendance_pct']));
assertTest("Dashboard students below threshold integer", is_int($dash['students_below_threshold']));
assertTest("Dashboard daily trends array present", is_array($dash['daily_trends']));
assertTest("Dashboard subject comparison array present", is_array($dash['subject_comparison']));
assertTest("Dashboard class percentages array present", is_array($dash['class_percentages']));
assertTest("Dashboard monthly trends array present", is_array($dash['monthly_trends']));

echo "\n==========================================\n";
echo "SUMMARY: Passed: $passed, Failed: $failed\n";
echo "==========================================\n";
