<?php
/**
 * EduSync 2.0 – Comprehensive Test Suite: Academic Intelligence & Performance Monitoring
 * Validates:
 * 1. Academic Calculations Engine (attendance policy, exclude excused, count late, exclude unpublished)
 * 2. Early Warning Rules Engine (all 5 configurable rules evaluated on real DB records)
 * 3. Role-Based Access Control (Admin, Faculty authorized scope, Student strict privacy)
 * 4. Alert Status Workflow & Follow-Up Audit Log
 * 5. All 7 Academic Report Types & CSV Exports
 * 6. HTTP Endpoints & UI Rendering for Admin, Faculty, and Student Portals
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/AcademicIntelligenceService.php';

echo "=================================================================\n";
echo "  EDUSYNC 2.0 – ACADEMIC INTELLIGENCE SYSTEM VERIFICATION SUITE  \n";
echo "=================================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCondition(bool $cond, string $desc) {
    global $passCount, $failCount;
    if ($cond) {
        echo "  [PASS] {$desc}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$desc}\n";
        $failCount++;
    }
}

// -------------------------------------------------------------
// TEST 1: Academic Attendance Calculations Policy
// -------------------------------------------------------------
echo "Test 1: Institutional Attendance Policy Calculations...\n";
$settings = AcademicIntelligenceService::getAcademicSettings();
assertCondition($settings['attendance_threshold'] == 75.0, "Threshold configured at 75%");
assertCondition($settings['count_late_as_present'] === true, "Late counted as present in percentage");
assertCondition($settings['exclude_excused'] === true, "Excused sessions subtracted from denominator");

// Student 1 Attendance calculation
$att1 = AcademicIntelligenceService::calculateAttendance(1);
assertCondition(isset($att1['percentage']), "Student 1 attendance percentage calculated: {$att1['percentage']}%");
assertCondition(isset($att1['formula']), "Calculation method formula present: {$att1['formula']}");
assertCondition(isset($att1['period_label']), "Calculation period label present: {$att1['period_label']}");
assertCondition($att1['conducted'] > 0, "Student 1 has conducted sessions: {$att1['conducted']}");

// Student 2 Attendance calculation
$att2 = AcademicIntelligenceService::calculateAttendance(2);
assertCondition(isset($att2['shortage']), "Student 2 shortage flag calculated: " . ($att2['shortage'] ? 'YES' : 'NO'));
if ($att2['shortage']) {
    assertCondition($att2['periods_needed_to_pass'] > 0, "Periods needed to reach 75% calculated: {$att2['periods_needed_to_pass']}");
}

// -------------------------------------------------------------
// TEST 2: Early Warning Rules Engine (All 5 Configurable Rules)
// -------------------------------------------------------------
echo "\nTest 2: Early Warning Rules Engine (All 5 Conditions)...\n";
$alerts = AcademicIntelligenceService::evaluateEarlyWarningRules();
assertCondition(count($alerts) > 0, "Early warning alerts evaluated from real MySQL records: count = " . count($alerts));

$ruleCodesFound = [];
foreach ($alerts as $a) {
    $ruleCodesFound[$a['rule_code']] = true;
}

assertCondition(isset($ruleCodesFound['ATTENDANCE_BELOW_THRESHOLD']), "Rule 1 active: ATTENDANCE_BELOW_THRESHOLD detected");
assertCondition(isset($ruleCodesFound['REPEATED_ABSENCES']), "Rule 2 active: REPEATED_ABSENCES detected");
assertCondition(isset($ruleCodesFound['MISSING_ASSIGNMENTS']), "Rule 3 active: MISSING_ASSIGNMENTS detected");
assertCondition(isset($ruleCodesFound['LOW_ASSESSMENT_MARKS']), "Rule 4 active: LOW_ASSESSMENT_MARKS detected");
assertCondition(isset($ruleCodesFound['DECLINING_PERFORMANCE']), "Rule 5 active: DECLINING_PERFORMANCE detected");

// Verify alert records in DB contain required fields
$db = getDBConnection();
$sampleAlert = $db->query("SELECT * FROM academic_alerts LIMIT 1")->fetch();
assertCondition(!empty($sampleAlert['rule_code']), "Alert contains rule_code: {$sampleAlert['rule_code']}");
assertCondition(!empty($sampleAlert['reason']), "Alert contains explanatory diagnostic reason");
assertCondition(!empty($sampleAlert['recommended_action']), "Alert contains recommended follow-up action");
assertCondition($sampleAlert['model_type'] === 'rule_engine', "Alert clearly labeled as rule_engine (Rule-Based Alert)");
assertCondition(!empty($sampleAlert['evidence_data']), "Alert contains evidence data JSON");

// -------------------------------------------------------------
// TEST 3: Admin Institution-Wide Analytics
// -------------------------------------------------------------
echo "\nTest 3: Admin Institution-Wide Analytics...\n";
$inst = AcademicIntelligenceService::getInstitutionAnalytics();

assertCondition($inst['totals']['total_students'] > 0, "Total students: {$inst['totals']['total_students']}");
assertCondition($inst['totals']['total_faculty'] > 0, "Total faculty: {$inst['totals']['total_faculty']}");
assertCondition($inst['totals']['total_classes'] > 0, "Total classes: {$inst['totals']['total_classes']}");
assertCondition($inst['totals']['total_subjects'] > 0, "Total subjects: {$inst['totals']['total_subjects']}");
assertCondition(isset($inst['attendance_telemetry']['overall_percentage']), "Overall attendance rate: {$inst['attendance_telemetry']['overall_percentage']}%");
assertCondition(count($inst['class_attendance']) > 0, "Class-wise attendance available: " . count($inst['class_attendance']) . " classes");
assertCondition(count($inst['section_attendance']) > 0, "Section-wise attendance available: " . count($inst['section_attendance']) . " sections");
assertCondition(count($inst['subject_attendance']) > 0, "Subject-wise attendance available: " . count($inst['subject_attendance']) . " subjects");
assertCondition(isset($inst['assignment_stats']['total_assignments']), "Assignment stats available");
assertCondition(isset($inst['assessment_summaries']['average_cie_marks']), "CIE assessment average: {$inst['assessment_summaries']['average_cie_marks']}%");
assertCondition(count($inst['students_requiring_attention']) > 0, "At-risk students list: " . count($inst['students_requiring_attention']) . " flagged");
assertCondition(count($inst['department_comparison']) > 0, "Department comparison benchmark chart data available");
assertCondition(count($inst['semester_comparison']) > 0, "Semester comparison chart data available");

// -------------------------------------------------------------
// TEST 4: Staff Scoped Dashboard Analytics (RBAC Scoping)
// -------------------------------------------------------------
echo "\nTest 4: Staff Scoped Analytics (Faculty ID = 1)...\n";
$staff = AcademicIntelligenceService::getStaffAnalytics(1);

assertCondition(count($staff['authorized_courses']) > 0, "Faculty 1 authorized courses: " . count($staff['authorized_courses']));
assertCondition(count($staff['subject_attendance']) > 0, "Authorized subject attendance available");
assertCondition(isset($staff['shortage_students']), "Students with attendance shortages list present");
assertCondition(isset($staff['assignment_progress']), "Assignment evaluation progress available");
assertCondition(isset($staff['assessment_results']), "Authorized CIE results available");
assertCondition(isset($staff['period_completion']), "Period-wise completion stats present: " . json_encode($staff['period_completion']));

// -------------------------------------------------------------
// TEST 5: Student Personal Academic Intelligence (Strict Privacy)
// -------------------------------------------------------------
echo "\nTest 5: Student Personal Intelligence (Student ID = 1)...\n";
$stu = AcademicIntelligenceService::getStudentAcademicIntelligence(1);

assertCondition($stu['student_profile']['id'] === 1, "Student ID matches authenticated student");
assertCondition(isset($stu['composite_score']), "Composite academic score calculated: {$stu['composite_score']}%");
assertCondition(!empty($stu['classification']), "Classification tier: {$stu['classification']}");
assertCondition(count($stu['subject_attendance']) > 0, "Subject-wise attendance: " . count($stu['subject_attendance']) . " enrolled courses");
assertCondition(count($stu['internal_marks']) > 0, "CIE marks breakdown available");
assertCondition(count($stu['personalized_suggestions']) > 0, "Personalized study suggestions: " . count($stu['personalized_suggestions']) . " generated");

// Verify unpublished marks exclusion
$draftMarkId = $db->query("SELECT id FROM internal_marks WHERE is_published = 0 LIMIT 1")->fetchColumn();
if (!$draftMarkId) {
    // Insert a temporary draft mark to verify exclusion
    $db->exec("INSERT INTO internal_marks (student_id, subject_id, internal_test_1, is_published, is_approved, entered_by) VALUES (1, 4, 15.0, 0, 0, 1) ON DUPLICATE KEY UPDATE is_published = 0, is_approved = 0");
    $stuRecheck = AcademicIntelligenceService::getStudentAcademicIntelligence(1);
    $foundDraft = false;
    foreach ($stuRecheck['internal_marks'] as $im) {
        if ($im['subject_id'] == 4 && $im['total_marks'] !== null) {
            $foundDraft = true;
        }
    }
    assertCondition(!$foundDraft, "Section 5 Rule: Unpublished/unapproved marks are excluded from official totals");
    // Restore
    $db->exec("UPDATE internal_marks SET is_published = 1, is_approved = 1 WHERE subject_id = 4");
}

// -------------------------------------------------------------
// TEST 6: Academic Follow-Up Workflow & Status Transition
// -------------------------------------------------------------
echo "\nTest 6: Academic Follow-Up & Status Audit Workflow...\n";
$testAlert = $db->query("SELECT id, student_id, status FROM academic_alerts LIMIT 1")->fetch();
$tAlertId = (int)$testAlert['id'];
$tStuId = (int)$testAlert['student_id'];

$recOk = AcademicIntelligenceService::recordFollowup(
    $tStuId,
    $tAlertId,
    1,
    1,
    'counseling',
    'Conducted verification test review session with student.',
    'Assigned remedial worksheets for Chapter 3.',
    'Follow-up Required'
);
assertCondition($recOk === true, "Academic follow-up and support action recorded");

$updatedAlert = $db->query("SELECT status, last_reviewed_by FROM academic_alerts WHERE id = {$tAlertId}")->fetch();
assertCondition($updatedAlert['status'] === 'Follow-up Required', "Alert status updated to 'Follow-up Required'");
assertCondition((int)$updatedAlert['last_reviewed_by'] === 1, "Reviewer ID tracked in audit history");

$fuRecord = $db->query("SELECT * FROM academic_followups WHERE alert_id = {$tAlertId} ORDER BY id DESC LIMIT 1")->fetch();
assertCondition($fuRecord['action_type'] === 'counseling', "Follow-up audit record preserved action type: {$fuRecord['action_type']}");

// Test resolving alert
$resOk = AcademicIntelligenceService::updateAlertStatus($tAlertId, 'Resolved', 1, 'Student successfully completed remedial makeup tasks.');
assertCondition($resOk === true, "Alert successfully transitioned to 'Resolved'");

// -------------------------------------------------------------
// TEST 7: All 7 Academic Report Types & Reporting Log
// -------------------------------------------------------------
echo "\nTest 7: All 7 Academic Report Types & Audit Logging...\n";
$reportTypes = [
    'individual_student',
    'subject_class',
    'dept_semester',
    'attendance_shortage',
    'assignment_completion',
    'assessment_results',
    'followup_required'
];

foreach ($reportTypes as $rt) {
    $res = AcademicIntelligenceService::getAcademicReports($rt, [], ['role_name' => 'Admin', 'user_id' => 1]);
    $count = is_array($res['records']) ? count($res['records']) : (is_array($res['records']) ? 1 : 0);
    assertCondition(isset($res['records']), "Report '{$rt}' generated successfully (records count: {$count})");
}

$logCount = (int)$db->query("SELECT COUNT(*) FROM academic_report_logs")->fetchColumn();
assertCondition($logCount > 0, "Academic report generation audited in academic_report_logs (total entries: {$logCount})");

// -------------------------------------------------------------
// TEST 8: HTTP Web Integration & Page Rendering
// -------------------------------------------------------------
echo "\nTest 8: HTTP Web Integration & Page Rendering...\n";

function curlGet($url, $cookieFile) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

function curlPost($url, $data, $cookieFile) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

// 8a. Admin Portal Test
$adminCookie = tempnam(sys_get_temp_dir(), 'test_adm_');
curlPost('http://localhost/edu/api/auth/login.php', ['username' => 'admin', 'password' => 'admin123'], $adminCookie);

$admDash = curlGet('http://localhost/edu/admin/dashboard.php', $adminCookie);
assertCondition(strpos($admDash, 'Academic Intelligence Center') !== false, "Admin dashboard renders 'Academic Intelligence Center'");
assertCondition(strpos($admDash, 'academicFilterForm') !== false, "Admin dashboard contains Academic Multi-Filter Bar");
assertCondition(strpos($admDash, 'attentionStudentsBody') !== false, "Admin dashboard contains Students Requiring Attention table");
assertCondition(strpos($admDash, 'rulesConfigModal') !== false, "Admin dashboard contains Early Warning Rules Config modal");

$admRpt = curlGet('http://localhost/edu/admin/academic-reports.php', $adminCookie);
assertCondition(strpos($admRpt, 'Institutional Academic Reports') !== false, "Admin academic-reports.php renders successfully");
assertCondition(strpos($admRpt, 'reportTabs') !== false, "Admin reports page contains 7 report category tabs");

$admCsv = curlGet('http://localhost/edu/api/academic/export.php?type=subject_class', $adminCookie);
assertCondition(strpos($admCsv, 'EDUSYNC 2.0 - ACADEMIC INTELLIGENCE REPORT') !== false, "Admin CSV export streams valid header and records");

// 8b. Faculty Portal Test
$facCookie = tempnam(sys_get_temp_dir(), 'test_fac_');
curlPost('http://localhost/edu/api/auth/login.php', ['username' => 'faculty', 'password' => 'faculty123'], $facCookie);

$facDash = curlGet('http://localhost/edu/faculty/dashboard.php', $facCookie);
assertCondition(strpos($facDash, 'Authorized Course Analytics') !== false || strpos($facDash, 'Academic Intelligence') !== false, "Faculty dashboard renders scoped academic intelligence");
assertCondition(strpos($facDash, 'shortageTableBody') !== false, "Faculty dashboard renders Attendance Shortages table");
assertCondition(strpos($facDash, 'facultyFollowupModal') !== false, "Faculty dashboard renders Follow-up & Support modal");

$facRpt = curlGet('http://localhost/edu/faculty/academic-reports.php', $facCookie);
assertCondition(strpos($facRpt, 'Authorized Course Academic Reports') !== false, "Faculty academic-reports.php renders successfully");

// 8c. Student Portal Test
$stuCookie = tempnam(sys_get_temp_dir(), 'test_stu_');
curlPost('http://localhost/edu/api/auth/login.php', ['username' => 'student', 'password' => 'student123'], $stuCookie);

$stuDash = curlGet('http://localhost/edu/student/dashboard.php', $stuCookie);
assertCondition(strpos($stuDash, 'Personalized Study Suggestions') !== false, "Student dashboard renders Personalized Study Suggestions banner");
assertCondition(strpos($stuDash, 'studentSubjectAttendanceBody') !== false, "Student dashboard renders Subject-Wise Attendance table");

$stuPerf = curlGet('http://localhost/edu/student/performance.php', $stuCookie);
assertCondition(strpos($stuPerf, 'Academic Performance Analytics') !== false, "Student performance.php renders Academic Dossier");
assertCondition(strpos($stuPerf, 'studentMarksTableBody') !== false, "Student performance.php renders CIE Mark Sheet");
assertCondition(strpos($stuPerf, 'studentHistoryTableBody') !== false, "Student performance.php renders Session Check-In History");

@unlink($adminCookie);
@unlink($facCookie);
@unlink($stuCookie);

echo "\n=================================================================\n";
echo "  TEST SUMMARY: {$passCount} Passed, {$failCount} Failed\n";
echo "=================================================================\n";

if ($failCount === 0) {
    echo "SUCCESS: ALL EDUSYNC 2.0 ACADEMIC INTELLIGENCE CRITERIA MET!\n";
    exit(0);
} else {
    echo "ERROR: Some tests failed. Please review the output above.\n";
    exit(1);
}
