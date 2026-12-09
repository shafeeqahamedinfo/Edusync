<?php
/**
 * Test Suite: EduSync Timetable Redesign Requirements
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/TimetableService.php';

$cookieJar = tempnam(sys_get_temp_dir(), 'redesign_test_');

function apiReq($method, $path, $data = [], $cookie = null) {
    global $cookieJar;
    $cFile = $cookie ?: $cookieJar;
    $url = 'http://localhost/edu' . $path;

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cFile);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    } elseif ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    }

    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['status' => $status, 'raw' => $raw, 'json' => json_decode($raw, true)];
}

function verify($title, $condition, $details = '') {
    if ($condition) {
        echo " [PASS] {$title}\n";
    } else {
        echo " [FAIL] {$title} | {$details}\n";
        exit(1);
    }
}

echo "========================================================================\n";
echo "EduSync Timetable Redesign Verification Suite\n";
echo "========================================================================\n";

$db = getDBConnection();

// 1. Database Schema
echo "\n--- 1. Database Schema Verification ---\n";
$classesTable = $db->query("SHOW TABLES LIKE 'classes'")->fetchColumn();
verify("Table 'classes' exists", !empty($classesTable));

$ttCols = $db->query("SHOW COLUMNS FROM timetables")->fetchAll(PDO::FETCH_COLUMN);
verify("timetables has 'class_id'", in_array('class_id', $ttCols));
verify("timetables has 'staff_id'", in_array('staff_id', $ttCols));
verify("timetables has 'is_published'", in_array('is_published', $ttCols));

// 2. Admin Authentication & Class Timetables API
echo "\n--- 2. Admin Class Timetables & Publication API ---\n";
$adminLogin = apiReq('POST', '/api/auth/login.php', ['username' => 'admin', 'password' => 'admin123']);
verify("Admin logged in successfully", $adminLogin['status'] === 200);

$classesRes = apiReq('GET', '/api/timetable/classes.php');
verify("GET /api/timetable/classes.php returns 200", $classesRes['status'] === 200);
verify("Class summaries contain sections list", count($classesRes['json']['data'] ?? []) >= 4);

$csea = null;
foreach ($classesRes['json']['data'] as $c) {
    if ($c['section_name'] === 'CSE-A') $csea = $c;
}
verify("CSE-A found with active periods", $csea !== null && $csea['active_periods'] == 9);

// Test Toggle Publish API
$pubRes = apiReq('POST', '/api/timetable/publish.php', ['section_id' => 1, 'is_published' => 0]);
verify("Admin unpublishing CSE-A returns 200", $pubRes['status'] === 200);

// 3. Student Timetable Strict Isolation & Publish Gate
echo "\n--- 3. Student Timetable Isolation & Publish Gate ---\n";
$studCookie = tempnam(sys_get_temp_dir(), 'test_stud_');
$studLogin = apiReq('POST', '/api/auth/login.php', ['username' => 'student', 'password' => 'student123'], $studCookie);
verify("Student logged in successfully", $studLogin['status'] === 200);

$studUnpub = apiReq('GET', '/api/timetable/student.php', [], $studCookie);
verify("Student receives unpublished notice when class is unpublished", 
    $studUnpub['status'] === 200 && ($studUnpub['json']['data']['is_published'] ?? null) === false);

// Re-publish CSE-A
$repub = apiReq('POST', '/api/timetable/publish.php', ['section_id' => 1, 'is_published' => 1]);
verify("Admin re-publishing CSE-A returns 200", $repub['status'] === 200);

$studPub = apiReq('GET', '/api/timetable/student.php', [], $studCookie);
verify("Student receives full weekly grid when published", 
    $studPub['status'] === 200 && ($studPub['json']['data']['is_published'] ?? false) === true);
verify("Student entries locked strictly to own section (CSE-A)", 
    count($studPub['json']['data']['entries'] ?? []) === 9);

// 4. Staff Timetable Periods-Only Restriction
echo "\n--- 4. Staff Timetable Periods-Only Access ---\n";
$facCookie = tempnam(sys_get_temp_dir(), 'test_fac_');
$facLogin = apiReq('POST', '/api/auth/login.php', ['username' => 'faculty', 'password' => 'faculty123'], $facCookie);
verify("Faculty logged in successfully", $facLogin['status'] === 200);

$facRes = apiReq('GET', '/api/timetable/faculty.php', [], $facCookie);
verify("GET /api/timetable/faculty.php returns 200", $facRes['status'] === 200);
$facEntries = $facRes['json']['data']['entries'] ?? [];
verify("Faculty receives only assigned teaching periods (10 slots)", count($facEntries) === 10);

$hasOtherFaculty = false;
foreach ($facEntries as $fe) {
    if ((int)$fe['faculty_id'] !== 1) $hasOtherFaculty = true;
}
verify("Zero other faculty schedules returned to staff member", !$hasOtherFaculty);

// 5. Conflict Prevention & Schedule Validation
echo "\n--- 5. Admin Conflict Prevention Engine ---\n";
$conflictRes = apiReq('POST', '/api/timetable/check-conflict.php', [
    'day_of_week'  => 'Monday',
    'start_time'   => '09:00:00',
    'end_time'     => '10:00:00',
    'faculty_id'   => 1, // Turing is already teaching at this time
    'section_id'   => 2,
    'classroom_id' => 2,
    'subject_id'   => 1
]);
verify("Faculty double-booking conflict detected before saving", 
    $conflictRes['status'] === 409 && ($conflictRes['json']['data']['conflict'] ?? false) === true);

// 6. Copy Timetable Between Classes
echo "\n--- 6. Copy Timetable Utility ---\n";
// Create a new cohort in CSE (Department 1, Semester 5) to receive the timetable
$db->exec("INSERT INTO sections (department_id, name, academic_year_id, semester_id) VALUES (1, 'CSE-Cohort-2', 2, 5)");
$targetCohortId = (int)$db->lastInsertId();

$copyRes = apiReq('POST', '/api/timetable/copy.php', [
    'source_section_id' => 1,
    'target_section_id' => $targetCohortId
]);
verify("Admin copying timetable from Section 1 to CSE-Cohort-2 succeeds", $copyRes['status'] === 200);

$copiedSlots = (int)$db->query("SELECT COUNT(*) FROM timetables WHERE section_id = {$targetCohortId}")->fetchColumn();
verify("Target class received copied periods ({$copiedSlots} slots)", $copiedSlots > 0);

// 7. Delete Entire Class Timetable
echo "\n--- 7. Delete Class Timetable Confirmation & Execution ---\n";
$delClassRes = apiReq('POST', "/api/timetable/delete.php?section_id={$targetCohortId}&action=delete_all");
verify("Admin deleting entire class timetable succeeds", $delClassRes['status'] === 200);

$slotsAfter = (int)$db->query("SELECT COUNT(*) FROM timetables WHERE section_id = {$targetCohortId}")->fetchColumn();
verify("Class timetable completely cleared for target class", $slotsAfter === 0);

// Clean up test section
$db->exec("DELETE FROM sections WHERE id = {$targetCohortId}");

// Verify original CSE-A and CSE-B timetables remain completely intact
$cseaCount = (int)$db->query("SELECT COUNT(*) FROM timetables WHERE section_id = 1")->fetchColumn();
$csebCount = (int)$db->query("SELECT COUNT(*) FROM timetables WHERE section_id = 2")->fetchColumn();
verify("Original CSE-A timetable intact (9 slots)", $cseaCount === 9);
verify("Original CSE-B timetable intact (10 slots)", $csebCount === 10);

echo "\n========================================================================\n";
echo "ALL TIMETABLE REDESIGN REQUIREMENTS VERIFIED AND PASSED (100% SUCCESS)!\n";
echo "========================================================================\n";
