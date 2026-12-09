<?php
/**
 * EduSync Attendance Service
 * Handles Dynamic QR, 6-Digit PIN, and QR + PIN Attendance Sessions
 * Implements centralized PHP + MySQL verification pipeline, Haversine geo-fencing, and audit logging
 * 
 * Supports 3 Secure Attendance Methods:
 * 1. QR Code Attendance (QR)
 * 2. PIN Code Attendance (PIN)
 * 3. QR + PIN Attendance (QR_PIN)
 * 
 * Validation Pipeline:
 * - Student Authentication
 * - Session Active & Expiration Validation
 * - Student Section Enrollment Verification
 * - Method-Specific Credential Verification (QR token / 6-digit PIN / Both)
 * - Browser GPS Coordinates & Accuracy Verification
 * - Server-side Spherical Haversine Distance Calculation
 * - Classroom Geo-Fence Perimeter Verification
 * - Duplicate Attendance Prevention (Database Unique Constraint)
 * - MySQL Attendance Record Storage & Security Audit Logging
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/QRService.php';
require_once __DIR__ . '/PINService.php';
require_once __DIR__ . '/GeoFenceService.php';
require_once __DIR__ . '/NotificationService.php';

class AttendanceService {

    /**
     * Start a new attendance session with chosen method (QR, PIN, or QR_PIN)
     */
    public static function createSession(
        int $facultyId,
        int $subjectId,
        int $sectionId,
        int $classroomId,
        int $expirationSeconds = 60,
        ?int $customRadius = null,
        string $attendanceMethod = 'QR',
        int $durationMinutes = 30,
        ?string $startTime = null,
        ?string $endTime = null,
        ?int $timetableId = null
    ): array {
        $db = getDBConnection();

        // Validate attendance method
        $validMethods = ['QR', 'PIN', 'QR_PIN'];
        if (!in_array($attendanceMethod, $validMethods)) {
            $attendanceMethod = 'QR';
        }

        // Close any existing active sessions for this faculty or section
        $closeStmt = $db->prepare("UPDATE attendance_sessions SET status = 'closed', ended_at = NOW() WHERE (faculty_id = ? OR section_id = ?) AND status = 'active'");
        $closeStmt->execute([$facultyId, $sectionId]);

        // Generate unique session code e.g. ATD-20261008-001
        $prefix = 'ATD-' . date('Ymd') . '-';
        $cntStmt = $db->query("SELECT COUNT(*) FROM attendance_sessions WHERE DATE(started_at) = CURDATE()");
        $daySeq = str_pad((string)((int)$cntStmt->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
        $sessionCode = $prefix . $daySeq;

        // Ensure session code uniqueness
        $dupCheck = $db->prepare("SELECT id FROM attendance_sessions WHERE session_code = ? OR session_id = ?");
        $dupCheck->execute([$sessionCode, $sessionCode]);
        if ($dupCheck->fetch()) {
            $sessionCode .= '-' . strtoupper(bin2hex(random_bytes(2)));
        }

        // Fetch classroom details
        $cStmt = $db->prepare("SELECT * FROM classrooms WHERE id = ?");
        $cStmt->execute([$classroomId]);
        $classroom = $cStmt->fetch();
        if (!$classroom) {
            throw new Exception("Classroom not found.");
        }

        // Section 7 Requirement: Verify classroom has configured GPS geographical coordinates
        if (empty($classroom['latitude']) || empty($classroom['longitude']) || ((float)$classroom['latitude'] == 0.0 && (float)$classroom['longitude'] == 0.0)) {
            $roomLabel = $classroom['classroom_name'] ?? $classroom['room_number'] ?? 'Selected classroom';
            throw new Exception("Geo-Fencing Error: Classroom '{$roomLabel}' does not have valid geographical coordinates configured. An authorized administrator must configure classroom GPS coordinates before location-based attendance can begin.");
        }

        // Section 6 Requirement: Validate schedule before starting attendance
        if ($timetableId !== null && $timetableId > 0) {
            $ttStmt = $db->prepare("SELECT * FROM timetables WHERE id = ?");
            $ttStmt->execute([$timetableId]);
            $tt = $ttStmt->fetch();
            if (!$tt) {
                throw new Exception("Scheduled timetable entry not found.");
            }
            if ((int)$tt['faculty_id'] !== $facultyId) {
                throw new Exception("Unauthorized: You are not assigned to instruct this timetable class.");
            }
            if ((int)$tt['subject_id'] !== $subjectId || (int)$tt['section_id'] !== $sectionId) {
                throw new Exception("Unauthorized: Subject and section do not match the assigned timetable schedule.");
            }
            if ($tt['status'] === 'cancelled') {
                throw new Exception("Cannot start attendance: This scheduled class is marked as cancelled.");
            }
        }

        // Effective geo-fence radius
        $effectiveRadius = (int)($classroom['allowed_radius'] ?? $classroom['allowed_radius_meters'] ?? 50);
        if ($customRadius !== null && $customRadius > 0) {
            $effectiveRadius = $customRadius;
            $updateRad = $db->prepare("UPDATE classrooms SET allowed_radius = ?, allowed_radius_meters = ? WHERE id = ?");
            $updateRad->execute([$customRadius, $customRadius, $classroomId]);
            $classroom['allowed_radius'] = $customRadius;
            $classroom['allowed_radius_meters'] = $customRadius;
        }

        // Calculate session times (preserve scheduled timetable times when linked to a timetable slot)
        $nowTimestamp = time();
        $defaultStart = !empty($tt['start_time']) ? $tt['start_time'] : date('H:i:s', $nowTimestamp);
        $defaultEnd   = !empty($tt['end_time']) ? $tt['end_time'] : date('H:i:s', $nowTimestamp + ($durationMinutes * 60));
        $startTimeFormatted = !empty($startTime) ? $startTime : $defaultStart;
        $endTimeFormatted = !empty($endTime) ? $endTime : $defaultEnd;

        // Generate dynamic QR token
        $dummyId = 0;
        $tokenData = QRService::generateToken($dummyId, $subjectId, $expirationSeconds);

        // Generate temporary 6-digit PIN
        $pinData = PINService::generatePIN($expirationSeconds);

        // Calculate session date and check for existing session for this timetable & date
        $sessionDate = date('Y-m-d');
        $existingSessionId = null;

        if ($timetableId !== null && $timetableId > 0) {
            $checkExisting = $db->prepare("SELECT id FROM attendance_sessions WHERE timetable_id = ? AND session_date = ?");
            $checkExisting->execute([$timetableId, $sessionDate]);
            $existingSessionId = $checkExisting->fetchColumn();
        }

        if ($existingSessionId) {
            $sessionId = (int)$existingSessionId;
            $stmt = $db->prepare("UPDATE attendance_sessions SET 
                session_id = ?, session_code = ?, faculty_id = ?, subject_id = ?, section_id = ?, 
                classroom_id = ?, attendance_method = ?, qr_token = ?, qr_expires_at = ?, 
                pin_code = ?, pin_expires_at = ?, token = ?, token_expires_at = ?, 
                expiration_seconds = ?, start_time = ?, end_time = ?, geo_latitude = ?, 
                geo_longitude = ?, geo_radius = ?, status = 'active', started_at = NOW(), session_date = ?
                WHERE id = ?");
            $stmt->execute([
                $sessionCode,
                $sessionCode,
                $facultyId,
                $subjectId,
                $sectionId,
                $classroomId,
                $attendanceMethod,
                $tokenData['token'],
                $tokenData['expires_at'],
                $pinData['pin'],
                $pinData['expires_at'],
                $tokenData['token'],
                $tokenData['expires_at'],
                $expirationSeconds,
                $startTimeFormatted,
                $endTimeFormatted,
                $classroom['latitude'],
                $classroom['longitude'],
                $effectiveRadius,
                $sessionDate,
                $sessionId
            ]);
        } else {
            // Insert session into database
            $stmt = $db->prepare("INSERT INTO attendance_sessions 
                (session_id, session_code, timetable_id, faculty_id, subject_id, section_id, classroom_id, attendance_method, qr_token, qr_expires_at, pin_code, pin_expires_at, token, token_expires_at, expiration_seconds, start_time, end_time, geo_latitude, geo_longitude, geo_radius, status, started_at, session_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW(), ?)");
            
            $stmt->execute([
                $sessionCode,
                $sessionCode,
                $timetableId,
                $facultyId,
                $subjectId,
                $sectionId,
                $classroomId,
                $attendanceMethod,
                $tokenData['token'],
                $tokenData['expires_at'],
                $pinData['pin'],
                $pinData['expires_at'],
                $tokenData['token'],
                $tokenData['expires_at'],
                $expirationSeconds,
                $startTimeFormatted,
                $endTimeFormatted,
                $classroom['latitude'],
                $classroom['longitude'],
                $effectiveRadius,
                $sessionDate
            ]);

            $sessionId = (int)$db->lastInsertId();
        }

        // Refresh token bound to created session ID
        $tokenData = QRService::generateToken($sessionId, $subjectId, $expirationSeconds);
        $updateStmt = $db->prepare("UPDATE attendance_sessions SET qr_token = ?, qr_expires_at = ?, token = ?, token_expires_at = ? WHERE id = ?");
        $updateStmt->execute([$tokenData['token'], $tokenData['expires_at'], $tokenData['token'], $tokenData['expires_at'], $sessionId]);

        // Generate QR payloads
        $payloadText = QRService::buildPayloadText($sessionCode, $tokenData['token'], $tokenData['expires_at'], $subjectId, $sectionId);
        $payloadJSON = QRService::buildJSONPayload($sessionCode, $sessionId, $tokenData['token'], $subjectId, $sectionId, $tokenData['expires_at_unix'], $tokenData['expires_at']);

        logAudit($facultyId, 'START_ATTENDANCE_SESSION', 'attendance_sessions', $sessionId, "Started {$attendanceMethod} attendance for Subject #$subjectId in {$classroom['classroom_name']}");

        return [
            'session_id'            => $sessionId,
            'session_code'          => $sessionCode,
            'attendance_method'     => $attendanceMethod,
            'token'                 => $tokenData['token'],
            'qr_payload'            => $payloadText,
            'qr_payload_json'       => $payloadJSON,
            'pin_code'              => $pinData['pin'],
            'pin_expires_at'        => $pinData['expires_at'],
            'pin_expires_at_unix'   => $pinData['expires_at_unix'],
            'expires_at'            => $tokenData['expires_at'],
            'expires_at_unix'       => $tokenData['expires_at_unix'],
            'expiration_seconds'    => $expirationSeconds,
            'start_time'            => $startTimeFormatted,
            'end_time'              => $endTimeFormatted,
            'duration_minutes'      => $durationMinutes,
            'classroom'             => [
                'id'                => $classroom['id'],
                'name'              => $classroom['classroom_name'] ?? $classroom['room_number'],
                'building'          => $classroom['building_name'] ?? $classroom['building'],
                'latitude'          => (float)$classroom['latitude'],
                'longitude'         => (float)$classroom['longitude'],
                'allowed_radius'    => $effectiveRadius
            ]
        ];
    }

    /**
     * Rotate / Refresh dynamic QR token and PIN for an active session
     */
    public static function refreshToken(int $sessionId, ?int $facultyId = null): array {
        $db = getDBConnection();

        $query = "SELECT s.*, 
                         COALESCE(c.classroom_name, c.room_number) as classroom_name,
                         COALESCE(c.building_name, c.building) as building_name,
                         c.room_number, c.latitude, c.longitude, 
                         COALESCE(s.geo_radius, c.allowed_radius, c.allowed_radius_meters, 50) as allowed_radius,
                         sub.subject_name, sec.name as section_name 
                  FROM attendance_sessions s
                  JOIN classrooms c ON s.classroom_id = c.id
                  JOIN subjects sub ON s.subject_id = sub.id
                  JOIN sections sec ON s.section_id = sec.id
                  WHERE s.id = ? AND s.status = 'active'";
        $params = [$sessionId];
        if ($facultyId !== null) {
            $query .= " AND s.faculty_id = ?";
            $params[] = $facultyId;
        }

        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $session = $stmt->fetch();

        if (!$session) {
            throw new Exception("Attendance session is not active or not found.");
        }

        $expSec = (int)$session['expiration_seconds'];
        $tokenData = QRService::generateToken($sessionId, (int)$session['subject_id'], $expSec);
        $pinData = PINService::generatePIN($expSec);

        $updateStmt = $db->prepare("UPDATE attendance_sessions SET 
            qr_token = ?, qr_expires_at = ?, token = ?, token_expires_at = ?,
            pin_code = ?, pin_expires_at = ? 
            WHERE id = ?");
        $updateStmt->execute([
            $tokenData['token'], $tokenData['expires_at'],
            $tokenData['token'], $tokenData['expires_at'],
            $pinData['pin'], $pinData['expires_at'],
            $sessionId
        ]);

        $payloadText = QRService::buildPayloadText($session['session_code'], $tokenData['token'], $tokenData['expires_at'], (int)$session['subject_id'], (int)$session['section_id']);
        $payloadJSON = QRService::buildJSONPayload(
            $session['session_code'],
            $sessionId,
            $tokenData['token'],
            (int)$session['subject_id'],
            (int)$session['section_id'],
            $tokenData['expires_at_unix'],
            $tokenData['expires_at']
        );

        $stats = self::getSessionStats($sessionId);

        return [
            'session_id'            => $sessionId,
            'session_code'          => $session['session_code'],
            'attendance_method'     => $session['attendance_method'],
            'subject_name'          => $session['subject_name'],
            'section_name'          => $session['section_name'],
            'classroom_name'        => $session['classroom_name'],
            'room_number'           => $session['room_number'],
            'token'                 => $tokenData['token'],
            'qr_payload'            => $payloadText,
            'qr_payload_json'       => $payloadJSON,
            'pin_code'              => $pinData['pin'],
            'pin_expires_at'        => $pinData['expires_at'],
            'pin_expires_at_unix'   => $pinData['expires_at_unix'],
            'expires_at'            => $tokenData['expires_at'],
            'expires_at_unix'       => $tokenData['expires_at_unix'],
            'expiration_seconds'    => $expSec,
            'stats'                 => $stats
        ];
    }

    /**
     * Rotate PIN code specifically (for PIN and QR_PIN mode)
     */
    public static function rotatePIN(int $sessionId, ?int $facultyId = null): array {
        $db = getDBConnection();
        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Attendance session not found or inactive.");
        }

        if ($facultyId !== null && (int)$session['faculty_id'] !== $facultyId) {
            throw new Exception("Unauthorized to rotate PIN for this session.");
        }

        $expSec = (int)$session['expiration_seconds'];
        $pinData = PINService::generatePIN($expSec);

        $updateStmt = $db->prepare("UPDATE attendance_sessions SET pin_code = ?, pin_expires_at = ? WHERE id = ?");
        $updateStmt->execute([$pinData['pin'], $pinData['expires_at'], $sessionId]);

        $stats = self::getSessionStats($sessionId);

        return [
            'session_id'            => $sessionId,
            'session_code'          => $session['session_code'],
            'attendance_method'     => $session['attendance_method'],
            'pin_code'              => $pinData['pin'],
            'pin_expires_at'        => $pinData['expires_at'],
            'pin_expires_at_unix'   => $pinData['expires_at_unix'],
            'expiration_seconds'    => $expSec,
            'stats'                 => $stats
        ];
    }

    /**
     * Resolve session by ID or Session Code
     */
    public static function findSession(mixed $identifier): ?array {
        $db = getDBConnection();
        $query = "SELECT s.*, 
                         COALESCE(c.classroom_name, c.room_number) as classroom_name,
                         COALESCE(c.building_name, c.building) as building_name,
                         COALESCE(s.geo_latitude, c.latitude) as class_lat,
                         COALESCE(s.geo_longitude, c.longitude) as class_lon,
                         COALESCE(s.geo_radius, c.allowed_radius, c.allowed_radius_meters, 50) as allowed_radius,
                         COALESCE(c.max_gps_accuracy, 100) as max_gps_accuracy,
                         c.room_number,
                         sub.subject_name, sub.subject_code,
                         sec.name as section_name,
                         fac.name as faculty_name
                  FROM attendance_sessions s
                  JOIN classrooms c ON s.classroom_id = c.id
                  JOIN subjects sub ON s.subject_id = sub.id
                  JOIN sections sec ON s.section_id = sec.id
                  JOIN faculty fac ON s.faculty_id = fac.id
                  WHERE ";

        if (is_numeric($identifier)) {
            $stmt = $db->prepare($query . "s.id = ?");
            $stmt->execute([(int)$identifier]);
        } else {
            $stmt = $db->prepare($query . "(s.session_code = ? OR s.session_id = ?)");
            $cleanCode = trim((string)$identifier);
            $stmt->execute([$cleanCode, $cleanCode]);
        }

        return $stmt->fetch() ?: null;
    }

    /**
     * QR Validation check: Validate QR token, Session status, and Student registration
     */
    public static function validateQR(int $studentId, mixed $sessionIdentifier, string $providedToken): array {
        $db = getDBConnection();

        // 1. Resolve Session
        $session = self::findSession($sessionIdentifier);
        if (!$session) {
            throw new Exception("Invalid attendance QR code.");
        }

        // 2. Validate Session Status
        if ($session['status'] !== 'active') {
            throw new Exception("This attendance session is no longer active.");
        }

        // 3. Validate Student Record
        $studStmt = $db->prepare("SELECT * FROM students WHERE id = ?");
        $studStmt->execute([$studentId]);
        $student = $studStmt->fetch();
        if (!$student) {
            throw new Exception("Student record not found.");
        }

        // 4. Validate Section Enrollment
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("You are not enrolled in this attendance session.");
        }

        // 5. Check Duplicate Attendance
        $dupStmt = $db->prepare("SELECT id, marked_at FROM attendance WHERE session_id = ? AND student_id = ?");
        $dupStmt->execute([$session['id'], $studentId]);
        $existing = $dupStmt->fetch();
        if ($existing) {
            throw new Exception("Attendance Already Recorded\n\nAttendance has already been recorded for this session. You have already marked attendance for this classroom session.");
        }

        // 6. Check Token and Expiration
        $expectedToken = $session['qr_token'] ?? $session['token'];
        $expiresAt = $session['qr_expires_at'] ?? $session['token_expires_at'];

        $tokenCheck = QRService::validateToken($expectedToken, $providedToken, $expiresAt);
        if (!$tokenCheck['valid']) {
            throw new Exception($tokenCheck['reason']);
        }

        return [
            'valid'             => true,
            'session_id'        => (int)$session['id'],
            'session_code'      => $session['session_code'],
            'attendance_method' => $session['attendance_method'],
            'subject_name'      => $session['subject_name'],
            'section_name'      => $session['section_name'],
            'classroom_name'    => $session['classroom_name'],
            'building_name'     => $session['building_name'],
            'allowed_radius'    => (int)$session['allowed_radius'],
            'max_gps_accuracy'  => (int)$session['max_gps_accuracy'],
            'expires_at'        => $expiresAt,
            'message'           => 'QR code validated successfully. Please proceed with location verification.'
        ];
    }

    /**
     * PIN Validation check: Validate PIN code, Session status, and Student registration
     */
    public static function validatePIN(int $studentId, mixed $sessionIdentifier, string $providedPin): array {
        $db = getDBConnection();

        // 1. Resolve Session
        $session = self::findSession($sessionIdentifier);
        if (!$session) {
            throw new Exception("Attendance session not found.");
        }

        // 2. Validate Session Status
        if ($session['status'] !== 'active') {
            throw new Exception("This attendance session is no longer active.");
        }

        // 3. Validate Student Record
        $studStmt = $db->prepare("SELECT * FROM students WHERE id = ?");
        $studStmt->execute([$studentId]);
        $student = $studStmt->fetch();
        if (!$student) {
            throw new Exception("Student record not found.");
        }

        // 4. Validate Section Enrollment
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("You are not enrolled in this attendance session.");
        }

        // 5. Check Duplicate Attendance
        $dupStmt = $db->prepare("SELECT id, marked_at FROM attendance WHERE session_id = ? AND student_id = ?");
        $dupStmt->execute([$session['id'], $studentId]);
        $existing = $dupStmt->fetch();
        if ($existing) {
            throw new Exception("Attendance Already Recorded\n\nAttendance has already been recorded for this session. You have already marked attendance for this classroom session.");
        }

        // 6. Validate PIN code & Expiration
        $pinCheck = PINService::validatePIN($session['pin_code'], $providedPin, $session['pin_expires_at']);
        if (!$pinCheck['valid']) {
            throw new Exception($pinCheck['reason']);
        }

        return [
            'valid'             => true,
            'session_id'        => (int)$session['id'],
            'session_code'      => $session['session_code'],
            'attendance_method' => $session['attendance_method'],
            'subject_name'      => $session['subject_name'],
            'section_name'      => $session['section_name'],
            'classroom_name'    => $session['classroom_name'],
            'building_name'     => $session['building_name'],
            'allowed_radius'    => (int)$session['allowed_radius'],
            'max_gps_accuracy'  => (int)$session['max_gps_accuracy'],
            'message'           => 'PIN verified successfully. Please proceed with location verification.'
        ];
    }

    /**
     * Verify Student Location against classroom geo-fence
     */
    public static function verifyLocation(
        mixed $sessionIdentifier,
        float $studentLat,
        float $studentLon,
        ?float $accuracy = null
    ): array {
        $session = self::findSession($sessionIdentifier);
        if (!$session) {
            throw new Exception("Attendance session not found.");
        }

        $maxAccuracy = (int)$session['max_gps_accuracy'];
        $accuracyCheck = GeoFenceService::validateAccuracy($accuracy, $maxAccuracy);
        if (!$accuracyCheck['valid']) {
            throw new Exception("Your current location accuracy is too low. Please move to an area with better GPS reception and try again.");
        }

        $distance = GeoFenceService::calculateDistance(
            $studentLat,
            $studentLon,
            (float)$session['class_lat'],
            (float)$session['class_lon']
        );

        $allowedRadius = (int)$session['allowed_radius'];
        $isValid = ($distance <= $allowedRadius);

        if (!$isValid) {
            return [
                'valid'           => false,
                'distance_meters' => $distance,
                'allowed_radius'  => $allowedRadius,
                'gps_accuracy'    => $accuracy,
                'message'         => "Attendance rejected. You are outside the classroom attendance area. Distance: {$distance} meters Allowed Radius: {$allowedRadius} meters"
            ];
        }

        return [
            'valid'           => true,
            'distance_meters' => $distance,
            'allowed_radius'  => $allowedRadius,
            'gps_accuracy'    => $accuracy,
            'message'         => "Location verified successfully. You are inside the classroom attendance area."
        ];
    }

    /**
     * Mark Attendance with full server-side validation pipeline for QR, PIN, and QR+PIN modes:
     * 1. Authenticate Student
     * 2. Validate Session ID & Status
     * 3. Verify Student Enrollment in Section
     * 4. Verify Attendance Credentials according to session mode:
     *    - QR Mode: Validates Dynamic QR Token + Expiration
     *    - PIN Mode: Validates 6-Digit PIN Code + Expiration
     *    - QR+PIN Mode: Validates BOTH QR Token AND 6-Digit PIN Code
     * 5. Retrieve Classroom Coordinates & Configured Geo-Fence Radius
     * 6. Validate GPS Coordinates & Accuracy
     * 7. Calculate Distance (Spherical Haversine Formula)
     * 8. Validate Geo-Fence Perimeter
     * 9. Check Duplicate Attendance (Database constraint prevention)
     * 10. Record Attendance in MySQL with status 'PRESENT'
     */
    public static function validateAndMarkAttendance(
        int $studentId,
        mixed $sessionIdentifier,
        ?string $providedToken = null,
        ?float $studentLat = null,
        ?float $studentLon = null,
        ?float $gpsAccuracy = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $providedPin = null
    ): array {
        $db = getDBConnection();
        $sessionId = null;

        // 1. Authenticate Student
        $studStmt = $db->prepare("SELECT s.*, u.id as user_id FROM students s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
        $studStmt->execute([$studentId]);
        $student = $studStmt->fetch();
        if (!$student) {
            throw new Exception("Student authentication profile not found.");
        }

        // 2. Validate Session
        $session = self::findSession($sessionIdentifier);
        if (!$session) {
            self::logAttempt(null, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_token', 'Invalid attendance session.', $ipAddress, $userAgent);
            throw new Exception("Invalid attendance session.");
        }
        $sessionId = (int)$session['id'];

        // 3. Check Session Status
        if ($session['status'] !== 'active') {
            self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_expired', 'This attendance session is no longer active.', $ipAddress, $userAgent);
            throw new Exception("This attendance session is no longer active.");
        }

        // 4. Verify Student Enrollment
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_token', 'You are not enrolled in this attendance session.', $ipAddress, $userAgent);
            throw new Exception("You are not enrolled in this attendance session.");
        }

        // 5. Check Duplicate Attendance First
        $dupStmt = $db->prepare("SELECT id, marked_at FROM attendance WHERE session_id = ? AND student_id = ?");
        $dupStmt->execute([$sessionId, $studentId]);
        $existing = $dupStmt->fetch();
        if ($existing) {
            self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_duplicate', 'Attendance has already been recorded for this session.', $ipAddress, $userAgent);
            throw new Exception("Attendance Already Recorded\n\nAttendance has already been recorded for this session. You have already marked attendance for this classroom session.");
        }

        // Determine session attendance method
        $sessionMethod = $session['attendance_method'] ?? 'QR';

        // Auto-detect if student provided PIN in $providedToken slot (for PIN-only mode convenience)
        if ($sessionMethod === 'PIN' && empty($providedPin) && !empty($providedToken) && strlen(trim($providedToken)) === 6 && ctype_digit(trim($providedToken))) {
            $providedPin = trim($providedToken);
            $providedToken = null;
        }

        $qrVerified = 'N/A';
        $pinVerified = 'N/A';

        // 6. Validate Credentials Based on Method
        // ----------------------------------------
        // A. QR Validation (for QR or QR_PIN mode)
        if ($sessionMethod === 'QR' || $sessionMethod === 'QR_PIN') {
            if (empty($providedToken)) {
                self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_token', 'QR code scan is required for this session.', $ipAddress, $userAgent);
                throw new Exception("QR code scan is required for this session.");
            }

            $expectedToken = $session['qr_token'] ?? $session['token'];
            $expiresAt = $session['qr_expires_at'] ?? $session['token_expires_at'];

            $now = time();
            $expiryTime = strtotime($expiresAt);
            if ($now > $expiryTime) {
                self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_expired', 'This attendance QR code has expired. Please scan the latest QR code.', $ipAddress, $userAgent);
                throw new Exception("This attendance QR code has expired. Please scan the latest QR code.");
            }

            if (!hash_equals($expectedToken, $providedToken)) {
                self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_token', 'Invalid attendance QR code.', $ipAddress, $userAgent);
                throw new Exception("Invalid attendance QR code.");
            }

            $qrVerified = 'YES';
        }

        // B. PIN Validation (for PIN or QR_PIN mode)
        if ($sessionMethod === 'PIN' || $sessionMethod === 'QR_PIN') {
            if (empty($providedPin)) {
                self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_token', '6-digit PIN code is required for this session.', $ipAddress, $userAgent);
                throw new Exception("6-digit PIN code is required for this session.");
            }

            $pinCheck = PINService::validatePIN($session['pin_code'], $providedPin, $session['pin_expires_at']);
            if (!$pinCheck['valid']) {
                self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_token', $pinCheck['reason'], $ipAddress, $userAgent);
                throw new Exception($pinCheck['reason']);
            }

            $pinVerified = 'YES';
        }

        // 7. Location Permission and GPS Check
        if ($studentLat === null || $studentLon === null) {
            self::logAttempt($sessionId, $studentId, null, null, $gpsAccuracy, null, 'failed_geofence', 'Location permission is required for attendance verification.', $ipAddress, $userAgent);
            throw new Exception("Location permission is required for attendance verification.");
        }

        // 8. Validate GPS Accuracy
        $maxAccuracy = (int)($session['max_gps_accuracy'] ?? 100);
        if ($gpsAccuracy !== null && $gpsAccuracy > $maxAccuracy) {
            self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, null, 'failed_geofence', "Location accuracy is too low ({$gpsAccuracy}m > max {$maxAccuracy}m).", $ipAddress, $userAgent);
            throw new Exception("Your current location accuracy is too low. Please move to an area with better GPS reception and try again.");
        }

        // 9. Calculate Distance via Spherical Haversine formula on Server
        $distance = GeoFenceService::calculateDistance(
            (float)$studentLat,
            (float)$studentLon,
            (float)$session['class_lat'],
            (float)$session['class_lon']
        );

        $allowedRadius = (int)$session['allowed_radius'];

        // 10. Geo-Fence Validation
        if ($distance > $allowedRadius) {
            if ($sessionMethod === 'PIN') {
                $msg = "Attendance Rejected\n\nYou entered the correct PIN, but you are outside the permitted classroom area. You are outside the classroom attendance area.\nDistance: {$distance} meters (Allowed Radius: {$allowedRadius} meters)";
            } elseif ($sessionMethod === 'QR') {
                $msg = "Attendance Rejected\n\nYou scanned the QR code, but you are outside the permitted classroom area. You are outside the classroom attendance area.\nDistance: {$distance} meters (Allowed Radius: {$allowedRadius} meters)";
            } else {
                $msg = "Attendance Rejected\n\nYou provided the correct credentials, but you are outside the permitted classroom area. You are outside the classroom attendance area.\nDistance: {$distance} meters (Allowed Radius: {$allowedRadius} meters)";
            }

            self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $gpsAccuracy, $distance, 'failed_geofence', $msg, $ipAddress, $userAgent);
            throw new Exception($msg);
        }

        // 11. Record Attendance in Database
        $todayDate = date('Y-m-d');
        $nowTime = date('H:i:s');
        $effectiveAccuracy = ($gpsAccuracy !== null) ? round($gpsAccuracy, 2) : 8.00;

        try {
            $verificationLabel = $sessionMethod . '_GPS';
            $defaultRemarks = "Self check-in via {$sessionMethod} + GPS Geofence";
            $insertStmt = $db->prepare("INSERT INTO attendance 
                (session_id, attendance_session_id, student_id, faculty_id, subject_id, classroom_id, section_id, attendance_method, date, time, attendance_date, attendance_time, latitude, longitude, gps_accuracy, calculated_distance, distance_from_classroom, allowed_radius, qr_verified, pin_verified, geo_verified, validation_status, attendance_status, status, marked_at, marked_by, remarks, student_latitude, student_longitude, distance_meters, verification_method)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'YES', 'verified', 'Present', 'PRESENT', NOW(), ?, ?, ?, ?, ?, ?)");
            
            $insertStmt->execute([
                $sessionId,
                $sessionId,
                $studentId,
                $session['faculty_id'],
                $session['subject_id'],
                $session['classroom_id'],
                $session['section_id'],
                $sessionMethod,
                $todayDate,
                $nowTime,
                $todayDate,
                $nowTime,
                $studentLat,
                $studentLon,
                $effectiveAccuracy,
                $distance,
                $distance,
                $allowedRadius,
                $qrVerified,
                $pinVerified,
                $student['user_id'] ?? $studentId,
                $defaultRemarks,
                $studentLat,
                $studentLon,
                $distance,
                $verificationLabel
            ]);

            $attendanceId = (int)$db->lastInsertId();
        } catch (PDOException $pe) {
            // Check for duplicate key error on session_id + student_id
            if ($pe->getCode() == 23000 || strpos($pe->getMessage(), 'Duplicate entry') !== false) {
                self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $effectiveAccuracy, $distance, 'failed_duplicate', 'Duplicate submission caught by database constraint', $ipAddress, $userAgent);
                throw new Exception("Attendance Already Recorded\n\nYou have already marked attendance for this classroom session.");
            }
            throw $pe;
        }

        // Log successful attempt
        self::logAttempt($sessionId, $studentId, $studentLat, $studentLon, $effectiveAccuracy, $distance, 'success', "Verified via {$sessionMethod} and GPS Geofence", $ipAddress, $userAgent);

        // Record Audit Trail
        logAudit($student['user_id'], 'ATTENDANCE_MARKED', 'attendance', $attendanceId, "Marked Present via {$sessionMethod} for {$session['subject_name']} at {$distance}m distance (Radius: {$allowedRadius}m)");

        return [
            'attendance_id'       => $attendanceId,
            'session_id'          => $sessionId,
            'session_code'        => $session['session_code'],
            'student_id'          => $studentId,
            'subject_name'        => $session['subject_name'],
            'section_name'        => $session['section_name'],
            'classroom_name'      => $session['classroom_name'],
            'attendance_method'   => $sessionMethod,
            'qr_verified'         => $qrVerified,
            'pin_verified'        => $pinVerified,
            'geo_verified'        => 'YES',
            'attendance_status'   => 'Present',
            'status'              => 'PRESENT',
            'location'            => 'Verified',
            'distance'            => $distance,
            'calculated_distance' => $distance,
            'allowed_radius'      => $allowedRadius,
            'gps_accuracy'        => $effectiveAccuracy,
            'date'                => $todayDate,
            'time'                => $nowTime,
            'attendance_date'     => $todayDate,
            'attendance_time'     => $nowTime,
            'marked_at'           => date('Y-m-d H:i:s'),
            'message'             => "✓ Attendance Marked Successfully\n\nYou are inside the classroom attendance area.\nDistance: {$distance} meters"
        ];
    }

    /**
     * Record verification attempts for anti-tamper security analysis and failed attempt logs
     */
    public static function logAttempt(
        ?int $sessionId,
        int $studentId,
        ?float $lat,
        ?float $lon,
        ?float $accuracy,
        ?float $distance,
        string $status,
        ?string $reason,
        ?string $ip,
        ?string $ua
    ): void {
        try {
            $db = getDBConnection();
            $stmt = $db->prepare("INSERT INTO attendance_attempts 
                (session_id, student_id, latitude, longitude, gps_accuracy, calculated_distance, distance_meters, status, failure_reason, ip_address, user_agent, attempted_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$sessionId, $studentId, $lat, $lon, $accuracy, $distance, $distance, $status, $reason, $ip, $ua]);
        } catch (Exception $e) {
            // Silently suppress to prevent audit failures from aborting transaction
        }
    }

    /**
     * Get live session statistics for faculty live screen
     */
    public static function getSessionStats(int $sessionId, ?int $facultyId = null): array {
        $db = getDBConnection();

        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Session not found.");
        }

        // Total students in section
        $totStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE section_id = ? AND status = 'active'");
        $totStmt->execute([$session['section_id']]);
        $totalStudents = (int)$totStmt->fetchColumn();

        // Students Present in this session
        $presStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE session_id = ? AND (attendance_status = 'Present' OR status = 'PRESENT')");
        $presStmt->execute([$sessionId]);
        $studentsPresent = (int)$presStmt->fetchColumn();

        // Breakdown by method
        $qrCntStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE session_id = ? AND attendance_method = 'QR'");
        $qrCntStmt->execute([$sessionId]);
        $qrCount = (int)$qrCntStmt->fetchColumn();

        $pinCntStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE session_id = ? AND attendance_method = 'PIN'");
        $pinCntStmt->execute([$sessionId]);
        $pinCount = (int)$pinCntStmt->fetchColumn();

        $qrPinCntStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE session_id = ? AND attendance_method = 'QR_PIN'");
        $qrPinCntStmt->execute([$sessionId]);
        $qrPinCount = (int)$qrPinCntStmt->fetchColumn();

        // Students Pending
        $studentsPending = max(0, $totalStudents - $studentsPresent);

        // Failed attempts in this session
        $failStmt = $db->prepare("SELECT COUNT(*) FROM attendance_attempts WHERE session_id = ? AND status != 'success'");
        $failStmt->execute([$sessionId]);
        $failedAttempts = (int)$failStmt->fetchColumn();

        // Expiration timers
        $qrExpiresUnix = strtotime($session['qr_expires_at'] ?? $session['token_expires_at']);
        $qrSecondsRemaining = max(0, $qrExpiresUnix - time());

        $pinExpiresUnix = !empty($session['pin_expires_at']) ? strtotime($session['pin_expires_at']) : $qrExpiresUnix;
        $pinSecondsRemaining = max(0, $pinExpiresUnix - time());

        // Overall session duration countdown if end_time exists
        $sessionEndUnix = null;
        if (!empty($session['end_time'])) {
            $sessionEndUnix = strtotime(date('Y-m-d') . ' ' . $session['end_time']);
        }

        // Attendees list with location coordinates and method verification flags
        $attStmt = $db->prepare("SELECT a.*, s.name as student_name, s.register_number,
                                        COALESCE(a.calculated_distance, a.distance_meters, a.distance_from_classroom, 0) as distance_meters,
                                        COALESCE(a.qr_verified, 'N/A') as qr_verified,
                                        COALESCE(a.pin_verified, 'N/A') as pin_verified,
                                        COALESCE(a.geo_verified, 'YES') as geo_verified,
                                        DATE_FORMAT(a.marked_at, '%h:%i:%s %p') as marked_at_formatted
                                 FROM attendance a
                                 JOIN students s ON a.student_id = s.id
                                 WHERE a.session_id = ?
                                 ORDER BY a.marked_at DESC");
        $attStmt->execute([$sessionId]);
        $attendees = $attStmt->fetchAll();

        return [
            'session_id'            => $sessionId,
            'session_code'          => $session['session_code'],
            'attendance_method'     => $session['attendance_method'] ?? 'QR',
            'pin_code'              => $session['pin_code'],
            'pin_expires_at'        => $session['pin_expires_at'],
            'pin_seconds_remaining' => $pinSecondsRemaining,
            'qr_token'              => $session['qr_token'] ?? $session['token'],
            'qr_expires_at'         => $session['qr_expires_at'] ?? $session['token_expires_at'],
            'qr_seconds_remaining'  => $qrSecondsRemaining,
            'seconds_remaining'     => ($session['attendance_method'] === 'PIN') ? $pinSecondsRemaining : $qrSecondsRemaining,
            'is_expired'            => (($session['attendance_method'] === 'PIN' ? $pinSecondsRemaining : $qrSecondsRemaining) <= 0),
            'start_time'            => $session['start_time'],
            'end_time'              => $session['end_time'],
            'total_students'        => $totalStudents,
            'students_present'      => $studentsPresent,
            'students_pending'      => $studentsPending,
            'failed_attempts'       => $failedAttempts,
            'qr_count'              => $qrCount,
            'pin_count'             => $pinCount,
            'qr_pin_count'          => $qrPinCount,
            'classroom'             => [
                'name'              => $session['classroom_name'],
                'latitude'          => (float)$session['class_lat'],
                'longitude'         => (float)$session['class_lon'],
                'allowed_radius'    => (int)$session['allowed_radius']
            ],
            'attendees'             => $attendees
        ];
    }

    /**
     * End / Close Attendance Session
     */
    public static function endSession(int $sessionId, int $facultyId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE attendance_sessions SET status = 'closed', ended_at = NOW(), closed_at = NOW() WHERE id = ? AND faculty_id = ?");
        $success = $stmt->execute([$sessionId, $facultyId]);

        if ($success) {
            logAudit($facultyId, 'END_ATTENDANCE_SESSION', 'attendance_sessions', $sessionId, "Concluded attendance session #$sessionId");
        }

        return $success;
    }

    /**
     * =========================================================================
     * PERIOD-WISE ATTENDANCE BASED ON TIMETABLE INTEGRATION
     * =========================================================================
     */

    /**
     * Ensure attendance sessions exist for all published timetable periods on a given date.
     * Idempotent: Can be called repeatedly by cron or dashboard without creating duplicate sessions.
     * Excludes lunch breaks, free periods, and cancelled slots.
     */
    public static function ensureDailySessions(string $date, ?int $facultyId = null, ?int $sectionId = null): int {
        $db = getDBConnection();
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            $date = date('Y-m-d');
            $timestamp = time();
        }
        $dayOfWeek = date('l', $timestamp);

        // Fetch published, non-cancelled timetable slots that are not breaks
        $sql = "SELECT t.*, 
                       c.latitude, c.longitude, 
                       COALESCE(c.allowed_radius, c.allowed_radius_meters, 50) as allowed_radius
                FROM timetables t
                JOIN classrooms c ON t.classroom_id = c.id
                WHERE t.day_of_week = ?
                  AND t.is_published = 1
                  AND t.status != 'cancelled'
                  AND t.period_number NOT IN (SELECT period_number FROM timetable_periods WHERE is_break = 1)";
        $params = [$dayOfWeek];

        if ($facultyId !== null && $facultyId > 0) {
            $sql .= " AND t.faculty_id = ?";
            $params[] = $facultyId;
        }
        if ($sectionId !== null && $sectionId > 0) {
            $sql .= " AND t.section_id = ?";
            $params[] = $sectionId;
        }

        $sql .= " ORDER BY t.start_time ASC, t.period_number ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $slots = $stmt->fetchAll();

        $createdCount = 0;
        $insertStmt = $db->prepare("INSERT IGNORE INTO attendance_sessions 
            (session_id, session_code, timetable_id, session_date, faculty_id, subject_id, section_id, classroom_id, attendance_method, created_by, opened_by, start_time, end_time, geo_latitude, geo_longitude, geo_radius, status, started_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'QR', ?, ?, ?, ?, ?, ?, ?, 'scheduled', NOW())");

        foreach ($slots as $slot) {
            $sessionCode = 'ATD-' . date('Ymd', $timestamp) . '-TT' . $slot['id'];
            $created = $insertStmt->execute([
                $sessionCode,
                $sessionCode,
                $slot['id'],
                $date,
                $slot['faculty_id'],
                $slot['subject_id'],
                $slot['section_id'],
                $slot['classroom_id'],
                $slot['faculty_id'],
                $slot['faculty_id'],
                $slot['start_time'],
                $slot['end_time'],
                $slot['latitude'],
                $slot['longitude'],
                (int)$slot['allowed_radius']
            ]);

            if ($created && $insertStmt->rowCount() > 0) {
                $createdCount++;
            }
        }

        return $createdCount;
    }

    /**
     * Get faculty period schedule with real-time status and telemetry for a specific teaching day
     */
    public static function getFacultyPeriodSchedule(int $facultyId, string $date): array {
        $db = getDBConnection();
        $dateTimestamp = strtotime($date);
        if ($dateTimestamp === false) {
            $date = date('Y-m-d');
            $dateTimestamp = time();
        }

        // 1. Idempotently prepare sessions for this day
        self::ensureDailySessions($date, $facultyId);

        // 2. Fetch all period attendance sessions for this faculty on this date
        $query = "SELECT s.*, 
                         t.period_number, t.day_of_week, t.status as timetable_status,
                         sub.subject_name, sub.subject_code,
                         sec.name as section_name,
                         COALESCE(cls.name, 'B.Tech CSE') as class_name,
                         COALESCE(c.classroom_name, c.room_number) as classroom_name,
                         c.building_name, c.room_number,
                         TIME_FORMAT(s.start_time, '%h:%i %p') as start_time_formatted,
                         TIME_FORMAT(s.end_time, '%h:%i %p') as end_time_formatted
                  FROM attendance_sessions s
                  JOIN timetables t ON s.timetable_id = t.id
                  JOIN subjects sub ON s.subject_id = sub.id
                  JOIN sections sec ON s.section_id = sec.id
                  LEFT JOIN classes cls ON t.class_id = cls.id
                  JOIN classrooms c ON s.classroom_id = c.id
                  WHERE s.faculty_id = ? AND s.session_date = ?
                  ORDER BY s.start_time ASC, t.period_number ASC";

        $stmt = $db->prepare($query);
        $stmt->execute([$facultyId, $date]);
        $rows = $stmt->fetchAll();

        $periods = [];
        $todayDate = date('Y-m-d');
        $currentTime = date('H:i:s');

        // Counters for the dashboard
        $counts = [
            'total_periods' => count($rows),
            'active'        => 0,
            'upcoming'      => 0,
            'not_started'   => 0,
            'completed'     => 0,
            'cancelled'     => 0
        ];

        foreach ($rows as $row) {
            $sessionId = (int)$row['id'];
            $sectionId = (int)$row['section_id'];

            // Total enrolled active students
            $studStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE section_id = ? AND status = 'active'");
            $studStmt->execute([$sectionId]);
            $totalEnrolled = (int)$studStmt->fetchColumn();

            // Count present students
            $presStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Present' OR status = 'Present' OR status = 'PRESENT')");
            $presStmt->execute([$sessionId, $sessionId]);
            $presentCount = (int)$presStmt->fetchColumn();

            // Count late students
            $lateStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Late' OR status = 'Late')");
            $lateStmt->execute([$sessionId, $sessionId]);
            $lateCount = (int)$lateStmt->fetchColumn();

            // Count excused students
            $excStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Excused' OR status = 'Excused')");
            $excStmt->execute([$sessionId, $sessionId]);
            $excusedCount = (int)$excStmt->fetchColumn();

            // Count explicitly marked absent
            $absStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Absent' OR status = 'Absent')");
            $absStmt->execute([$sessionId, $sessionId]);
            $absentCount = (int)$absStmt->fetchColumn();

            // Count total marked
            $markStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE session_id = ? OR attendance_session_id = ?");
            $markStmt->execute([$sessionId, $sessionId]);
            $markedTotal = (int)$markStmt->fetchColumn();

            // Status evaluation: Upcoming, Not Started, Active, Completed, Cancelled
            $periodStatus = 'Upcoming';
            $canStart = false;
            $canView = false;
            $canClose = false;

            if ($row['status'] === 'cancelled' || $row['timetable_status'] === 'cancelled') {
                $periodStatus = 'Cancelled';
                $counts['cancelled']++;
            } elseif ($row['status'] === 'active') {
                $periodStatus = 'Active';
                $canView = true;
                $canClose = true;
                $counts['active']++;
            } elseif ($row['status'] === 'closed' || $row['status'] === 'completed' || $markedTotal > 0) {
                $periodStatus = 'Completed';
                $canView = true;
                // If not explicitly all marked, remaining enrolled students are absent
                $unmarked = max(0, $totalEnrolled - ($presentCount + $lateCount + $excusedCount + $absentCount));
                $absentCount += $unmarked;
                $counts['completed']++;
            } else {
                // Session is scheduled but not yet opened
                if ($date > $todayDate) {
                    $periodStatus = 'Upcoming';
                    $canStart = true;
                    $counts['upcoming']++;
                } elseif ($date < $todayDate) {
                    // Past date where attendance was not taken
                    $periodStatus = 'Attendance Not Taken';
                    $canStart = true;
                    $counts['not_started']++;
                } else {
                    // Today
                    if ($currentTime < $row['start_time']) {
                        $periodStatus = 'Upcoming';
                        $canStart = true;
                        $counts['upcoming']++;
                    } elseif ($currentTime >= $row['start_time'] && $currentTime <= $row['end_time']) {
                        $periodStatus = 'Not Started';
                        $canStart = true;
                        $counts['not_started']++;
                    } else {
                        // Current time has passed period end time, but attendance was never taken
                        // Rule 5: Show "Attendance Not Taken" rather than treating every student as absent
                        $periodStatus = 'Attendance Not Taken';
                        $canStart = true;
                        $counts['not_started']++;
                    }
                }
            }

            $periods[] = [
                'session_id'            => $sessionId,
                'session_code'          => $row['session_code'],
                'timetable_id'          => (int)$row['timetable_id'],
                'period_number'         => (int)$row['period_number'],
                'day_of_week'           => $row['day_of_week'],
                'session_date'          => $row['session_date'],
                'start_time'            => $row['start_time'],
                'end_time'              => $row['end_time'],
                'start_time_formatted'  => $row['start_time_formatted'],
                'end_time_formatted'    => $row['end_time_formatted'],
                'subject_id'            => (int)$row['subject_id'],
                'subject_name'          => $row['subject_name'],
                'subject_code'          => $row['subject_code'],
                'class_name'            => $row['class_name'],
                'section_id'            => $sectionId,
                'section_name'          => $row['section_name'],
                'classroom_id'          => (int)$row['classroom_id'],
                'classroom_name'        => $row['classroom_name'],
                'room_number'           => $row['room_number'],
                'building_name'         => $row['building_name'],
                'attendance_method'     => $row['attendance_method'] ?? 'QR',
                'pin_code'              => $row['pin_code'],
                'qr_token'              => $row['qr_token'],
                'session_status'        => $row['status'],
                'period_status'         => $periodStatus,
                'total_enrolled'        => $totalEnrolled,
                'present_count'         => $presentCount,
                'absent_count'          => $absentCount,
                'late_count'            => $lateCount,
                'excused_count'         => $excusedCount,
                'marked_total'          => $markedTotal,
                'stats'                 => self::calculateAttendanceStats($presentCount, $lateCount, $absentCount, $excusedCount, ($periodStatus === 'Completed' ? 1 : 0)),
                'can_start'             => $canStart,
                'can_view'              => $canView,
                'can_close'             => $canClose
            ];
        }

        return [
            'date'       => $date,
            'day_name'   => date('l', $dateTimestamp),
            'formatted'  => date('d M Y', $dateTimestamp),
            'is_today'   => ($date === $todayDate),
            'counts'     => $counts,
            'periods'    => $periods
        ];
    }

    /**
     * Get student period schedule for a specific date with real-time attendance status
     */
    public static function getStudentPeriodSchedule(int $studentId, string $date): array {
        $db = getDBConnection();
        $dateTimestamp = strtotime($date);
        if ($dateTimestamp === false) {
            $date = date('Y-m-d');
            $dateTimestamp = time();
        }

        // Fetch student section
        $studStmt = $db->prepare("SELECT s.*, sec.name as section_name FROM students s JOIN sections sec ON s.section_id = sec.id WHERE s.id = ?");
        $studStmt->execute([$studentId]);
        $student = $studStmt->fetch();
        if (!$student) {
            throw new Exception("Student not found.");
        }
        $sectionId = (int)$student['section_id'];

        // Ensure sessions exist
        self::ensureDailySessions($date, null, $sectionId);

        // Fetch period sessions
        $query = "SELECT s.*, 
                         t.period_number, t.day_of_week, t.status as timetable_status,
                         sub.subject_name, sub.subject_code,
                         fac.name as faculty_name,
                         sec.name as section_name,
                         COALESCE(cls.name, 'B.Tech CSE') as class_name,
                         COALESCE(c.classroom_name, c.room_number) as classroom_name,
                         c.building_name, c.room_number,
                         TIME_FORMAT(s.start_time, '%h:%i %p') as start_time_formatted,
                         TIME_FORMAT(s.end_time, '%h:%i %p') as end_time_formatted
                  FROM attendance_sessions s
                  JOIN timetables t ON s.timetable_id = t.id
                  JOIN subjects sub ON s.subject_id = sub.id
                  JOIN faculty fac ON s.faculty_id = fac.id
                  JOIN sections sec ON s.section_id = sec.id
                  LEFT JOIN classes cls ON t.class_id = cls.id
                  JOIN classrooms c ON s.classroom_id = c.id
                  WHERE s.section_id = ? AND s.session_date = ?
                  ORDER BY s.start_time ASC, t.period_number ASC";

        $stmt = $db->prepare($query);
        $stmt->execute([$sectionId, $date]);
        $rows = $stmt->fetchAll();

        $todayDate = date('Y-m-d');
        $currentTime = date('H:i:s');
        $periods = [];

        foreach ($rows as $row) {
            $sessionId = (int)$row['id'];

            // Check if student has marked attendance
            $recStmt = $db->prepare("SELECT * FROM attendance WHERE session_id = ? AND student_id = ?");
            $recStmt->execute([$sessionId, $studentId]);
            $record = $recStmt->fetch();

            $statusLabel = 'Upcoming';
            $isMarked = false;
            $canSubmit = false;

            if ($record) {
                $isMarked = true;
                $statusLabel = $record['attendance_status'] ?? ($record['status'] ?: 'Present');
            } elseif ($row['status'] === 'active') {
                $statusLabel = 'Active - Submit Attendance';
                $canSubmit = true;
            } elseif ($row['status'] === 'cancelled' || $row['timetable_status'] === 'cancelled') {
                $statusLabel = 'Cancelled';
            } elseif ($row['status'] === 'closed' || $row['status'] === 'completed') {
                // Closed session where student wasn't marked
                $statusLabel = 'Absent';
            } else {
                // Scheduled session not yet active
                if ($date > $todayDate) {
                    $statusLabel = 'Upcoming';
                } elseif ($date < $todayDate) {
                    $statusLabel = 'Attendance Not Taken';
                } else {
                    if ($currentTime < $row['start_time']) {
                        $statusLabel = 'Upcoming';
                    } elseif ($currentTime >= $row['start_time'] && $currentTime <= $row['end_time']) {
                        $statusLabel = 'Not Started';
                    } else {
                        // Clock passed end time, faculty did not take attendance
                        $statusLabel = 'Attendance Not Taken';
                    }
                }
            }

            $periods[] = [
                'session_id'            => $sessionId,
                'session_code'          => $row['session_code'],
                'period_number'         => (int)$row['period_number'],
                'session_date'          => $row['session_date'],
                'start_time'            => $row['start_time'],
                'end_time'              => $row['end_time'],
                'start_time_formatted'  => $row['start_time_formatted'],
                'end_time_formatted'    => $row['end_time_formatted'],
                'subject_id'            => (int)$row['subject_id'],
                'subject_name'          => $row['subject_name'],
                'subject_code'          => $row['subject_code'],
                'faculty_name'          => $row['faculty_name'],
                'class_name'            => $row['class_name'],
                'classroom_name'        => $row['classroom_name'],
                'room_number'           => $row['room_number'],
                'building_name'         => $row['building_name'],
                'attendance_method'     => $row['attendance_method'] ?? 'QR',
                'session_status'        => $row['status'],
                'student_status'        => $statusLabel,
                'is_marked'             => $isMarked,
                'can_submit'            => $canSubmit,
                'record'                => $record ? [
                    'marked_at'           => $record['marked_at'],
                    'verification_method' => $record['verification_method'] ?? 'QR_GPS',
                    'status'              => $record['attendance_status'] ?? $record['status']
                ] : null
            ];
        }

        return [
            'date'       => $date,
            'day_name'   => date('l', $dateTimestamp),
            'formatted'  => date('d M Y', $dateTimestamp),
            'is_today'   => ($date === $todayDate),
            'periods'    => $periods
        ];
    }

    /**
     * Start attendance for a scheduled timetable period session (Faculty only)
     */
    public static function startPeriodSession(
        int $sessionId,
        int $facultyId,
        string $method = 'QR',
        int $expirationSeconds = 60,
        ?int $customRadius = null
    ): array {
        $db = getDBConnection();
        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Attendance session #$sessionId not found.");
        }

        // Enforce faculty role-based ownership: Faculty can only take attendance for periods assigned to them
        if ((int)$session['faculty_id'] !== $facultyId) {
            throw new Exception("Unauthorized: You are not assigned to instruct this timetable period.");
        }

        // Validate method
        $validMethods = ['QR', 'PIN', 'QR_PIN', 'MANUAL'];
        if (!in_array(strtoupper($method), $validMethods)) {
            $method = 'QR';
        } else {
            $method = strtoupper($method);
        }

        // Check classroom GPS coordinates
        $cStmt = $db->prepare("SELECT * FROM classrooms WHERE id = ?");
        $cStmt->execute([$session['classroom_id']]);
        $classroom = $cStmt->fetch();
        if (!$classroom) {
            throw new Exception("Classroom not found.");
        }

        if ($method !== 'MANUAL' && (empty($classroom['latitude']) || empty($classroom['longitude']) || ((float)$classroom['latitude'] == 0.0 && (float)$classroom['longitude'] == 0.0))) {
            throw new Exception("Classroom '{$classroom['classroom_name']}' has no GPS coordinates configured.");
        }

        $effectiveRadius = (int)($classroom['allowed_radius'] ?? $classroom['allowed_radius_meters'] ?? 50);
        if ($customRadius !== null && $customRadius > 0) {
            $effectiveRadius = $customRadius;
        }

        // Generate tokens
        $tokenData = QRService::generateToken($sessionId, (int)$session['subject_id'], $expirationSeconds);
        $pinData = PINService::generatePIN($expirationSeconds);

        // Update session
        $upd = $db->prepare("UPDATE attendance_sessions SET 
            status = 'active',
            attendance_method = ?,
            opened_by = ?,
            opened_at = NOW(),
            qr_token = ?,
            qr_expires_at = ?,
            pin_code = ?,
            pin_expires_at = ?,
            token = ?,
            token_expires_at = ?,
            expiration_seconds = ?,
            geo_radius = ?,
            started_at = NOW(),
            closed_at = NULL,
            ended_at = NULL
            WHERE id = ? AND faculty_id = ?");

        $upd->execute([
            $method,
            $facultyId,
            $tokenData['token'],
            $tokenData['expires_at'],
            $pinData['pin'],
            $pinData['expires_at'],
            $tokenData['token'],
            $tokenData['expires_at'],
            $expirationSeconds,
            $effectiveRadius,
            $sessionId,
            $facultyId
        ]);

        $payloadText = QRService::buildPayloadText($session['session_code'], $tokenData['token'], $tokenData['expires_at'], (int)$session['subject_id'], (int)$session['section_id']);
        $payloadJSON = QRService::buildJSONPayload($session['session_code'], $sessionId, $tokenData['token'], (int)$session['subject_id'], (int)$session['section_id'], $tokenData['expires_at_unix'], $tokenData['expires_at']);

        logAudit($facultyId, 'START_PERIOD_ATTENDANCE', 'attendance_sessions', $sessionId, "Started {$method} attendance for session {$session['session_code']}");

        return [
            'session_id'            => $sessionId,
            'session_code'          => $session['session_code'],
            'status'                => 'active',
            'attendance_method'     => $method,
            'token'                 => $tokenData['token'],
            'qr_token'              => $tokenData['token'],
            'qr_payload'            => $payloadText,
            'qr_payload_json'       => $payloadJSON,
            'pin_code'              => $pinData['pin'],
            'pin_expires_at'        => $pinData['expires_at'],
            'pin_expires_at_unix'   => $pinData['expires_at_unix'],
            'expires_at'            => $tokenData['expires_at'],
            'expires_at_unix'       => $tokenData['expires_at_unix'],
            'expiration_seconds'    => $expirationSeconds,
            'classroom'             => [
                'name'              => $classroom['classroom_name'] ?? $classroom['room_number'],
                'latitude'          => (float)$classroom['latitude'],
                'longitude'         => (float)$classroom['longitude'],
                'allowed_radius'    => $effectiveRadius
            ]
        ];
    }

    /**
     * Close period attendance session
     */
    public static function closePeriodSession(int $sessionId, int $facultyId): array {
        $db = getDBConnection();
        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Session not found.");
        }
        if ((int)$session['faculty_id'] !== $facultyId) {
            throw new Exception("Unauthorized: You cannot close another faculty member's period.");
        }

        $stmt = $db->prepare("UPDATE attendance_sessions SET status = 'closed', closed_at = NOW(), ended_at = NOW() WHERE id = ? AND faculty_id = ?");
        $stmt->execute([$sessionId, $facultyId]);

        logAudit($facultyId, 'CLOSE_PERIOD_ATTENDANCE', 'attendance_sessions', $sessionId, "Closed period session {$session['session_code']}");

        return self::getSessionStats($sessionId, $facultyId);
    }

    /**
     * Get roster of students for a period session with current marked attendance
     */
    public static function getPeriodRoster(int $sessionId, int $facultyId): array {
        $db = getDBConnection();
        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Session not found.");
        }
        if ((int)$session['faculty_id'] !== $facultyId) {
            throw new Exception("Unauthorized: You cannot access attendance for another faculty's class.");
        }

        $sectionId = (int)$session['section_id'];

        $stmt = $db->prepare("SELECT s.id as student_id, s.name, s.register_number, s.email, s.status as student_status,
                                     a.id as attendance_id,
                                     COALESCE(a.attendance_status, a.status) as marked_status,
                                     a.marked_at, a.marked_by, a.remarks, a.verification_method,
                                     COALESCE(a.distance_meters, a.calculated_distance, 0) as distance_meters
                              FROM students s
                              LEFT JOIN attendance a ON a.session_id = ? AND a.student_id = s.id
                              WHERE s.section_id = ? AND s.status = 'active'
                              ORDER BY s.register_number ASC, s.name ASC");
        $stmt->execute([$sessionId, $sectionId]);
        $roster = $stmt->fetchAll();

        return [
            'session' => [
                'session_id'        => $sessionId,
                'session_code'      => $session['session_code'],
                'session_date'      => $session['session_date'] ?? date('Y-m-d'),
                'subject_name'      => $session['subject_name'],
                'section_name'      => $session['section_name'],
                'classroom_name'    => $session['classroom_name'],
                'status'            => $session['status'],
                'start_time'        => $session['start_time'],
                'end_time'          => $session['end_time']
            ],
            'roster'  => $roster
        ];
    }

    /**
     * Manual Attendance: Mark students Present, Absent, Late, or Excused with audit logging.
     * If session is already finalized/closed, requires a reason and creates an explicit audit entry.
     */
    public static function manualSaveAttendance(
        int $sessionId,
        int $facultyId,
        array $studentRecords,
        ?string $reason = null,
        bool $finalize = false,
        ?int $actingUserId = null
    ): array {
        $db = getDBConnection();
        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Attendance session not found.");
        }
        if ((int)$session['faculty_id'] !== $facultyId) {
            throw new Exception("Unauthorized: You cannot modify attendance for another faculty's period.");
        }

        $isPostFinalization = in_array($session['status'], ['closed', 'completed']);
        if ($isPostFinalization && empty(trim((string)$reason))) {
            throw new Exception("A documented reason or audit record is required when modifying attendance after a period session has been finalized.");
        }

        $todayDate = !empty($session['session_date']) ? $session['session_date'] : date('Y-m-d');
        $nowTime = date('H:i:s');
        $recordedCount = 0;

        $upsert = $db->prepare("INSERT INTO attendance 
            (session_id, attendance_session_id, student_id, faculty_id, subject_id, classroom_id, section_id, 
             attendance_method, date, time, attendance_date, attendance_time, attendance_status, status, 
             marked_at, marked_by, remarks, verification_method, qr_verified, pin_verified, geo_verified, validation_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'MANUAL', ?, ?, ?, ?, ?, ?, NOW(), ?, ?, 'MANUAL', 'N/A', 'N/A', 'YES', 'verified')
            ON DUPLICATE KEY UPDATE 
                attendance_status = VALUES(attendance_status),
                status = VALUES(status),
                marked_at = NOW(),
                marked_by = VALUES(marked_by),
                remarks = VALUES(remarks),
                verification_method = 'MANUAL'");

        foreach ($studentRecords as $rec) {
            $studentId = (int)($rec['student_id'] ?? 0);
            $status = ucfirst(strtolower(trim($rec['status'] ?? 'Present')));
            if (!in_array($status, ['Present', 'Absent', 'Late', 'Excused'])) {
                $status = 'Present';
            }
            $remarks = !empty($rec['remarks']) ? trim($rec['remarks']) : ($reason ?: 'Manual Attendance');

            if ($studentId > 0) {
                $upsert->execute([
                    $sessionId,
                    $sessionId,
                    $studentId,
                    $facultyId,
                    $session['subject_id'],
                    $session['classroom_id'],
                    $session['section_id'],
                    $todayDate,
                    $nowTime,
                    $todayDate,
                    $nowTime,
                    $status,
                    $status,
                    $actingUserId ?? $facultyId,
                    $remarks
                ]);
                $recordedCount++;

                // Send notification to student when attendance is recorded or updated
                try {
                    $stStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
                    $stStmt->execute([$studentId]);
                    $userId = (int)$stStmt->fetchColumn();
                    if ($userId > 0) {
                        NotificationService::send(
                            $userId,
                            'Attendance Status Updated',
                            "Your attendance for {$session['subject_name']} has been marked as {$status}." . ($reason ? " (Note: {$reason})" : ""),
                            'attendance',
                            'normal',
                            '/edu/student/attendance.php'
                        );
                    }
                } catch (Exception $notifE) {}
            }
        }

        // If finalize requested or manual mode completes session
        if ($finalize || $session['status'] === 'scheduled') {
            $updStatus = $db->prepare("UPDATE attendance_sessions SET status = 'closed', closed_at = NOW(), ended_at = NOW(), attendance_method = 'MANUAL', opened_by = COALESCE(opened_by, ?), opened_at = COALESCE(opened_at, NOW()) WHERE id = ?");
            $updStatus->execute([$actingUserId ?? $facultyId, $sessionId]);
        }

        // Record audit trail
        $auditAction = $isPostFinalization ? 'ATTENDANCE_MODIFIED_AFTER_FINALIZATION' : 'MANUAL_ATTENDANCE_RECORDED';
        $auditDetails = "Recorded manual attendance for {$recordedCount} students in session {$session['session_code']}. Reason/Remarks: " . ($reason ?: 'Initial manual submission');
        logAudit($actingUserId ?? $facultyId, $auditAction, 'attendance_sessions', $sessionId, $auditDetails);

        return [
            'success'        => true,
            'session_id'     => $sessionId,
            'recorded_count' => $recordedCount,
            'is_finalized'   => ($finalize || $isPostFinalization),
            'message'        => "Manual attendance successfully recorded for {$recordedCount} students."
        ];
    }

    /**
     * Submit and finalize period attendance roster
     */
    public static function submitPeriodAttendance(
        int $sessionId,
        int $facultyId,
        array $studentRecords,
        bool $finalize = true,
        ?string $reason = null,
        ?int $actingUserId = null
    ): array {
        $result = self::manualSaveAttendance($sessionId, $facultyId, $studentRecords, $reason, $finalize, $actingUserId);
        $session = self::findSession($sessionId);
        return [
            'success'          => true,
            'session'          => $session,
            'processed_count'  => $result['recorded_count'],
            'is_finalized'     => $result['is_finalized'],
            'message'          => $result['message']
        ];
    }

    /**
     * Get subject-wise attendance statistics and term percentage for student
     */
    public static function getStudentAttendanceSummary(int $studentId): array {
        $db = getDBConnection();

        $studStmt = $db->prepare("SELECT s.*, sec.name as section_name FROM students s JOIN sections sec ON s.section_id = sec.id WHERE s.id = ?");
        $studStmt->execute([$studentId]);
        $student = $studStmt->fetch();
        if (!$student) {
            throw new Exception("Student not found.");
        }
        $sectionId = (int)$student['section_id'];

        $subStmt = $db->prepare("SELECT s.*, fac.name as faculty_name 
                                 FROM subjects s
                                 LEFT JOIN faculty_subjects fs ON s.id = fs.subject_id AND fs.section_id = ?
                                 LEFT JOIN faculty fac ON fs.faculty_id = fac.id
                                 WHERE s.department_id = ?
                                 ORDER BY s.subject_name ASC");
        $subStmt->execute([$sectionId, $student['department_id'] ?? 1]);
        $subjects = $subStmt->fetchAll();

        $stats = [];
        $totalConducted = 0;
        $totalAttended = 0;

        foreach ($subjects as $sub) {
            // Count completed sessions for this subject & section
            $sessStmt = $db->prepare("SELECT COUNT(*) FROM attendance_sessions WHERE subject_id = ? AND section_id = ? AND status IN ('closed', 'completed')");
            $sessStmt->execute([$sub['id'], $sectionId]);
            $conducted = (int)$sessStmt->fetchColumn();

            // Count attended
            $attStmt = $db->prepare("SELECT COUNT(*) FROM attendance a 
                                     JOIN attendance_sessions s ON a.session_id = s.id 
                                     WHERE a.student_id = ? AND s.subject_id = ? AND (a.attendance_status = 'Present' OR a.status = 'Present' OR a.status = 'PRESENT')");
            $attStmt->execute([$studentId, $sub['id']]);
            $attended = (int)$attStmt->fetchColumn();

            $pct = $conducted > 0 ? round(($attended / $conducted) * 100, 1) : 100.0;
            $totalConducted += $conducted;
            $totalAttended += $attended;

            $stats[] = [
                'subject_id'     => (int)$sub['id'],
                'subject_name'   => $sub['subject_name'],
                'subject_code'   => $sub['subject_code'],
                'faculty_name'   => $sub['faculty_name'] ?? 'Instructor',
                'conducted'      => $conducted,
                'attended'       => $attended,
                'absent'         => max(0, $conducted - $attended),
                'percentage'     => $pct,
                'is_eligible'    => ($pct >= 75.0)
            ];
        }

        $overallPct = $totalConducted > 0 ? round(($totalAttended / $totalConducted) * 100, 1) : 100.0;

        return [
            'overall_percentage' => $overallPct,
            'is_eligible'        => ($overallPct >= 75.0),
            'total_conducted'    => $totalConducted,
            'total_attended'     => $totalAttended,
            'total_absent'       => max(0, $totalConducted - $totalAttended),
            'subjects'           => $stats
        ];
    }

    /**
     * Calculate attendance statistics according to institutional policy
     * Formula: Attendance Percentage = Counted Attended Periods / Eligible Recorded Periods * 100
     */
    public static function calculateAttendanceStats(int $present, int $late, int $absent, int $excused, int $conducted = 0): array {
        $db = getDBConnection();
        $countLate = true;
        $excludeExcused = true;
        try {
            $st = $db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('attendance_count_late_as_present', 'attendance_exclude_excused')")->fetchAll(PDO::FETCH_KEY_PAIR);
            if (isset($st['attendance_count_late_as_present'])) {
                $countLate = ((int)$st['attendance_count_late_as_present'] === 1);
            }
            if (isset($st['attendance_exclude_excused'])) {
                $excludeExcused = ((int)$st['attendance_exclude_excused'] === 1);
            }
        } catch (Exception $e) {}

        $countedAttended = $present + ($countLate ? $late : 0);
        $eligibleRecorded = $present + $late + $absent + ($excludeExcused ? 0 : $excused);

        $percentage = $eligibleRecorded > 0 ? round(($countedAttended / $eligibleRecorded) * 100, 1) : 100.0;

        return [
            'present'           => $present,
            'late'              => $late,
            'absent'            => $absent,
            'excused'           => $excused,
            'counted_attended'  => $countedAttended,
            'eligible_recorded' => $eligibleRecorded,
            'percentage'        => $percentage,
            'formula_display'   => "{$countedAttended} / {$eligibleRecorded} (" . number_format($percentage, 1) . "%)",
            'is_shortage'       => ($percentage < 75.0)
        ];
    }

    /**
     * Get faculty period schedule for an entire week (Monday to Saturday)
     */
    public static function getFacultyWeeklySchedule(int $facultyId, string $weekDate): array {
        $ts = strtotime($weekDate);
        if ($ts === false) $ts = time();
        $dayNum = (int)date('N', $ts); // 1 = Monday ... 7 = Sunday
        $mondayTs = strtotime('-' . ($dayNum - 1) . ' days', $ts);

        $weekDays = [];
        for ($i = 0; $i < 6; $i++) {
            $d = date('Y-m-d', strtotime("+{$i} days", $mondayTs));
            $weekDays[] = self::getFacultyPeriodSchedule($facultyId, $d);
        }

        return [
            'week_start' => date('Y-m-d', $mondayTs),
            'week_end'   => date('Y-m-d', strtotime('+5 days', $mondayTs)),
            'days'       => $weekDays
        ];
    }

    /**
     * Admin: Institution-wide period attendance monitoring for all classes, sections, and subjects
     */
    public static function getAdminClassOverview(
        string $date,
        ?int $departmentId = null,
        ?int $classId = null,
        ?int $sectionId = null,
        ?int $subjectId = null,
        ?int $facultyId = null,
        ?string $statusFilter = null
    ): array {
        $db = getDBConnection();
        $ts = strtotime($date);
        if ($ts === false) {
            $date = date('Y-m-d');
            $ts = time();
        }

        // 1. Ensure daily sessions exist for this date
        self::ensureDailySessions($date);

        // 2. Query period sessions on this date
        $sql = "SELECT s.*, 
                       t.period_number, t.day_of_week, t.status as timetable_status,
                       t.class_id, t.academic_year_id, t.semester_id,
                       sub.subject_name, sub.subject_code,
                       sec.name as section_name, sec.id as section_id,
                       cls.name as class_name, cls.code as class_code,
                       dept.id as department_id, dept.name as department_name, dept.code as department_code,
                       fac.name as faculty_name, fac.employee_id, fac.id as faculty_id,
                       COALESCE(c.classroom_name, c.room_number) as classroom_name,
                       c.building_name, c.room_number,
                       TIME_FORMAT(s.start_time, '%h:%i %p') as start_time_formatted,
                       TIME_FORMAT(s.end_time, '%h:%i %p') as end_time_formatted
                FROM attendance_sessions s
                JOIN timetables t ON s.timetable_id = t.id
                JOIN subjects sub ON s.subject_id = sub.id
                JOIN sections sec ON s.section_id = sec.id
                LEFT JOIN classes cls ON t.class_id = cls.id
                LEFT JOIN departments dept ON cls.department_id = dept.id
                JOIN faculty fac ON s.faculty_id = fac.id
                JOIN classrooms c ON s.classroom_id = c.id
                WHERE s.session_date = ?";
        
        $params = [$date];

        if ($departmentId !== null && $departmentId > 0) {
            $sql .= " AND (cls.department_id = ? OR dept.id = ?)";
            $params[] = $departmentId;
            $params[] = $departmentId;
        }
        if ($classId !== null && $classId > 0) {
            $sql .= " AND t.class_id = ?";
            $params[] = $classId;
        }
        if ($sectionId !== null && $sectionId > 0) {
            $sql .= " AND s.section_id = ?";
            $params[] = $sectionId;
        }
        if ($subjectId !== null && $subjectId > 0) {
            $sql .= " AND s.subject_id = ?";
            $params[] = $subjectId;
        }
        if ($facultyId !== null && $facultyId > 0) {
            $sql .= " AND s.faculty_id = ?";
            $params[] = $facultyId;
        }

        $sql .= " ORDER BY s.start_time ASC, t.period_number ASC, cls.name ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $todayDate = date('Y-m-d');
        $currentTime = date('H:i:s');

        $periods = [];
        $periodsNotTaken = [];
        $facultyCompliance = [];

        $kpi = [
            'total_periods'           => count($rows),
            'completed'               => 0,
            'active'                  => 0,
            'not_started'             => 0,
            'attendance_not_taken'    => 0,
            'cancelled'               => 0,
            'upcoming'                => 0,
            'total_enrolled'          => 0,
            'total_present'           => 0,
            'total_absent'            => 0,
            'total_late'              => 0,
            'total_excused'           => 0
        ];

        foreach ($rows as $row) {
            $sessionId = (int)$row['id'];
            $secId = (int)$row['section_id'];
            $facId = (int)$row['faculty_id'];

            // Total enrolled active students in section
            $studStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE section_id = ? AND status = 'active'");
            $studStmt->execute([$secId]);
            $enrolled = (int)$studStmt->fetchColumn();

            // Counts of marked attendance
            $presStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Present' OR status = 'Present' OR status = 'PRESENT')");
            $presStmt->execute([$sessionId, $sessionId]);
            $present = (int)$presStmt->fetchColumn();

            $lateStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Late' OR status = 'Late')");
            $lateStmt->execute([$sessionId, $sessionId]);
            $late = (int)$lateStmt->fetchColumn();

            $excStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Excused' OR status = 'Excused')");
            $excStmt->execute([$sessionId, $sessionId]);
            $excused = (int)$excStmt->fetchColumn();

            $absStmt = $db->prepare("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND (attendance_status = 'Absent' OR status = 'Absent')");
            $absStmt->execute([$sessionId, $sessionId]);
            $absent = (int)$absStmt->fetchColumn();

            $markedTotal = $present + $late + $excused + $absent;

            // Session & Faculty status resolution
            $periodStatus = 'Upcoming';
            $facultyStatus = 'Upcoming';

            if ($row['status'] === 'cancelled' || $row['timetable_status'] === 'cancelled') {
                $periodStatus = 'Cancelled';
                $facultyStatus = 'Cancelled';
                $kpi['cancelled']++;
            } elseif ($row['status'] === 'active') {
                $periodStatus = 'Active';
                $facultyStatus = 'Started';
                $kpi['active']++;
            } elseif ($row['status'] === 'closed' || $row['status'] === 'completed' || $markedTotal > 0) {
                $periodStatus = 'Completed';
                $facultyStatus = 'Completed';
                $unmarked = max(0, $enrolled - ($present + $late + $excused + $absent));
                $absent += $unmarked;
                $kpi['completed']++;
            } else {
                // Scheduled session where attendance was not taken yet
                if ($date < $todayDate) {
                    $periodStatus = 'Attendance Not Taken';
                    $facultyStatus = 'Missed';
                    $kpi['attendance_not_taken']++;
                    // Section 1 Rule: Do not automatically mark students absent just because a faculty member has not submitted attendance.
                    $present = 0; $absent = 0; $late = 0; $excused = 0;
                } elseif ($date > $todayDate) {
                    $periodStatus = 'Upcoming';
                    $facultyStatus = 'Upcoming';
                    $kpi['upcoming']++;
                    $present = 0; $absent = 0; $late = 0; $excused = 0;
                } else {
                    // Today
                    if ($currentTime < $row['start_time']) {
                        $periodStatus = 'Upcoming';
                        $facultyStatus = 'Upcoming';
                        $kpi['upcoming']++;
                        $present = 0; $absent = 0; $late = 0; $excused = 0;
                    } elseif ($currentTime >= $row['start_time'] && $currentTime <= $row['end_time']) {
                        $periodStatus = 'Not Started';
                        $facultyStatus = 'Not Started';
                        $kpi['not_started']++;
                        $present = 0; $absent = 0; $late = 0; $excused = 0;
                    } else {
                        $periodStatus = 'Attendance Not Taken';
                        $facultyStatus = 'Missed';
                        $kpi['attendance_not_taken']++;
                        $present = 0; $absent = 0; $late = 0; $excused = 0;
                    }
                }
            }

            // Faculty tracking tally
            if (!isset($facultyCompliance[$facId])) {
                $facultyCompliance[$facId] = [
                    'faculty_id'    => $facId,
                    'faculty_name'  => $row['faculty_name'],
                    'employee_id'   => $row['employee_id'],
                    'total_periods' => 0,
                    'completed'     => 0,
                    'active'        => 0,
                    'missed'        => 0,
                    'upcoming'      => 0
                ];
            }
            $facultyCompliance[$facId]['total_periods']++;
            if ($facultyStatus === 'Completed') $facultyCompliance[$facId]['completed']++;
            elseif ($facultyStatus === 'Started') $facultyCompliance[$facId]['active']++;
            elseif ($facultyStatus === 'Missed') $facultyCompliance[$facId]['missed']++;
            else $facultyCompliance[$facId]['upcoming']++;

            $stats = self::calculateAttendanceStats($present, $late, $absent, $excused, ($periodStatus === 'Completed' ? 1 : 0));

            $kpi['total_enrolled'] += $enrolled;
            $kpi['total_present']  += $present;
            $kpi['total_absent']   += $absent;
            $kpi['total_late']     += $late;
            $kpi['total_excused']  += $excused;

            $item = [
                'session_id'            => $sessionId,
                'session_code'          => $row['session_code'],
                'timetable_id'          => (int)$row['timetable_id'],
                'period_number'         => (int)$row['period_number'],
                'day_of_week'           => $row['day_of_week'],
                'session_date'          => $row['session_date'],
                'start_time'            => $row['start_time'],
                'end_time'              => $row['end_time'],
                'start_time_formatted'  => $row['start_time_formatted'],
                'end_time_formatted'    => $row['end_time_formatted'],
                'department_id'         => (int)$row['department_id'],
                'department_name'       => $row['department_name'],
                'class_id'              => (int)$row['class_id'],
                'class_name'            => $row['class_name'],
                'section_id'            => $secId,
                'section_name'          => $row['section_name'],
                'subject_id'            => (int)$row['subject_id'],
                'subject_name'          => $row['subject_name'],
                'subject_code'          => $row['subject_code'],
                'faculty_id'            => $facId,
                'faculty_name'          => $row['faculty_name'],
                'employee_id'           => $row['employee_id'],
                'classroom_id'          => (int)$row['classroom_id'],
                'classroom_name'        => $row['classroom_name'],
                'room_number'           => $row['room_number'],
                'attendance_method'     => $row['attendance_method'] ?? 'QR',
                'session_status'        => $row['status'],
                'period_status'         => $periodStatus,
                'faculty_status'        => $facultyStatus,
                'total_enrolled'        => $enrolled,
                'present_count'         => $present,
                'absent_count'          => $absent,
                'late_count'            => $late,
                'excused_count'         => $excused,
                'marked_total'          => $markedTotal,
                'stats'                 => $stats
            ];

            if ($periodStatus === 'Attendance Not Taken') {
                $periodsNotTaken[] = $item;
            }

            // Apply optional statusFilter
            if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
                if (strtolower($statusFilter) === 'not_taken' && $periodStatus !== 'Attendance Not Taken') {
                    continue;
                } elseif (strtolower($statusFilter) !== 'not_taken' && strtolower($periodStatus) !== strtolower($statusFilter)) {
                    continue;
                }
            }

            $periods[] = $item;
        }

        $overallStats = self::calculateAttendanceStats($kpi['total_present'], $kpi['total_late'], $kpi['total_absent'], $kpi['total_excused'], $kpi['completed']);

        return [
            'date'                  => $date,
            'day_name'              => date('l', $ts),
            'formatted'             => date('d M Y', $ts),
            'is_today'              => ($date === $todayDate),
            'kpi'                   => $kpi,
            'overall_stats'         => $overallStats,
            'periods'               => $periods,
            'periods_not_taken'     => $periodsNotTaken,
            'faculty_compliance'    => array_values($facultyCompliance)
        ];
    }

    /**
     * Admin / Authorized Faculty Attendance Correction with Audit Trail & Student Notification
     */
    public static function correctAttendance(
        int $sessionId,
        int $studentId,
        string $newStatus,
        string $reason,
        int $actingUserId,
        ?string $ip = null
    ): array {
        $db = getDBConnection();
        $reason = trim($reason);
        if (empty($reason)) {
            throw new Exception("A documented correction reason is required for administrative audit logs.");
        }

        $newStatus = ucfirst(strtolower(trim($newStatus)));
        if (!in_array($newStatus, ['Present', 'Absent', 'Late', 'Excused'])) {
            throw new Exception("Invalid attendance status. Must be Present, Absent, Late, or Excused.");
        }

        $session = self::findSession($sessionId);
        if (!$session) {
            throw new Exception("Attendance session #$sessionId not found.");
        }

        $stStmt = $db->prepare("SELECT s.*, u.id as user_id FROM students s LEFT JOIN users u ON s.user_id = u.id WHERE s.id = ?");
        $stStmt->execute([$studentId]);
        $student = $stStmt->fetch();
        if (!$student) {
            throw new Exception("Student #$studentId not found.");
        }

        // Fetch current status if any
        $curStmt = $db->prepare("SELECT id, status, attendance_status, remarks FROM attendance WHERE (session_id = ? OR attendance_session_id = ?) AND student_id = ?");
        $curStmt->execute([$sessionId, $sessionId, $studentId]);
        $current = $curStmt->fetch();
        $oldStatus = $current ? ($current['attendance_status'] ?? ($current['status'] ?: 'Absent')) : 'Unrecorded';

        $sessDate = !empty($session['session_date']) ? $session['session_date'] : date('Y-m-d');
        $nowTime = date('H:i:s');
        $ip = $ip ?: ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        // Upsert into attendance
        $upsert = $db->prepare("INSERT INTO attendance 
            (session_id, attendance_session_id, student_id, faculty_id, subject_id, classroom_id, section_id,
             attendance_method, date, time, attendance_date, attendance_time, attendance_status, status,
             marked_at, marked_by, remarks, verification_method, qr_verified, pin_verified, geo_verified, validation_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'MANUAL', ?, ?, ?, ?, ?, ?, NOW(), ?, ?, 'ADMIN_CORRECTION', 'N/A', 'N/A', 'YES', 'verified')
            ON DUPLICATE KEY UPDATE 
                attendance_status = VALUES(attendance_status),
                status = VALUES(status),
                marked_at = NOW(),
                marked_by = VALUES(marked_by),
                remarks = VALUES(remarks),
                verification_method = 'ADMIN_CORRECTION'");

        $upsert->execute([
            $sessionId,
            $sessionId,
            $studentId,
            $session['faculty_id'],
            $session['subject_id'],
            $session['classroom_id'],
            $session['section_id'],
            $sessDate,
            $nowTime,
            $sessDate,
            $nowTime,
            $newStatus,
            $newStatus,
            $actingUserId,
            $reason
        ]);

        // Insert into attendance_corrections table
        $corrStmt = $db->prepare("INSERT INTO attendance_corrections 
            (session_id, student_id, changed_by_user_id, old_status, new_status, reason, ip_address) 
            VALUES (?, ?, ?, ?, ?, ?, ?)");
        $corrStmt->execute([
            $sessionId,
            $studentId,
            $actingUserId,
            $oldStatus,
            $newStatus,
            $reason,
            $ip
        ]);
        $correctionId = (int)$db->lastInsertId();

        // System audit log
        logAudit(
            $actingUserId,
            'ADMIN_ATTENDANCE_CORRECTION',
            'attendance',
            $sessionId,
            "Corrected student {$student['name']} ({$student['register_number']}) attendance from '{$oldStatus}' to '{$newStatus}' in session {$session['session_code']}. Reason: {$reason}"
        );

        // Send in-app notification to student
        if (!empty($student['user_id'])) {
            try {
                NotificationService::send(
                    (int)$student['user_id'],
                    'Attendance Record Corrected',
                    "Your attendance for {$session['subject_name']} on {$sessDate} was updated from {$oldStatus} to {$newStatus}. Reason: {$reason}",
                    'attendance',
                    'normal',
                    '/edu/student/attendance.php'
                );
            } catch (Exception $e) {}
        }

        return [
            'success'       => true,
            'correction_id' => $correctionId,
            'session_id'    => $sessionId,
            'student_id'    => $studentId,
            'student_name'  => $student['name'],
            'old_status'    => $oldStatus,
            'new_status'    => $newStatus,
            'reason'        => $reason,
            'message'       => "Attendance for {$student['name']} successfully corrected to {$newStatus}."
        ];
    }

    /**
     * Generate Comprehensive Attendance Reports across all 12 report types with filtering
     */
    public static function getAttendanceReports(array $filters, string $userRole = 'Admin', ?int $facultyId = null): array {
        $db = getDBConnection();

        $type        = strtolower(trim($filters['type'] ?? 'student'));
        $startDate   = trim($filters['start_date'] ?? '');
        $endDate     = trim($filters['end_date'] ?? '');
        $yearId      = (int)($filters['academic_year_id'] ?? 0);
        $semesterId  = (int)($filters['semester_id'] ?? 0);
        $deptId      = (int)($filters['department_id'] ?? 0);
        $classId     = (int)($filters['class_id'] ?? 0);
        $sectionId   = (int)($filters['section_id'] ?? 0);
        $subjectId   = (int)($filters['subject_id'] ?? 0);
        $filterFacId = (int)($filters['faculty_id'] ?? 0);
        $studentQ    = trim($filters['student'] ?? '');
        $status      = trim($filters['status'] ?? '');

        // Role restriction for faculty
        if ($userRole === 'Faculty' && $facultyId > 0) {
            $filterFacId = $facultyId;
        }

        // Base student query
        $sql = "SELECT s.id as student_id, s.name as student_name, s.register_number, s.email,
                       sec.id as section_id, sec.name as section_name,
                       cls.id as class_id, cls.name as class_name, cls.code as class_code,
                       dept.name as department_name, dept.code as department_code,
                       sub.id as subject_id, sub.subject_name, sub.subject_code,
                       fac.name as faculty_name,
                       sess.id as session_id, sess.session_code, sess.session_date, sess.start_time, sess.end_time,
                       sess.attendance_method, sess.status as session_status,
                       t.period_number,
                       a.id as attendance_id,
                       COALESCE(a.attendance_status, a.status, 'Absent') as marked_status,
                       a.marked_at, a.remarks, a.verification_method
                FROM attendance_sessions sess
                JOIN timetables t ON sess.timetable_id = t.id
                JOIN subjects sub ON sess.subject_id = sub.id
                JOIN sections sec ON sess.section_id = sec.id
                LEFT JOIN classes cls ON t.class_id = cls.id
                LEFT JOIN departments dept ON cls.department_id = dept.id
                JOIN faculty fac ON sess.faculty_id = fac.id
                JOIN students s ON s.section_id = sec.id AND s.status = 'active'
                LEFT JOIN attendance a ON a.session_id = sess.id AND a.student_id = s.id
                WHERE sess.status IN ('closed', 'completed', 'active')";

        $params = [];

        if (!empty($startDate)) {
            $sql .= " AND sess.session_date >= ?";
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $sql .= " AND sess.session_date <= ?";
            $params[] = $endDate;
        }
        if ($yearId > 0) {
            $sql .= " AND t.academic_year_id = ?";
            $params[] = $yearId;
        }
        if ($semesterId > 0) {
            $sql .= " AND t.semester_id = ?";
            $params[] = $semesterId;
        }
        if ($deptId > 0) {
            $sql .= " AND (cls.department_id = ? OR dept.id = ?)";
            $params[] = $deptId;
            $params[] = $deptId;
        }
        if ($classId > 0) {
            $sql .= " AND t.class_id = ?";
            $params[] = $classId;
        }
        if ($sectionId > 0) {
            $sql .= " AND sess.section_id = ?";
            $params[] = $sectionId;
        }
        if ($subjectId > 0) {
            $sql .= " AND sess.subject_id = ?";
            $params[] = $subjectId;
        }
        if ($filterFacId > 0) {
            $sql .= " AND sess.faculty_id = ?";
            $params[] = $filterFacId;
        }
        if (!empty($studentQ)) {
            $sql .= " AND (s.name LIKE ? OR s.register_number LIKE ?)";
            $params[] = "%$studentQ%";
            $params[] = "%$studentQ%";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $allRecords = $stmt->fetchAll();

        // Summary grouping based on requested report type
        $reportData = [];
        $totalEligibleOverall = 0;
        $totalPresentOverall  = 0;
        $totalAbsentOverall   = 0;
        $totalLateOverall     = 0;
        $totalExcusedOverall  = 0;

        if ($type === 'student') {
            // Student-wise report grouped by Student + Subject
            $grouped = [];
            foreach ($allRecords as $r) {
                $key = $r['student_id'] . '_' . $r['subject_id'];
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'student_id'       => (int)$r['student_id'],
                        'student_name'     => $r['student_name'],
                        'register_number'  => $r['register_number'],
                        'class_name'       => $r['class_name'],
                        'section_name'     => $r['section_name'],
                        'subject_id'       => (int)$r['subject_id'],
                        'subject_name'     => $r['subject_name'],
                        'subject_code'     => $r['subject_code'],
                        'faculty_name'     => $r['faculty_name'],
                        'eligible_periods' => 0,
                        'present_count'    => 0,
                        'absent_count'     => 0,
                        'late_count'       => 0,
                        'excused_count'    => 0
                    ];
                }
                $grouped[$key]['eligible_periods']++;
                $st = strtolower($r['marked_status']);
                if ($st === 'present') $grouped[$key]['present_count']++;
                elseif ($st === 'late') $grouped[$key]['late_count']++;
                elseif ($st === 'excused') $grouped[$key]['excused_count']++;
                else $grouped[$key]['absent_count']++;
            }

            foreach ($grouped as $row) {
                $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                $row['stats'] = $calc;
                $row['attendance_percentage'] = $calc['percentage'];
                $row['formula_display'] = $calc['formula_display'];

                $totalPresentOverall += $row['present_count'];
                $totalLateOverall    += $row['late_count'];
                $totalAbsentOverall  += $row['absent_count'];
                $totalExcusedOverall += $row['excused_count'];
                $totalEligibleOverall += $row['eligible_periods'];

                if (!empty($status) && $status !== 'all') {
                    if (strtolower($status) === 'present' && $row['present_count'] === 0) continue;
                    if (strtolower($status) === 'absent' && $row['absent_count'] === 0) continue;
                    if (strtolower($status) === 'shortage' && !$calc['is_shortage']) continue;
                }

                $reportData[] = $row;
            }

        } elseif ($type === 'class' || $type === 'section') {
            // Class / Section grouped summary
            $grouped = [];
            foreach ($allRecords as $r) {
                $groupKey = ($type === 'class') ? ($r['class_id'] . '_' . $r['subject_id']) : ($r['section_id'] . '_' . $r['subject_id']);
                if (!isset($grouped[$groupKey])) {
                    $grouped[$groupKey] = [
                        'class_name'       => $r['class_name'],
                        'class_code'       => $r['class_code'],
                        'section_name'     => $r['section_name'],
                        'subject_name'     => $r['subject_name'],
                        'subject_code'     => $r['subject_code'],
                        'faculty_name'     => $r['faculty_name'],
                        'eligible_periods' => 0,
                        'present_count'    => 0,
                        'absent_count'     => 0,
                        'late_count'       => 0,
                        'excused_count'    => 0
                    ];
                }
                $grouped[$groupKey]['eligible_periods']++;
                $st = strtolower($r['marked_status']);
                if ($st === 'present') $grouped[$groupKey]['present_count']++;
                elseif ($st === 'late') $grouped[$groupKey]['late_count']++;
                elseif ($st === 'excused') $grouped[$groupKey]['excused_count']++;
                else $grouped[$groupKey]['absent_count']++;
            }

            foreach ($grouped as $row) {
                $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                $row['stats'] = $calc;
                $row['attendance_percentage'] = $calc['percentage'];
                $row['formula_display'] = $calc['formula_display'];
                $totalPresentOverall += $row['present_count'];
                $totalLateOverall    += $row['late_count'];
                $totalAbsentOverall  += $row['absent_count'];
                $totalExcusedOverall += $row['excused_count'];
                $totalEligibleOverall += $row['eligible_periods'];
                $reportData[] = $row;
            }

        } elseif ($type === 'subject') {
            // Subject-wise report
            $grouped = [];
            foreach ($allRecords as $r) {
                $key = $r['subject_id'];
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'subject_id'       => (int)$r['subject_id'],
                        'subject_name'     => $r['subject_name'],
                        'subject_code'     => $r['subject_code'],
                        'department_name'  => $r['department_name'],
                        'eligible_periods' => 0,
                        'present_count'    => 0,
                        'absent_count'     => 0,
                        'late_count'       => 0,
                        'excused_count'    => 0
                    ];
                }
                $grouped[$key]['eligible_periods']++;
                $st = strtolower($r['marked_status']);
                if ($st === 'present') $grouped[$key]['present_count']++;
                elseif ($st === 'late') $grouped[$key]['late_count']++;
                elseif ($st === 'excused') $grouped[$key]['excused_count']++;
                else $grouped[$key]['absent_count']++;
            }

            foreach ($grouped as $row) {
                $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                $row['stats'] = $calc;
                $row['attendance_percentage'] = $calc['percentage'];
                $row['formula_display'] = $calc['formula_display'];
                $totalPresentOverall += $row['present_count'];
                $totalLateOverall    += $row['late_count'];
                $totalAbsentOverall  += $row['absent_count'];
                $totalExcusedOverall += $row['excused_count'];
                $totalEligibleOverall += $row['eligible_periods'];
                $reportData[] = $row;
            }

        } elseif ($type === 'faculty') {
            // Faculty-wise report
            $grouped = [];
            foreach ($allRecords as $r) {
                $key = $r['faculty_name'];
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'faculty_name'     => $r['faculty_name'],
                        'eligible_periods' => 0,
                        'present_count'    => 0,
                        'absent_count'     => 0,
                        'late_count'       => 0,
                        'excused_count'    => 0
                    ];
                }
                $grouped[$key]['eligible_periods']++;
                $st = strtolower($r['marked_status']);
                if ($st === 'present') $grouped[$key]['present_count']++;
                elseif ($st === 'late') $grouped[$key]['late_count']++;
                elseif ($st === 'excused') $grouped[$key]['excused_count']++;
                else $grouped[$key]['absent_count']++;
            }

            foreach ($grouped as $row) {
                $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                $row['stats'] = $calc;
                $row['attendance_percentage'] = $calc['percentage'];
                $row['formula_display'] = $calc['formula_display'];
                $totalPresentOverall += $row['present_count'];
                $totalLateOverall    += $row['late_count'];
                $totalAbsentOverall  += $row['absent_count'];
                $totalExcusedOverall += $row['excused_count'];
                $totalEligibleOverall += $row['eligible_periods'];
                $reportData[] = $row;
            }

        } elseif ($type === 'daily' || $type === 'weekly' || $type === 'monthly') {
            // Date-aggregated report
            $grouped = [];
            foreach ($allRecords as $r) {
                if ($type === 'daily') {
                    $dateKey = $r['session_date'];
                    $dateLabel = date('d M Y (D)', strtotime($r['session_date']));
                } elseif ($type === 'weekly') {
                    $dateKey = date('Y-\WW', strtotime($r['session_date']));
                    $dateLabel = 'Week ' . date('W, Y', strtotime($r['session_date']));
                } else {
                    $dateKey = date('Y-m', strtotime($r['session_date']));
                    $dateLabel = date('F Y', strtotime($r['session_date']));
                }

                if (!isset($grouped[$dateKey])) {
                    $grouped[$dateKey] = [
                        'period_label'     => $dateLabel,
                        'date_key'         => $dateKey,
                        'eligible_periods' => 0,
                        'present_count'    => 0,
                        'absent_count'     => 0,
                        'late_count'       => 0,
                        'excused_count'    => 0
                    ];
                }
                $grouped[$dateKey]['eligible_periods']++;
                $st = strtolower($r['marked_status']);
                if ($st === 'present') $grouped[$dateKey]['present_count']++;
                elseif ($st === 'late') $grouped[$dateKey]['late_count']++;
                elseif ($st === 'excused') $grouped[$dateKey]['excused_count']++;
                else $grouped[$dateKey]['absent_count']++;
            }

            foreach ($grouped as $row) {
                $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                $row['stats'] = $calc;
                $row['attendance_percentage'] = $calc['percentage'];
                $row['formula_display'] = $calc['formula_display'];
                $totalPresentOverall += $row['present_count'];
                $totalLateOverall    += $row['late_count'];
                $totalAbsentOverall  += $row['absent_count'];
                $totalExcusedOverall += $row['excused_count'];
                $totalEligibleOverall += $row['eligible_periods'];
                $reportData[] = $row;
            }

        } elseif ($type === 'not_taken') {
            // Periods where attendance was not taken
            $ntSql = "SELECT s.*, sub.subject_name, sub.subject_code, sec.name as section_name,
                             cls.name as class_name, fac.name as faculty_name,
                             COALESCE(c.classroom_name, c.room_number) as classroom_name,
                             t.period_number
                      FROM attendance_sessions s
                      JOIN timetables t ON s.timetable_id = t.id
                      JOIN subjects sub ON s.subject_id = sub.id
                      JOIN sections sec ON s.section_id = sec.id
                      LEFT JOIN classes cls ON t.class_id = cls.id
                      JOIN faculty fac ON s.faculty_id = fac.id
                      JOIN classrooms c ON s.classroom_id = c.id
                      WHERE s.status = 'scheduled' AND (s.session_date < CURDATE() OR (s.session_date = CURDATE() AND s.end_time < CURTIME()))";
            $ntParams = [];
            if ($sectionId > 0) {
                $ntSql .= " AND s.section_id = ?";
                $ntParams[] = $sectionId;
            }
            if ($subjectId > 0) {
                $ntSql .= " AND s.subject_id = ?";
                $ntParams[] = $subjectId;
            }
            if ($filterFacId > 0) {
                $ntSql .= " AND s.faculty_id = ?";
                $ntParams[] = $filterFacId;
            }
            $ntSql .= " ORDER BY s.session_date DESC, s.start_time ASC";
            $ntStmt = $db->prepare($ntSql);
            $ntStmt->execute($ntParams);
            $reportData = $ntStmt->fetchAll();

        } elseif ($type === 'shortage') {
            // Low attendance students (< 75%)
            $studSummary = [];
            foreach ($allRecords as $r) {
                $sid = $r['student_id'];
                if (!isset($studSummary[$sid])) {
                    $studSummary[$sid] = [
                        'student_id'       => (int)$r['student_id'],
                        'student_name'     => $r['student_name'],
                        'register_number'  => $r['register_number'],
                        'class_name'       => $r['class_name'],
                        'section_name'     => $r['section_name'],
                        'department_name'  => $r['department_name'],
                        'eligible_periods' => 0,
                        'present_count'    => 0,
                        'absent_count'     => 0,
                        'late_count'       => 0,
                        'excused_count'    => 0
                    ];
                }
                $studSummary[$sid]['eligible_periods']++;
                $st = strtolower($r['marked_status']);
                if ($st === 'present') $studSummary[$sid]['present_count']++;
                elseif ($st === 'late') $studSummary[$sid]['late_count']++;
                elseif ($st === 'excused') $studSummary[$sid]['excused_count']++;
                else $studSummary[$sid]['absent_count']++;
            }

            foreach ($studSummary as $row) {
                $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                if ($calc['is_shortage']) {
                    $row['stats'] = $calc;
                    $row['attendance_percentage'] = $calc['percentage'];
                    $row['formula_display'] = $calc['formula_display'];
                    $reportData[] = $row;
                }
            }

        } elseif ($type === 'method') {
            // QR vs PIN vs MANUAL method summary
            $grouped = ['QR' => 0, 'PIN' => 0, 'QR_PIN' => 0, 'MANUAL' => 0];
            foreach ($allRecords as $r) {
                $m = strtoupper($r['attendance_method'] ?? 'QR');
                if (!isset($grouped[$m])) $grouped[$m] = 0;
                $grouped[$m]++;
            }
            $totalM = array_sum($grouped);
            foreach ($grouped as $method => $cnt) {
                $pct = $totalM > 0 ? round(($cnt / $totalM) * 100, 1) : 0;
                $reportData[] = [
                    'method'     => $method,
                    'count'      => $cnt,
                    'percentage' => $pct
                ];
            }
        } elseif ($type === 'period') {
            // Period-wise attendance summary (Session by session)
            if (!empty($studentQ)) {
                // If student filter is active, list student period records
                foreach ($allRecords as $r) {
                    $st = strtolower($r['marked_status']);
                    $pres = ($st === 'present') ? 1 : 0;
                    $late = ($st === 'late') ? 1 : 0;
                    $exc  = ($st === 'excused') ? 1 : 0;
                    $abs  = ($st === 'absent') ? 1 : 0;
                    $calc = self::calculateAttendanceStats($pres, $late, $abs, $exc, 1);
                    $r['stats'] = $calc;
                    $r['attendance_percentage'] = $calc['percentage'];
                    $r['formula_display'] = $calc['formula_display'];
                    $totalPresentOverall += $pres;
                    $totalLateOverall    += $late;
                    $totalAbsentOverall  += $abs;
                    $totalExcusedOverall += $exc;
                    $totalEligibleOverall += 1;
                    $reportData[] = $r;
                }
            } else {
                $grouped = [];
                foreach ($allRecords as $r) {
                    $sessId = $r['session_id'];
                    if (!isset($grouped[$sessId])) {
                        $grouped[$sessId] = [
                            'session_id'       => $r['session_id'],
                            'session_code'     => $r['session_code'],
                            'session_date'     => $r['session_date'],
                            'period_number'    => $r['period_number'] ?? 1,
                            'start_time'       => $r['start_time'],
                            'end_time'         => $r['end_time'],
                            'class_name'       => $r['class_name'],
                            'section_name'     => $r['section_name'],
                            'subject_name'     => $r['subject_name'],
                            'subject_code'     => $r['subject_code'],
                            'faculty_name'     => $r['faculty_name'],
                            'eligible_periods' => 0,
                            'present_count'    => 0,
                            'absent_count'     => 0,
                            'late_count'       => 0,
                            'excused_count'    => 0
                        ];
                    }
                    $grouped[$sessId]['eligible_periods']++;
                    $st = strtolower($r['marked_status']);
                    if ($st === 'present') $grouped[$sessId]['present_count']++;
                    elseif ($st === 'late') $grouped[$sessId]['late_count']++;
                    elseif ($st === 'excused') $grouped[$sessId]['excused_count']++;
                    else $grouped[$sessId]['absent_count']++;
                }

                foreach ($grouped as $row) {
                    $calc = self::calculateAttendanceStats($row['present_count'], $row['late_count'], $row['absent_count'], $row['excused_count'], $row['eligible_periods']);
                    $row['stats'] = $calc;
                    $row['attendance_percentage'] = $calc['percentage'];
                    $row['formula_display'] = $calc['formula_display'];
                    $totalPresentOverall += $row['present_count'];
                    $totalLateOverall    += $row['late_count'];
                    $totalAbsentOverall  += $row['absent_count'];
                    $totalExcusedOverall += $row['excused_count'];
                    $totalEligibleOverall += $row['eligible_periods'];
                    $reportData[] = $row;
                }
            }
        } else {
            // Default period records
            $reportData = $allRecords;
        }

        $overallCalc = self::calculateAttendanceStats($totalPresentOverall, $totalLateOverall, $totalAbsentOverall, $totalExcusedOverall, $totalEligibleOverall);

        return [
            'report_type'      => $type,
            'filters'          => $filters,
            'generated_at'     => date('Y-m-d H:i:s'),
            'total_rows'       => count($reportData),
            'summary'          => [
                'total_eligible' => $totalEligibleOverall,
                'total_present'  => $totalPresentOverall,
                'total_absent'   => $totalAbsentOverall,
                'total_late'     => $totalLateOverall,
                'total_excused'  => $totalExcusedOverall,
                'overall_percentage' => $overallCalc['percentage'],
                'formula_display'    => $overallCalc['formula_display']
            ],
            'data'             => $reportData
        ];
    }

    /**
     * Export attendance reports to CSV with metadata and totals
     */
    public static function exportAttendanceCSV(array $filters, string $userRole = 'Admin', ?int $facultyId = null): void {
        $result = self::getAttendanceReports($filters, $userRole, $facultyId);
        $type = $result['report_type'];
        $data = $result['data'];
        $summary = $result['summary'];

        $filename = "edusync_{$type}_attendance_" . date('Ymd_His') . ".csv";

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Microsoft Excel
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

        // Header Metadata
        fputcsv($out, ['EduSync Institutional Attendance Report']);
        fputcsv($out, ['Report Type', strtoupper($type)]);
        fputcsv($out, ['Generated On', date('d-M-Y h:i:s A')]);
        fputcsv($out, ['Date Range', ($filters['start_date'] ?? 'All') . ' to ' . ($filters['end_date'] ?? 'All')]);
        fputcsv($out, ['Formula Policy', 'Counted Attended (Present + Late) / Eligible Recorded (excluding excused) * 100']);
        fputcsv($out, []); // blank line

        if ($type === 'student') {
            fputcsv($out, ['Reg No', 'Student Name', 'Class & Section', 'Subject', 'Eligible Periods', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['register_number'],
                    $r['student_name'],
                    $r['class_name'] . ' - ' . $r['section_name'],
                    $r['subject_name'] . ' (' . $r['subject_code'] . ')',
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', '', '', '', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'class') {
            fputcsv($out, ['Class Name', 'Class Code', 'Subject', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['class_name'],
                    $r['class_code'],
                    $r['subject_name'] . ' (' . $r['subject_code'] . ')',
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', '', '', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'section') {
            fputcsv($out, ['Class & Section', 'Subject', 'Assigned Faculty', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['class_name'] . ' (' . $r['section_name'] . ')',
                    $r['subject_name'] . ' (' . $r['subject_code'] . ')',
                    $r['faculty_name'],
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', '', '', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'subject') {
            fputcsv($out, ['Subject Name', 'Subject Code', 'Department', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['subject_name'],
                    $r['subject_code'],
                    $r['department_name'],
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', '', '', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'faculty') {
            fputcsv($out, ['Faculty Name', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['faculty_name'],
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'daily' || $type === 'weekly' || $type === 'monthly') {
            fputcsv($out, ['Period Label', 'Key', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['period_label'],
                    $r['date_key'],
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', '', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'period') {
            fputcsv($out, ['Session Code', 'Date', 'Period', 'Class & Section', 'Subject', 'Assigned Faculty', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['session_code'],
                    $r['session_date'],
                    'Period ' . ($r['period_number'] ?? 1),
                    $r['class_name'] . ' (' . $r['section_name'] . ')',
                    $r['subject_name'] . ' (' . $r['subject_code'] . ')',
                    $r['faculty_name'],
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display']
                ]);
            }
            fputcsv($out, ['TOTALS', '', '', '', '', '', $summary['total_eligible'], $summary['total_present'], $summary['total_late'], $summary['total_excused'], $summary['total_absent'], $summary['overall_percentage'] . '%', $summary['formula_display']]);
        } elseif ($type === 'not_taken') {
            fputcsv($out, ['Session Code', 'Date', 'Period', 'Class & Section', 'Subject', 'Assigned Faculty', 'Classroom', 'Status']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['session_code'],
                    $r['session_date'],
                    'Period ' . $r['period_number'],
                    $r['class_name'] . ' (' . $r['section_name'] . ')',
                    $r['subject_name'],
                    $r['faculty_name'],
                    $r['classroom_name'],
                    'Attendance Not Taken'
                ]);
            }
        } elseif ($type === 'shortage') {
            fputcsv($out, ['Reg No', 'Student Name', 'Class & Section', 'Department', 'Total Eligible', 'Present', 'Late', 'Excused', 'Absent', 'Attendance %', 'Formula Ratio', 'Flag']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['register_number'],
                    $r['student_name'],
                    $r['class_name'] . ' (' . $r['section_name'] . ')',
                    $r['department_name'],
                    $r['eligible_periods'],
                    $r['present_count'],
                    $r['late_count'],
                    $r['excused_count'],
                    $r['absent_count'],
                    $r['attendance_percentage'] . '%',
                    $r['formula_display'],
                    'Shortage (< 75%)'
                ]);
            }
        } elseif ($type === 'method') {
            fputcsv($out, ['Check-in Method', 'Total Count', 'Method Share %']);
            foreach ($data as $r) {
                fputcsv($out, [
                    $r['method'],
                    $r['count'],
                    $r['percentage'] . '%'
                ]);
            }
        } else {
            // General export
            if (!empty($data)) {
                $cols = array_keys($data[0]);
                fputcsv($out, $cols);
                foreach ($data as $r) {
                    $rowVals = [];
                    foreach ($cols as $c) {
                        $val = $r[$c];
                        $rowVals[] = is_array($val) ? json_encode($val) : $val;
                    }
                    fputcsv($out, $rowVals);
                }
            }
        }

        fclose($out);
        exit;
    }

    /**
     * Compute actual MySQL database telemetry for Attendance Dashboard
     */
    public static function getDashboardStats(?int $facultyId = null): array {
        $db = getDBConnection();
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');
        $dayName = date('l');

        // Ensure today's sessions exist
        self::ensureDailySessions($today);

        // 1. Total scheduled periods today
        $pSql = "SELECT COUNT(*) FROM timetables WHERE day_of_week = ? AND is_published = 1 AND status != 'cancelled'";
        $pParams = [$dayName];
        if ($facultyId > 0) {
            $pSql .= " AND faculty_id = ?";
            $pParams[] = $facultyId;
        }
        $pStmt = $db->prepare($pSql);
        $pStmt->execute($pParams);
        $scheduledToday = (int)$pStmt->fetchColumn();

        // 2. Attendance sessions completed today
        $cSql = "SELECT COUNT(*) FROM attendance_sessions WHERE session_date = ? AND status IN ('closed', 'completed')";
        $cParams = [$today];
        if ($facultyId > 0) {
            $cSql .= " AND faculty_id = ?";
            $cParams[] = $facultyId;
        }
        $cStmt = $db->prepare($cSql);
        $cStmt->execute($cParams);
        $completedToday = (int)$cStmt->fetchColumn();

        // 3. Attendance sessions not taken
        $ntSql = "SELECT COUNT(*) FROM attendance_sessions WHERE session_date = ? AND status = 'scheduled' AND end_time < ?";
        $ntParams = [$today, $nowTime];
        if ($facultyId > 0) {
            $ntSql .= " AND faculty_id = ?";
            $ntParams[] = $facultyId;
        }
        $ntStmt = $db->prepare($ntSql);
        $ntStmt->execute($ntParams);
        $notTakenToday = (int)$ntStmt->fetchColumn();

        // 4. Students present today
        $prSql = "SELECT COUNT(DISTINCT a.student_id) FROM attendance a 
                  JOIN attendance_sessions s ON a.session_id = s.id 
                  WHERE s.session_date = ? AND (a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late'))";
        $prParams = [$today];
        if ($facultyId > 0) {
            $prSql .= " AND s.faculty_id = ?";
            $prParams[] = $facultyId;
        }
        $prStmt = $db->prepare($prSql);
        $prStmt->execute($prParams);
        $studentsPresentToday = (int)$prStmt->fetchColumn();

        // 5. Students absent today
        $abSql = "SELECT COUNT(DISTINCT a.student_id) FROM attendance a 
                  JOIN attendance_sessions s ON a.session_id = s.id 
                  WHERE s.session_date = ? AND (a.attendance_status = 'Absent' OR a.status = 'Absent')";
        $abParams = [$today];
        if ($facultyId > 0) {
            $abSql .= " AND s.faculty_id = ?";
            $abParams[] = $facultyId;
        }
        $abStmt = $db->prepare($abSql);
        $abStmt->execute($abParams);
        $studentsAbsentToday = (int)$abStmt->fetchColumn();

        // 6. Overall attendance percentage
        $totSql = "SELECT 
            COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) as attended,
            COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late', 'Absent') OR a.status IN ('Present', 'Late', 'Absent') THEN 1 END) as recorded
            FROM attendance a
            JOIN attendance_sessions s ON a.session_id = s.id
            WHERE 1=1";
        $totParams = [];
        if ($facultyId > 0) {
            $totSql .= " AND s.faculty_id = ?";
            $totParams[] = $facultyId;
        }
        $totStmt = $db->prepare($totSql);
        $totStmt->execute($totParams);
        $tot = $totStmt->fetch();
        $overallPct = $tot['recorded'] > 0 ? round(($tot['attended'] / $tot['recorded']) * 100, 1) : 100.0;

        // 7. Students below 75% threshold
        $stSql = "SELECT s.id,
            COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) as attended,
            COUNT(a.id) as recorded
            FROM students s
            LEFT JOIN attendance a ON s.id = a.student_id
            WHERE s.status = 'active'
            GROUP BY s.id";
        $stRows = $db->query($stSql)->fetchAll();
        $belowThresholdCount = 0;
        foreach ($stRows as $st) {
            $pct = $st['recorded'] > 0 ? round(($st['attended'] / $st['recorded']) * 100, 1) : 100.0;
            if ($pct < 75.0) $belowThresholdCount++;
        }

        // 8. Daily attendance trends (last 7 recorded days)
        $trendSql = "SELECT s.session_date, 
                            DATE_FORMAT(s.session_date, '%b %d') as date_label,
                            COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) as present_count,
                            COUNT(CASE WHEN a.attendance_status = 'Absent' OR a.status = 'Absent' THEN 1 END) as absent_count
                     FROM attendance_sessions s
                     LEFT JOIN attendance a ON s.id = a.session_id
                     WHERE s.session_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
                     GROUP BY s.session_date
                     ORDER BY s.session_date ASC";
        $dailyTrends = $db->query($trendSql)->fetchAll();

        // 9. Subject-wise attendance comparison
        $subSql = "SELECT sub.subject_code, sub.subject_name,
                          COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) as attended,
                          COUNT(a.id) as total,
                          ROUND(COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) / GREATEST(COUNT(a.id), 1) * 100, 1) as percentage
                   FROM subjects sub
                   LEFT JOIN attendance_sessions s ON sub.id = s.subject_id
                   LEFT JOIN attendance a ON s.id = a.session_id
                   WHERE sub.status = 'active'
                   GROUP BY sub.id
                   ORDER BY sub.subject_name ASC";
        $subjectComparison = $db->query($subSql)->fetchAll();

        // 10. Class-wise attendance percentages
        $clsSql = "SELECT cls.code as class_code, cls.name as class_name,
                          ROUND(COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) / GREATEST(COUNT(a.id), 1) * 100, 1) as percentage
                   FROM classes cls
                   LEFT JOIN timetables t ON cls.id = t.class_id
                   LEFT JOIN attendance_sessions s ON t.id = s.timetable_id
                   LEFT JOIN attendance a ON s.id = a.session_id
                   GROUP BY cls.id";
        $classPercentages = $db->query($clsSql)->fetchAll();

        // 11. Monthly attendance trends (past 6 months)
        $monthSql = "SELECT DATE_FORMAT(s.session_date, '%Y-%m') as month_key,
                            DATE_FORMAT(s.session_date, '%b %Y') as month_label,
                            ROUND(COUNT(CASE WHEN a.attendance_status IN ('Present', 'Late') OR a.status IN ('Present', 'Late') THEN 1 END) / GREATEST(COUNT(a.id), 1) * 100, 1) as percentage
                     FROM attendance_sessions s
                     JOIN attendance a ON s.id = a.session_id
                     WHERE s.session_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                     GROUP BY month_key
                     ORDER BY month_key ASC";
        $monthlyTrends = $db->query($monthSql)->fetchAll();

        return [
            'total_scheduled_today'      => $scheduledToday,
            'attendance_completed_today' => $completedToday,
            'attendance_not_taken_today' => $notTakenToday,
            'students_present_today'     => $studentsPresentToday,
            'students_absent_today'      => $studentsAbsentToday,
            'overall_attendance_pct'     => $overallPct,
            'students_below_threshold'   => $belowThresholdCount,
            'daily_trends'               => $dailyTrends,
            'subject_comparison'         => $subjectComparison,
            'class_percentages'          => $classPercentages,
            'monthly_trends'             => $monthlyTrends
        ];
    }

    /**
     * Get detailed attendance history for student
     */
    public static function getStudentHistory(
        int $studentId,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $subjectId = null
    ): array {
        $db = getDBConnection();
        $studStmt = $db->prepare("SELECT s.*, sec.name as section_name FROM students s JOIN sections sec ON s.section_id = sec.id WHERE s.id = ?");
        $studStmt->execute([$studentId]);
        $student = $studStmt->fetch();
        if (!$student) {
            throw new Exception("Student not found.");
        }

        $sql = "SELECT a.*,
                       sess.session_code, sess.session_date,
                       t.period_number,
                       sub.subject_name, sub.subject_code,
                       fac.name as faculty_name,
                       COALESCE(c.classroom_name, c.room_number) as classroom_name,
                       c.room_number,
                       COALESCE(a.attendance_status, a.status, 'Present') as status_label,
                       DATE_FORMAT(a.marked_at, '%h:%i %p') as time_formatted
                FROM attendance a
                JOIN attendance_sessions sess ON a.session_id = sess.id
                JOIN subjects sub ON sess.subject_id = sub.id
                JOIN faculty fac ON sess.faculty_id = fac.id
                JOIN classrooms c ON sess.classroom_id = c.id
                LEFT JOIN timetables t ON sess.timetable_id = t.id
                WHERE a.student_id = ?";

        $params = [$studentId];

        if (!empty($startDate)) {
            $sql .= " AND sess.session_date >= ?";
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $sql .= " AND sess.session_date <= ?";
            $params[] = $endDate;
        }
        if ($subjectId !== null && $subjectId > 0) {
            $sql .= " AND sess.subject_id = ?";
            $params[] = $subjectId;
        }

        $sql .= " ORDER BY sess.session_date DESC, a.marked_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll();

        $presentCount = 0;
        $lateCount    = 0;
        $excusedCount = 0;
        $absentCount  = 0;

        foreach ($records as $r) {
            $st = strtolower($r['status_label']);
            if ($st === 'present') $presentCount++;
            elseif ($st === 'late') $lateCount++;
            elseif ($st === 'excused') $excusedCount++;
            else $absentCount++;
        }

        $stats = self::calculateAttendanceStats($presentCount, $lateCount, $absentCount, $excusedCount, count($records));

        return [
            'student'           => [
                'id'              => (int)$student['id'],
                'name'            => $student['name'],
                'register_number' => $student['register_number'],
                'section_name'    => $student['section_name']
            ],
            'records'           => $records,
            'stats'             => $stats
        ];
    }
}
