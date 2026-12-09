<?php
/**
 * End-to-End HTTP Integration Test for EduSync Enhanced Attendance
 * Tests all web endpoints, cookies, sessions, and APIs over HTTP localhost
 */

function makeClient() {
    $cookieFile = tempnam(sys_get_temp_dir(), 'edusync_cookie_');
    return $cookieFile;
}

function clientRequest($cookieFile, $url, $method = 'GET', $data = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    
    $headers = [];
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if (is_array($data)) {
            $jsonData = json_encode($data);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
            $headers[] = 'Content-Type: application/json';
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
    }
    
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    
    $body = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    
    return [
        'code' => $httpCode,
        'effective_url' => $effectiveUrl,
        'body' => $body
    ];
}

echo "====================================================================\n";
echo "EduSync HTTP Web & API Integration Test Suite\n";
echo "====================================================================\n\n";

$baseUrl = 'http://localhost/edu';

// 1. Faculty Login
echo "[Step 1] Faculty Login via POST /api/auth/login.php...\n";
$facClient = makeClient();
$facLogin = clientRequest($facClient, "{$baseUrl}/api/auth/login.php", 'POST', [
    'username' => 'faculty',
    'password' => 'faculty123'
]);

$facLoginData = json_decode($facLogin['body'], true);
assert($facLogin['code'] === 200, "Faculty login HTTP status must be 200");
assert($facLoginData['success'] === true, "Faculty login success must be true");
echo "  ✓ Faculty Login OK. Username: {$facLoginData['data']['username']}, Role: {$facLoginData['data']['role']}\n";

// 2. Fetch Faculty Start Attendance Page
echo "\n[Step 2] Fetch Faculty Start Attendance HTML (/faculty/start-attendance.php)...\n";
$facStartPage = clientRequest($facClient, "{$baseUrl}/faculty/start-attendance.php", 'GET');
assert($facStartPage['code'] === 200, "Start attendance page status must be 200");
assert(strpos($facStartPage['body'], 'QR Code Attendance') !== false, "Page must display QR Code option");
assert(strpos($facStartPage['body'], 'PIN Code Attendance') !== false, "Page must display PIN Code option");
assert(strpos($facStartPage['body'], 'QR + PIN Attendance') !== false, "Page must display QR + PIN option");
assert(strpos($facStartPage['body'], 'Geo-Fence Radius') !== false, "Page must configure Geo-Fence Radius");
assert(strpos($facStartPage['body'], 'Attendance Duration') !== false, "Page must configure Attendance Duration");
echo "  ✓ Faculty Start Attendance Page UI verification OK.\n";

// 3. Faculty Create Session with PIN Attendance Method
echo "\n[Step 3] Faculty Create PIN Attendance Session via POST /api/attendance/create-session.php...\n";
$createRes = clientRequest($facClient, "{$baseUrl}/api/attendance/create-session.php", 'POST', [
    'subject_id'         => 1,
    'section_id'         => 1,
    'classroom_id'       => 1,
    'attendance_method'  => 'PIN',
    'expiration_seconds' => 60,
    'session_duration'   => 45,
    'geo_radius'         => 50
]);

$createData = json_decode($createRes['body'], true);
assert($createRes['code'] === 200, "Session creation status must be 200");
assert($createData['success'] === true, "Session creation success must be true");
$session = $createData['data'];
$sessionId = $session['session_id'] ?? $session['id'];
$sessionCode = $session['session_code'];
$generatedPin = $session['pin_code'];
assert(strlen($generatedPin) === 6 && ctype_digit($generatedPin), "Generated PIN must be 6 digits");
echo "  ✓ Created Session: {$sessionCode} (ID: {$sessionId}) with Method: PIN, 6-digit PIN: {$generatedPin}\n";

// 4. Test PIN Rotation API
echo "\n[Step 4] Faculty Rotate PIN via POST /api/attendance/rotate-pin.php...\n";
$rotRes = clientRequest($facClient, "{$baseUrl}/api/attendance/rotate-pin.php", 'POST', [
    'session_id' => $sessionId
]);
$rotData = json_decode($rotRes['body'], true);
assert($rotRes['code'] === 200, "Rotate PIN status must be 200");
assert($rotData['success'] === true, "Rotate PIN success must be true");
$newPin = $rotData['data']['pin_code'];
assert($newPin !== $generatedPin, "Rotated PIN must differ from original");
assert(strlen($newPin) === 6 && ctype_digit($newPin), "Rotated PIN must be 6 digits");
echo "  ✓ Rotated PIN from {$generatedPin} to: {$newPin}\n";

