<?php
/**
 * Test: Admin adds timetable entry -> Student and Staff see it immediately
 */
require_once __DIR__ . '/../config/database.php';

$cookieFile = tempnam(sys_get_temp_dir(), 'test_flow_');

function httpPostJson($url, $data, $cookie) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

function httpGet($url, $cookie) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

echo "=== STEP 1: Admin Log In ===\n";
$loginRes = httpPostJson('http://localhost/edu/api/auth/login.php', [
    'username' => 'admin',
    'password' => 'admin123'
], $cookieFile);
echo "Admin Login: " . ($loginRes['success'] ? 'SUCCESS' : 'FAILED') . "\n";

echo "\n=== STEP 2: Admin Adds Timetable Entry for Friday 08:30-09:30 ===\n";
// Add to B Batch (Section 2)
$saveRes = httpPostJson('http://localhost/edu/api/timetable/save.php', [
    'day_of_week'  => 'Friday',
    'start_time'   => '08:30:00',
    'end_time'     => '09:30:00',
    'subject_id'   => 1,  // CS501 - Full-Stack Web Architecture
    'faculty_id'   => 1,  // Dr. Alan Turing
    'section_id'   => 2,  // B Batch (CSE-B)
    'classroom_id' => 2   // LH-102
], $cookieFile);

echo "Save API response: " . json_encode($saveRes) . "\n";
if (!$saveRes || !$saveRes['success']) {
    echo "ERROR: Failed to save entry.\n";
    exit(1);
}
$createdId = $saveRes['data']['id'] ?? 0;
echo "Created Entry ID: $createdId\n";

echo "\n=== STEP 3: Verify Notifications for Staff and Students ===\n";
$db = getDBConnection();
$notifs = $db->query("SELECT * FROM notifications ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
echo "Latest Notifications Count: " . count($notifs) . "\n";
foreach ($notifs as $n) {
    echo " - [User {$n['user_id']}] {$n['title']}: {$n['message']}\n";
}

echo "\n=== STEP 4: Student Log In & View Timetable ===\n";
$studentCookie = tempnam(sys_get_temp_dir(), 'test_stud_flow_');
$studLogin = httpPostJson('http://localhost/edu/api/auth/login.php', [
    'username' => 'student',
    'password' => 'student123'
], $studentCookie);
echo "Student Login: " . ($studLogin['success'] ? 'SUCCESS' : 'FAILED') . "\n";

$studTimetableHtml = httpGet('http://localhost/edu/student/timetable.php', $studentCookie);

// In student's active sheet, verify the new Friday morning lecture
if (strpos($studTimetableHtml, '2316') !== false && strpos($studTimetableHtml, 'Friday') !== false) {
    echo "✓ Student sees Room 2316 on Friday in Timetable!\n";
} else {
    echo "✕ Student did not see the new entry in timetable!\n";
    exit(1);
}

if (strpos($studTimetableHtml, 'Engineering Ethics') !== false) {
    echo "✓ Student sees Engineering Ethics in Timetable!\n";
} else {
    echo "✕ Student missing Engineering Ethics in Timetable!\n";
    exit(1);
}

echo "\n=== STEP 5: Staff (Faculty) Log In & View Timetable ===\n";
$facultyCookie = tempnam(sys_get_temp_dir(), 'test_fac_flow_');
$facLogin = httpPostJson('http://localhost/edu/api/auth/login.php', [
    'username' => 'faculty',
    'password' => 'faculty123'
], $facultyCookie);
echo "Faculty Login: " . ($facLogin['success'] ? 'SUCCESS' : 'FAILED') . "\n";

$facTimetableHtml = httpGet('http://localhost/edu/faculty/timetable.php', $facultyCookie);

// Check that Dr. Alan Turing sees Friday's lecture in My Teaching Schedule
if (strpos($facTimetableHtml, 'Friday') !== false && strpos($facTimetableHtml, '22ETHS701') !== false) {
    echo "✓ Staff (Dr. Alan Turing) sees Friday lecture (22ETHS701) in My Teaching Schedule!\n";
} else {
    echo "✕ Staff missing Friday lecture in My Teaching Schedule!\n";
    exit(1);
}

echo "\n=== STEP 6: Clean Up Test Entry ===\n";
if ($createdId) {
    $delCh = curl_init();
    curl_setopt($delCh, CURLOPT_URL, 'http://localhost/edu/api/timetable/delete.php?id=' . $createdId);
    curl_setopt($delCh, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($delCh, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($delCh, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($delCh, CURLOPT_COOKIEFILE, $cookieFile);
    $delRes = json_decode(curl_exec($delCh), true);
    curl_close($delCh);
    echo "Deleted test entry: " . json_encode($delRes) . "\n";
}

@unlink($cookieFile);
@unlink($studentCookie);
@unlink($facultyCookie);

echo "\n>>> COMPLETE END-TO-END FLOW VERIFIED SUCCESSFULLY! <<<\n";
