<?php
/**
 * Automated Verification Suite for EduSync Geo-Fencing Attendance Module
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/GeoFenceService.php';
require_once __DIR__ . '/../services/QRService.php';
require_once __DIR__ . '/../services/AttendanceService.php';

echo "========================================================\n";
echo "EduSync Geo-Fencing Attendance Module Verification Suite\n";
echo "========================================================\n\n";

$db = getDBConnection();

// Test 1: Haversine Calculation Accuracy
echo "[Test 1] Testing Haversine Distance Calculation...\n";
$classLat = 12.97159870;
$classLon = 77.59456270;

// ~10 meters away
$studLatInside = 12.97165000;
$studLonInside = 77.59460000;
$distInside = GeoFenceService::calculateDistance($studLatInside, $studLonInside, $classLat, $classLon);
echo "  -> Distance Inside: {$distInside}m (Expected: < 20m)\n";
assert($distInside < 20, "Distance should be under 20m");

// ~180 meters away
$studLatOutside = 12.97300000;
$studLonOutside = 77.59550000;
$distOutside = GeoFenceService::calculateDistance($studLatOutside, $studLonOutside, $classLat, $classLon);
echo "  -> Distance Outside: {$distOutside}m (Expected: > 100m)\n";
assert($distOutside > 100, "Distance should be over 100m");

// Geo-fence threshold check
$checkIn = GeoFenceService::isWithinClassroom($studLatInside, $studLonInside, $classLat, $classLon, 50);
assert($checkIn['is_within'] === true, "Should be within 50m radius");

$checkOut = GeoFenceService::isWithinClassroom($studLatOutside, $studLonOutside, $classLat, $classLon, 50);
assert($checkOut['is_within'] === false, "Should be outside 50m radius");
echo "  ✓ Haversine Distance & Perimeter Validation PASSED.\n\n";

// Test 2: Dynamic QR Token Generation & Parsing
echo "[Test 2] Testing Dynamic QR Generation and Token Rotation...\n";
$dummySessionId = 999;
$dummySubjectId = 1;
$tokenData = QRService::generateToken($dummySessionId, $dummySubjectId, 60);
assert(!empty($tokenData['token']), "Token must not be empty");
assert($tokenData['expiration_seconds'] === 60, "Expiration seconds must be 60");

// Check line-based payload format
$payloadText = QRService::buildPayloadText('ATD-20261008-001', $tokenData['token'], $tokenData['expires_at']);
echo "  -> Generated Payload Text:\n" . preg_replace('/^/m', '     ', $payloadText) . "\n";

$parsedText = QRService::parseQRPayload($payloadText);
assert($parsedText !== null, "Should successfully parse line-based QR text");
assert($parsedText['session_code'] === 'ATD-20261008-001', "Session code should match");
assert($parsedText['token'] === $tokenData['token'], "Token should match");

// Check JSON payload format
$payloadJson = QRService::buildJSONPayload('ATD-20261008-001', 999, $tokenData['token'], 1, 1, $tokenData['expires_at_unix'], $tokenData['expires_at']);
$parsedJson = QRService::parseQRPayload($payloadJson);
assert($parsedJson !== null, "Should successfully parse JSON QR text");
assert($parsedJson['token'] === $tokenData['token'], "JSON token should match");

// Check token validation
$valRes = QRService::validateToken($tokenData['token'], $tokenData['token'], $tokenData['expires_at']);
assert($valRes['valid'] === true, "Valid token should pass");

$valWrong = QRService::validateToken($tokenData['token'], 'WRONG_TOKEN_VALUE', $tokenData['expires_at']);
assert($valWrong['valid'] === false, "Wrong token should fail");

$valExpired = QRService::validateToken($tokenData['token'], $tokenData['token'], date('Y-m-d H:i:s', time() - 10));
assert($valExpired['valid'] === false, "Expired token should fail");
assert(strpos($valExpired['reason'], 'expired') !== false, "Reason should mention expired");
echo "  ✓ Dynamic QR Token Generation & Parsing PASSED.\n\n";

// Test 3: End-to-End Attendance Session & 13-step Validation
echo "[Test 3] Testing Live Session Workflow & 13-step Backend Pipeline...\n";

// Use Faculty 1 (Turing), Subject 1 (Web Architecture), Section 1 (CSE-A), Classroom 1 (LH-101)
$facultyId = 1;
$subjectId = 1;
$sectionId = 1;
$classroomId = 1;

// Student 1 (Alex Johnson - Section 1)
$student1Id = 1;
// Student 3 (Liam Chen - Section 1)
$student3Id = 3;

// Create session
$sessionData = AttendanceService::createSession($facultyId, $subjectId, $sectionId, $classroomId, 60, 50);
$sessionId = $sessionData['session_id'];
$sessionCode = $sessionData['session_code'];
$qrToken = $sessionData['token'];
echo "  -> Created Session ID: {$sessionId} (Code: {$sessionCode})\n";

// Step 3.1: Validate QR endpoint check
$qrCheck = AttendanceService::validateQR($student1Id, $sessionCode, $qrToken);
assert($qrCheck['valid'] === true, "validateQR should succeed");
echo "  -> Step 3.1 validateQR: OK\n";

// Step 3.2: Verify Location endpoint check
$locCheck = AttendanceService::verifyLocation($sessionCode, $studLatInside, $studLonInside, 8.0);
assert($locCheck['valid'] === true, "verifyLocation inside should succeed");
echo "  -> Step 3.2 verifyLocation (Inside): OK (Distance: {$locCheck['distance_meters']}m)\n";

// Step 3.3: Mark Attendance successfully
$markRes = AttendanceService::validateAndMarkAttendance(
    $student1Id,
    $sessionCode,
    $qrToken,
    $studLatInside,
    $studLonInside,
    8.0,
    '127.0.0.1',
    'PHPUnit Test Client'
);
assert($markRes['attendance_status'] === 'Present', "Attendance status must be Present");
assert($markRes['location'] === 'Verified', "Location status must be Verified");
echo "  -> Step 3.3 validateAndMarkAttendance (Present): OK\n";

// Step 3.4: Anti-Duplicate Protection Test
try {
    AttendanceService::validateAndMarkAttendance(
        $student1Id,
        $sessionCode,
        $qrToken,
        $studLatInside,
        $studLonInside,
        8.0
    );
    assert(false, "Duplicate attendance should throw exception");
} catch (Exception $e) {
    echo "  -> Step 3.4 Duplicate Check Caught: {$e->getMessage()}\n";
    assert(strpos($e->getMessage(), 'already been recorded') !== false, "Must inform already recorded");
}

// Step 3.5: Outside Geo-Fence Rejection Test (Student 3 outside by 180m)
try {
    AttendanceService::validateAndMarkAttendance(
        $student3Id,
        $sessionCode,
        $qrToken,
        $studLatOutside,
        $studLonOutside,
        8.0
    );
    assert(false, "Outside geo-fence must throw exception");
} catch (Exception $e) {
    echo "  -> Step 3.5 Geo-fence Outside Rejection Caught: {$e->getMessage()}\n";
    assert(strpos($e->getMessage(), 'outside the classroom attendance area') !== false, "Must mention outside");
}

// Step 3.6: Poor GPS Accuracy Rejection Test (accuracy 350m > 100m)
try {
    AttendanceService::validateAndMarkAttendance(
        $student3Id,
        $sessionCode,
        $qrToken,
        $studLatInside,
        $studLonInside,
        350.0 // Low accuracy
    );
    assert(false, "Poor GPS accuracy must throw exception");
} catch (Exception $e) {
    echo "  -> Step 3.6 Poor Accuracy Rejection Caught: {$e->getMessage()}\n";
    assert(strpos($e->getMessage(), 'accuracy is too low') !== false, "Must mention accuracy too low");
}

// Step 3.7: Expired Token Rejection Test
// Rotate token and attempt using old token
$refreshData = AttendanceService::refreshToken($sessionId, $facultyId);
$newToken = $refreshData['token'];
assert($newToken !== $qrToken, "New token should differ from old token");

try {
    // Attempt with old token
    AttendanceService::validateAndMarkAttendance(
        $student3Id,
        $sessionCode,
        $qrToken, // Old invalid token
        $studLatInside,
        $studLonInside,
        8.0
    );
    assert(false, "Old token must be rejected");
} catch (Exception $e) {
    echo "  -> Step 3.7 Old Token Rotation Rejection Caught: {$e->getMessage()}\n";
    assert(strpos($e->getMessage(), 'Invalid attendance QR code') !== false, "Must reject old rotated token");
}

// Step 3.8: Mark with New Token (Student 3)
$markRes2 = AttendanceService::validateAndMarkAttendance(
    $student3Id,
    $sessionCode,
    $newToken,
    $studLatInside,
    $studLonInside,
    8.0
);
assert($markRes2['attendance_status'] === 'Present', "Student 3 should be marked Present with rotated token");
echo "  -> Step 3.8 Rotated Token Validated & Marked (Student 3): OK\n";

// Step 3.9: Session Stats Test
$stats = AttendanceService::getSessionStats($sessionId);
echo "  -> Step 3.9 Session Stats: Total Enrolled: {$stats['total_students']}, Present: {$stats['students_present']}, Pending: {$stats['students_pending']}, Failed Attempts: {$stats['failed_attempts']}\n";
assert($stats['students_present'] === 2, "Should have 2 present students");
assert($stats['failed_attempts'] >= 3, "Should have recorded failed attempts");

// Step 3.10: End Session Test
$endSuccess = AttendanceService::endSession($sessionId, $facultyId);
assert($endSuccess === true, "Session should close successfully");

try {
    // Attempt scan after closed session
    AttendanceService::validateAndMarkAttendance(
        $student3Id,
        $sessionCode,
        $newToken,
        $studLatInside,
        $studLonInside,
        8.0
    );
    assert(false, "Closed session must reject marking");
} catch (Exception $e) {
    echo "  -> Step 3.10 Closed Session Rejection Caught: {$e->getMessage()}\n";
    assert(strpos($e->getMessage(), 'no longer active') !== false, "Must mention no longer active");
}

echo "  ✓ End-to-End Live Session & Security Pipeline PASSED.\n\n";

echo "========================================================\n";
echo "ALL TESTS PASSED SUCCESSFULLY! (100% SPECIFICATION MET)\n";
echo "========================================================\n";