// 5. Student Login
echo "\n[Step 5] Student Login via POST /api/auth/login.php...\n";
$studClient = makeClient();
$studLogin = clientRequest($studClient, "{$baseUrl}/api/auth/login.php", 'POST', [
    'username' => 'student',
    'password' => 'student123'
]);
$studLoginData = json_decode($studLogin['body'], true);
assert($studLogin['code'] === 200, "Student login HTTP status must be 200");
assert($studLoginData['success'] === true, "Student login success must be true");
echo "  ✓ Student Login OK. Username: {$studLoginData['data']['username']}\n";

// 6. Student Query Session Status API
echo "\n[Step 6] Student Check Active Session Status via GET /api/attendance/status.php...\n";
$statusRes = clientRequest($studClient, "{$baseUrl}/api/attendance/status.php?session_id={$sessionId}", 'GET');
$statusData = json_decode($statusRes['body'], true);
assert($statusRes['code'] === 200, "Status query HTTP code must be 200");
assert($statusData['success'] === true, "Status query must be successful");
assert($statusData['data']['session']['attendance_method'] === 'PIN', "Status must reflect PIN method");
echo "  ✓ Active Session Status verified: Method = {$statusData['data']['session']['attendance_method']}\n";

// 7. Student Pre-Validate PIN API
echo "\n[Step 7] Student Pre-Validate PIN via POST /api/attendance/validate-pin.php...\n";
// Wrong PIN
$wrongPinRes = clientRequest($studClient, "{$baseUrl}/api/attendance/validate-pin.php", 'POST', [
    'session_id' => $sessionId,
    'pin_code'   => '000000'
]);
$wrongPinData = json_decode($wrongPinRes['body'], true);
assert($wrongPinData['success'] === false, "Wrong PIN should fail");
echo "  -> Wrong PIN correctly rejected: {$wrongPinData['message']}\n";

// Correct PIN
$validPinRes = clientRequest($studClient, "{$baseUrl}/api/attendance/validate-pin.php", 'POST', [
    'session_id' => $sessionId,
    'pin_code'   => $newPin
]);
$validPinData = json_decode($validPinRes['body'], true);
assert($validPinData['success'] === true, "Correct PIN must succeed pre-validation");
echo "  ✓ Correct PIN pre-validation OK. Response message: {$validPinData['message']}\n";

// 8. Student Submit PIN Attendance with Outside GPS Coordinates (Geo-Fence Rejection)
echo "\n[Step 8] Student Mark Attendance Outside Classroom Geo-Fence...\n";
$outLat = 12.973300; // ~190 meters away
$outLon = 77.594600;
$outMarkRes = clientRequest($studClient, "{$baseUrl}/api/attendance/mark.php", 'POST', [
    'session_id'   => $sessionId,
    'pin_code'     => $newPin,
    'latitude'     => $outLat,
    'longitude'    => $outLon,
    'gps_accuracy' => 8.0
]);
$outMarkData = json_decode($outMarkRes['body'], true);
assert($outMarkData['success'] === false, "Outside mark must fail");
assert(strpos($outMarkData['message'], 'outside the permitted classroom area') !== false, "Message must mention outside area");
echo "  ✓ Outside Geo-Fence correctly rejected: {$outMarkData['message']}\n";

// 9. Student Submit PIN Attendance with Inside GPS Coordinates (Successful Attendance Marking)
echo "\n[Step 9] Student Mark Attendance Inside Classroom Geo-Fence...\n";
$inLat = 12.971650; // Inside perimeter (~6.99 meters)
$inLon = 77.594600;
$inMarkRes = clientRequest($studClient, "{$baseUrl}/api/attendance/mark.php", 'POST', [
    'session_id'   => $sessionId,
    'pin_code'     => $newPin,
    'latitude'     => $inLat,
    'longitude'    => $inLon,
    'gps_accuracy' => 8.0
]);
$inMarkData = json_decode($inMarkRes['body'], true);
assert($inMarkRes['code'] === 200, "Mark attendance HTTP status must be 200");
assert($inMarkData['success'] === true, "Mark attendance success must be true");
assert($inMarkData['data']['attendance_status'] === 'Present', "Status must be Present");
assert($inMarkData['data']['pin_verified'] === 'YES', "PIN Verified must be YES");
assert($inMarkData['data']['geo_verified'] === 'YES', "Geo Verified must be YES");
echo "  ✓ Student Marked Attendance Successfully: PIN Verified = YES, Geo Verified = YES, Status = {$inMarkData['data']['attendance_status']}\n";

