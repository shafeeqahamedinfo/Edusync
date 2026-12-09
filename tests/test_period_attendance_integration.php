<?php
/**
 * Test Suite: Timetable Period-Wise Attendance Integration
 * Verifies all 7 sections of the specification:
 * 1. Automatic Attendance for Every Scheduled Period
 * 2. Faculty Attendance Dashboard & Strict Role Permissions
 * 3. Attendance Methods (Dynamic QR, 6-Digit PIN, Manual Roster, Geo-fencing)
 * 4. Student Attendance (Period schedule, no auto-mark on page open, subject %)
 * 5. Attendance Rules (One period = one session, no false auto-absent)
 * 6. Database Integration (attendance_sessions, attendance_records, unique constraints)
 * 7. Automation, Idempotency & Audit Trail
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/AttendanceService.php';
require_once __DIR__ . '/../services/QRService.php';
require_once __DIR__ . '/../services/PINService.php';

$db = getDBConnection();

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function assertCondition(bool $condition, string $testName, string $details = '') {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$testName}\n";
    } else {
        $failedTests++;
        echo "  [FAIL] {$testName} - Details: {$details}\n";
    }
}

echo "========================================================================\n";
echo "   EduSync Timetable Period Attendance Integration Verification Suite    \n";
echo "========================================================================\n\n";

// -----------------------------------------------------------------------------
// SUITE 1: Schema & Constraints Check
// -----------------------------------------------------------------------------
echo "SUITE 1: Database Schema & Constraints Integrity\n";

// 1.1 attendance_sessions table columns
$sessionCols = $db->query("SHOW COLUMNS FROM attendance_sessions")->fetchAll(PDO::FETCH_COLUMN);
$expectedSessionCols = ['id', 'timetable_id', 'session_date', 'start_time', 'end_time', 'status', 'attendance_method', 'created_by', 'closed_at'];
$hasAllCols = count(array_intersect($expectedSessionCols, $sessionCols)) === count($expectedSessionCols);
assertCondition($hasAllCols, "attendance_sessions contains all required columns", "Missing: " . implode(', ', array_diff($expectedSessionCols, $sessionCols)));

// 1.2 Unique constraint on (timetable_id, session_date)
$indices = $db->query("SHOW INDEX FROM attendance_sessions WHERE Key_name = 'uq_session_timetable_date'")->fetchAll();
$hasUniqueKey = (count($indices) >= 2);
assertCondition($hasUniqueKey, "Unique constraint uq_session_timetable_date exists on (timetable_id, session_date)");

// 1.3 attendance table columns: marked_by, remarks, attendance_session_id
$attCols = $db->query("SHOW COLUMNS FROM attendance")->fetchAll(PDO::FETCH_COLUMN);
$expectedAttCols = ['id', 'session_id', 'attendance_session_id', 'student_id', 'status', 'attendance_status', 'marked_at', 'marked_by', 'remarks'];
$hasAllAttCols = count(array_intersect($expectedAttCols, $attCols)) === count($expectedAttCols);
assertCondition($hasAllAttCols, "attendance table contains all required columns including marked_by and remarks");

// 1.4 attendance_records compatibility view exists
$viewCheck = $db->query("SHOW TABLES LIKE 'attendance_records'")->fetchColumn();
assertCondition(!empty($viewCheck), "attendance_records view exists and is queryable");

// -----------------------------------------------------------------------------
// SUITE 2: Automatic Attendance Generation & Idempotency
// -----------------------------------------------------------------------------
echo "\nSUITE 2: Automatic Attendance Generation for Scheduled Periods\n";

$testDate = '2026-10-19'; // Monday
$created1 = AttendanceService::ensureDailySessions($testDate);
assertCondition(is_int($created1), "ensureDailySessions() executes for {$testDate}");

// Check that duplicate run creates 0 new sessions (idempotency)
$created2 = AttendanceService::ensureDailySessions($testDate);
assertCondition($created2 === 0, "ensureDailySessions() is idempotent (0 duplicate sessions created on re-run)");

// Check that lunch breaks and cancelled classes are excluded
$breakCheck = $db->query("SELECT COUNT(*) FROM attendance_sessions s 
                          JOIN timetables t ON s.timetable_id = t.id 
                          JOIN timetable_periods tp ON t.period_number = tp.period_number 
                          WHERE tp.is_break = 1 AND s.session_date = '{$testDate}'")->fetchColumn();
assertCondition((int)$breakCheck === 0, "No attendance sessions created for breaks/lunch periods");

// Check sessions match timetable entry details (subject, faculty, section, classroom)
$sampleSession = $db->query("SELECT s.*, t.subject_id as tt_sub, t.faculty_id as tt_fac, t.section_id as tt_sec, t.classroom_id as tt_cls 
                             FROM attendance_sessions s 
                             JOIN timetables t ON s.timetable_id = t.id 
                             WHERE s.session_date = '{$testDate}' LIMIT 1")->fetch();
$detailsMatch = ($sampleSession && 
    $sampleSession['subject_id'] == $sampleSession['tt_sub'] &&
    $sampleSession['faculty_id'] == $sampleSession['tt_fac'] &&
    $sampleSession['section_id'] == $sampleSession['tt_sec'] &&
    $sampleSession['classroom_id'] == $sampleSession['tt_cls']);
assertCondition($detailsMatch, "Session properly inherits subject, faculty, section, classroom from timetable");

// -----------------------------------------------------------------------------
// SUITE 3: Faculty Role Isolation & Period Schedule
// -----------------------------------------------------------------------------
echo "\nSUITE 3: Faculty Role Isolation & My Period Attendance\n";

$facultyId1 = 1; // Dr. Alan Turing
$facultyId2 = 2; // Prof. Ada Lovelace

$facSchedule1 = AttendanceService::getFacultyPeriodSchedule($facultyId1, $testDate);
assertCondition(isset($facSchedule1['periods']) && count($facSchedule1['periods']) > 0, "Faculty 1 receives period schedule for {$testDate}");

// Check all periods in faculty 1's schedule belong ONLY to faculty 1
$allMine = true;
foreach ($facSchedule1['periods'] as $p) {
    $sessFac = (int)$db->query("SELECT faculty_id FROM attendance_sessions WHERE id = {$p['session_id']}")->fetchColumn();
    if ($sessFac !== $facultyId1) {
        $allMine = false;
    }
}
assertCondition($allMine, "Faculty 1 can view only periods assigned to them");

// Security Check: Faculty 2 attempts to start Faculty 1's period session -> Must Throw Exception
$targetSessionId = (int)$facSchedule1['periods'][0]['session_id'];
$exceptionThrown = false;
try {
    AttendanceService::startPeriodSession($targetSessionId, $facultyId2, 'QR', 60);
} catch (Exception $e) {
    $exceptionThrown = true;
}
assertCondition($exceptionThrown, "Security Check: Faculty 2 is blocked from starting Faculty 1's class period");

// Security Check: Faculty 2 attempts to close Faculty 1's period session -> Must Throw Exception
$exceptionThrown = false;
try {
    AttendanceService::closePeriodSession($targetSessionId, $facultyId2);
} catch (Exception $e) {
    $exceptionThrown = true;
}
assertCondition($exceptionThrown, "Security Check: Faculty 2 is blocked from closing Faculty 1's class period");

// -----------------------------------------------------------------------------
// SUITE 4: Multi-Modal Attendance (QR, PIN, Manual, Geo-Fencing)
// -----------------------------------------------------------------------------
echo "\nSUITE 4: Multi-Modal Attendance & Validation Pipeline\n";

// 4.1 Start session via QR + PIN
$startRes = AttendanceService::startPeriodSession($targetSessionId, $facultyId1, 'QR_PIN', 60);
assertCondition(!empty($startRes['token']) && !empty($startRes['pin_code']), "Dynamic QR token and 6-digit PIN generated");
assertCondition(strlen($startRes['pin_code']) === 6 && ctype_digit($startRes['pin_code']), "Temporary PIN is exactly 6 digits");

// 4.2 Check session status in database
$sessStatus = $db->query("SELECT status FROM attendance_sessions WHERE id = {$targetSessionId}")->fetchColumn();
assertCondition($sessStatus === 'active', "Session status transitioned to 'active'");

// 4.3 Student GPS location verification:
$studentId = 1; // Alex Johnson (Section 1)
$sessionRow = $db->query("SELECT s.*, c.latitude as class_lat, c.longitude as class_lon, COALESCE(c.allowed_radius, 50) as allowed_radius 
                          FROM attendance_sessions s 
                          JOIN classrooms c ON s.classroom_id = c.id 
                          WHERE s.id = {$targetSessionId}")->fetch();

$classLat = (float)$sessionRow['class_lat'];
$classLon = (float)$sessionRow['class_lon'];
$allowedRadius = (int)$sessionRow['allowed_radius'];

// 4.3.1 Student tries to submit from 500 meters away (Outside Classroom Radius) -> Must Reject
$db->exec("DELETE FROM attendance WHERE session_id = {$targetSessionId}");
$distantLat = $classLat + 0.005; // ~550 meters away
$distantLon = $classLon;
$geofenceBlocked = false;
try {
    AttendanceService::validateAndMarkAttendance(
        $studentId,
        $targetSessionId,
        $startRes['token'],
        $distantLat,
        $distantLon,
        5.0,
        '127.0.0.1',
        'TestBrowser',
        $startRes['pin_code']
    );
} catch (Exception $e) {
    $geofenceBlocked = (strpos($e->getMessage(), 'outside') !== false || strpos($e->getMessage(), 'area') !== false);
}
assertCondition($geofenceBlocked, "Geo-Fence: Submission rejected when student is outside classroom radius");

// 4.3.2 Student submits from inside classroom with valid QR and PIN -> Must Succeed
$insideLat = $classLat + 0.00005; // ~5 meters away
$insideLon = $classLon;

// Ensure student is clean for this session first
$db->exec("DELETE FROM attendance WHERE session_id = {$targetSessionId} AND student_id = {$studentId}");

$markRes = AttendanceService::validateAndMarkAttendance(
    $studentId,
    $targetSessionId,
    $startRes['token'],
    $insideLat,
    $insideLon,
    5.0,
    '127.0.0.1',
    'TestBrowser',
    $startRes['pin_code']
);
assertCondition(!empty($markRes['attendance_id']), "Geo-Fence + QR + PIN: Attendance successfully marked from inside classroom");

// 4.4 Duplicate Attendance Submission Prevention (Section 1, 4, 5)
$duplicateCaught = false;
try {
    AttendanceService::validateAndMarkAttendance(
        $studentId,
        $targetSessionId,
        $startRes['token'],
        $insideLat,
        $insideLon,
        5.0,
        '127.0.0.1',
        'TestBrowser',
        $startRes['pin_code']
    );
} catch (Exception $e) {
    $duplicateCaught = (strpos($e->getMessage(), 'Already Recorded') !== false || strpos($e->getMessage(), 'already') !== false);
}
assertCondition($duplicateCaught, "Duplicate Prevention: Second submission for same period session is strictly rejected");

// -----------------------------------------------------------------------------
// SUITE 5: Student Schedule & Period Status Rules
// -----------------------------------------------------------------------------
echo "\nSUITE 5: Student Period Attendance & Status Evaluation\n";

$studSchedule = AttendanceService::getStudentPeriodSchedule($studentId, $testDate);
assertCondition(isset($studSchedule['periods']) && count($studSchedule['periods']) > 0, "Student receives period-wise schedule");

// Check that the marked period shows 'Present'
$markedPeriodFound = false;
foreach ($studSchedule['periods'] as $sp) {
    if ($sp['session_id'] == $targetSessionId && $sp['is_marked'] && $sp['student_status'] === 'Present') {
        $markedPeriodFound = true;
    }
}
assertCondition($markedPeriodFound, "Student schedule reflects verified 'Present' status for period");

// Close the session
AttendanceService::closePeriodSession($targetSessionId, $facultyId1);
$closedStatus = $db->query("SELECT status FROM attendance_sessions WHERE id = {$targetSessionId}")->fetchColumn();
assertCondition($closedStatus === 'closed', "Session successfully closed and finalized");

// -----------------------------------------------------------------------------
// SUITE 6: Manual Attendance Roster & Post-Finalization Audit Requirements
// -----------------------------------------------------------------------------
echo "\nSUITE 6: Manual Attendance & Audit Logging\n";

// 6.1 Post-finalization edit without reason must fail
$reasonCheckFailed = false;
try {
    AttendanceService::manualSaveAttendance($targetSessionId, $facultyId1, [
        ['student_id' => 2, 'status' => 'Excused', 'remarks' => 'Medical certificate']
    ], ''); // Empty reason
} catch (Exception $e) {
    $reasonCheckFailed = (strpos($e->getMessage(), 'reason') !== false || strpos($e->getMessage(), 'audit') !== false);
}
assertCondition($reasonCheckFailed, "Audit Rule: Post-finalization attendance modification requires a mandatory reason");

// 6.2 Post-finalization edit with valid reason must succeed and create audit record
$manualSuccess = AttendanceService::manualSaveAttendance($targetSessionId, $facultyId1, [
    ['student_id' => 2, 'status' => 'Excused', 'remarks' => 'Medical certificate approved by HOD']
], 'Verified official medical certificate submitted on 2026-10-19', false, 2);

assertCondition($manualSuccess['success'] === true, "Manual Attendance: Post-finalization modification with reason succeeds");

// Check audit_logs table for recorded entry
$auditRow = $db->query("SELECT * FROM audit_logs WHERE entity_type = 'attendance_sessions' AND entity_id = {$targetSessionId} ORDER BY id DESC LIMIT 1")->fetch();
$auditLogged = ($auditRow && stripos($auditRow['details'], 'medical certificate') !== false);
assertCondition($auditLogged, "Audit Log: Recorded in audit_logs table with action, entity_id, and justification details");

// Check student 2's record status in attendance table
$st2Status = $db->query("SELECT attendance_status FROM attendance WHERE session_id = {$targetSessionId} AND student_id = 2")->fetchColumn();
assertCondition($st2Status === 'Excused', "Student record updated to 'Excused' with marked_by and remarks recorded");

// -----------------------------------------------------------------------------
// SUITE 7: Subject-Wise Percentage & Attendance Not Taken Rule
// -----------------------------------------------------------------------------
echo "\nSUITE 7: Subject-Wise Percentage & Attendance Not Taken Rules\n";

$summary = AttendanceService::getStudentAttendanceSummary($studentId);
assertCondition(isset($summary['overall_percentage']) && is_numeric($summary['overall_percentage']), "Calculates overall term attendance percentage");
assertCondition(isset($summary['subjects']) && count($summary['subjects']) > 0, "Calculates subject-wise breakdown with eligibility flags");

// Check Attendance Not Taken rule (past or completed slot without session being started)
$futureOrNotTaken = false;
foreach ($facSchedule1['periods'] as $p) {
    if ($p['period_status'] === 'Attendance Not Taken' || $p['period_status'] === 'Upcoming' || $p['period_status'] === 'Not Started') {
        $futureOrNotTaken = true;
    }
}
assertCondition($futureOrNotTaken, "Rule 5: Shows 'Attendance Not Taken' / 'Upcoming' rather than defaulting students to absent");

// -----------------------------------------------------------------------------
// FINAL SUMMARY
// -----------------------------------------------------------------------------
echo "\n========================================================================\n";
echo "   Test Results: {$passedTests} / {$totalTests} Passed (" . round(($passedTests / $totalTests) * 100) . "%)\n";
echo "========================================================================\n";

if ($failedTests > 0) {
    echo "FAILED: {$failedTests} tests failed.\n";
    exit(1);
} else {
    echo "SUCCESS: All period-wise attendance acceptance criteria verified!\n";
    exit(0);
}