// 10. Student Attempt Duplicate Attendance
echo "\n[Step 10] Student Attempt Duplicate Attendance Submission...\n";
$dupMarkRes = clientRequest($studClient, "{$baseUrl}/api/attendance/mark.php", 'POST', [
    'session_id'   => $sessionId,
    'pin_code'     => $newPin,
    'latitude'     => $inLat,
    'longitude'    => $inLon,
    'gps_accuracy' => 8.0
]);
$dupMarkData = json_decode($dupMarkRes['body'], true);
assert($dupMarkData['success'] === false, "Duplicate mark must fail");
assert(strpos($dupMarkData['message'], 'Attendance Already Recorded') !== false, "Message must indicate duplicate");
echo "  ✓ Duplicate attendance caught and rejected as expected: {$dupMarkData['message']}\n";

// 11. Student Attendance History View
echo "\n[Step 11] Fetch Student Attendance History (/student/attendance.php)...\n";
$studHist = clientRequest($studClient, "{$baseUrl}/student/attendance.php", 'GET');
assert($studHist['code'] === 200, "Student attendance history status must be 200");
assert(strpos($studHist['body'], 'Web Architecture') !== false, "History must show subject");
assert(strpos($studHist['body'], 'PIN') !== false, "History must show PIN method badge");
echo "  ✓ Student Attendance History displays recorded PIN attendance record.\n";

// 12. Faculty Attendance Report & CSV Export
echo "\n[Step 12] Fetch Faculty Attendance Report & Export CSV...\n";
$facReport = clientRequest($facClient, "{$baseUrl}/faculty/attendance.php", 'GET');
assert($facReport['code'] === 200, "Faculty attendance report status must be 200");
assert(strpos($facReport['body'], 'PIN Count') !== false, "Report must display PIN Count stats");
assert(strpos($facReport['body'], 'Export CSV') !== false, "Report must include Export CSV button");

$csvExport = clientRequest($facClient, "{$baseUrl}/api/reports/export-csv.php?type=attendance", 'GET');
assert($csvExport['code'] === 200, "CSV export HTTP status must be 200");
assert(strpos($csvExport['body'], 'Attendance Method') !== false, "CSV must contain Attendance Method column");
assert(strpos($csvExport['body'], 'QR Verified') !== false, "CSV must contain QR Verified column");
assert(strpos($csvExport['body'], 'PIN Verified') !== false, "CSV must contain PIN Verified column");
echo "  ✓ Faculty Attendance Report & CSV Export verified with all required columns.\n";

// 13. Test Dual-Factor QR + PIN Attendance Flow
echo "\n[Step 13] Faculty Create Dual Factor QR + PIN Session...\n";
$qrPinRes = clientRequest($facClient, "{$baseUrl}/api/attendance/create-session.php", 'POST', [
    'subject_id'         => 1,
    'section_id'         => 1,
    'classroom_id'       => 1,
    'attendance_method'  => 'QR_PIN',
    'expiration_seconds' => 60,
    'session_duration'   => 30,
    'geo_radius'         => 50
]);
$qrPinData = json_decode($qrPinRes['body'], true);
$dualSession = $qrPinData['data'];
$dualSessionId = $dualSession['session_id'] ?? $dualSession['id'];
$dualToken = $dualSession['token'];
$dualPin = $dualSession['pin_code'];
echo "  -> Created QR_PIN Session: ID={$dualSessionId}, Token=" . substr($dualToken, 0, 10) . "..., PIN={$dualPin}\n";

// Student 3 Login (Liam Chen)
$stud3Client = makeClient();
$stud3Login = clientRequest($stud3Client, "{$baseUrl}/api/auth/login.php", 'POST', [
    'username' => 'REG2026003',
    'password' => 'student123'
]);
assert($stud3Login['code'] === 200, "Student 3 login must succeed");

// Mark Student 3 with both QR token + 6-digit PIN + GPS
$dualMark = clientRequest($stud3Client, "{$baseUrl}/api/attendance/mark.php", 'POST', [
    'session_id'   => $dualSessionId,
    'qr_token'     => $dualToken,
    'pin_code'     => $dualPin,
    'latitude'     => $inLat,
    'longitude'    => $inLon,
    'gps_accuracy' => 8.0
]);
$dualMarkData = json_decode($dualMark['body'], true);
assert($dualMark['code'] === 200, "Dual mark HTTP status must be 200");
assert($dualMarkData['success'] === true, "Dual mark must succeed");
assert($dualMarkData['data']['qr_verified'] === 'YES', "QR must be verified");
assert($dualMarkData['data']['pin_verified'] === 'YES', "PIN must be verified");
assert($dualMarkData['data']['geo_verified'] === 'YES', "Geo must be verified");
echo "  ✓ Dual Security (QR + PIN) Student Attendance Marked Successfully!\n";

// Cleanup temp cookies
@unlink($facClient);
@unlink($studClient);
@unlink($stud3Client);

echo "\n====================================================================\n";
echo "ALL HTTP & WEB INTEGRATION TESTS PASSED (100% COMPLETE & VERIFIED)\n";
echo "====================================================================\n";
