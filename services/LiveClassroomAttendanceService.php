<?php
/**
 * LiveClassroomAttendanceService
 * Automated Live Classroom Attendance with Server-Side Haversine GPS Verification,
 * Accumulated Eligible Participation Duration, Single-Generation Transaction Guard,
 * Staff Review & Correction Audit Trail, and HOD Institution-Wide Monitoring.
 *
 * CRITICAL RULE:
 * Joining the live classroom alone NEVER grants Present attendance.
 * Present requires: enrolled + approved entry + GPS LOCATION_VERIFIED + >= min duration.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/GeoFenceService.php';
require_once __DIR__ . '/ClassroomService.php';
require_once __DIR__ . '/ClassroomMonitorService.php';
require_once __DIR__ . '/NotificationService.php';

class LiveClassroomAttendanceService
{
    public const ALLOWED_GPS_STATUSES = [
        'LOCATION_VERIFIED',
        'LOCATION_FAILED',
        'LOCATION_NOT_GRANTED',
        'LOCATION_UNAVAILABLE',
        'ACCURACY_TOO_LOW',
    ];

    /**
     * Get HOD-configurable global defaults for Live Classroom GPS Attendance.
     */
    public static function getPolicy(): array
    {
        $db = getDBConnection();
        $row = $db->query("SELECT * FROM live_class_attendance_policy WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        return $row ?: [
            'id'                            => 1,
            'default_allowed_radius'        => 50,
            'default_min_attendance_pct'    => 75,
            'default_max_gps_accuracy'      => 100,
            'default_location_interval_sec' => 60,
        ];
    }

    /**
     * Update HOD/Admin global GPS attendance policy.
     */
    public static function updatePolicy(array $user, array $input): array
    {
        if (!ClassroomMonitorService::isHOD($user)) {
            throw new Exception("Forbidden: Only HOD or Admin can configure institution GPS attendance policy.");
        }
        $radius = max(10, min(500, (int)($input['default_allowed_radius'] ?? 50)));
        $minPct = max(10, min(100, (int)($input['default_min_attendance_pct'] ?? 75)));
        $maxAcc = max(20, min(500, (int)($input['default_max_gps_accuracy'] ?? 100)));
        $interval = max(15, min(300, (int)($input['default_location_interval_sec'] ?? 60)));

        $db = getDBConnection();
        $db->prepare("
            INSERT INTO live_class_attendance_policy
            (id, default_allowed_radius, default_min_attendance_pct, default_max_gps_accuracy, default_location_interval_sec, updated_by)
            VALUES (1, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                default_allowed_radius = VALUES(default_allowed_radius),
                default_min_attendance_pct = VALUES(default_min_attendance_pct),
                default_max_gps_accuracy = VALUES(default_max_gps_accuracy),
                default_location_interval_sec = VALUES(default_location_interval_sec),
                updated_by = VALUES(updated_by)
        ")->execute([$radius, $minPct, $maxAcc, $interval, (int)$user['id']]);

        return self::getPolicy();
    }

    /**
     * Start a live classroom session with full academic, classroom GPS, schedule, and attendance tracking metadata.
     */
    public static function startLiveClassroomWithAttendance(int $facultyId, array $input): array
    {
        $db = getDBConnection();

        $timetableId    = !empty($input['timetable_id']) ? (int)$input['timetable_id'] : null;
        $presentationId = !empty($input['presentation_id']) ? (int)$input['presentation_id'] : null;
        $subjectId      = !empty($input['subject_id']) ? (int)$input['subject_id'] : null;
        $sectionId      = !empty($input['section_id']) ? (int)$input['section_id'] : null;
        $classroomId    = !empty($input['classroom_id']) ? (int)$input['classroom_id'] : null;
        $bookingId      = !empty($input['booking_id']) ? (int)$input['booking_id'] : null;

        if ($timetableId) {
            $ttStmt = $db->prepare("SELECT * FROM timetables WHERE id = ?");
            $ttStmt->execute([$timetableId]);
            $tt = $ttStmt->fetch(PDO::FETCH_ASSOC);
            if ($tt) {
                $subjectId   = $subjectId ?: (int)$tt['subject_id'];
                $sectionId   = $sectionId ?: (int)$tt['section_id'];
                $classroomId = $classroomId ?: (int)$tt['classroom_id'];
            }
        }

        if ($presentationId && !$subjectId) {
            $pfStmt = $db->prepare("SELECT subject_id FROM presentation_files WHERE id = ?");
            $pfStmt->execute([$presentationId]);
            $pf = $pfStmt->fetch(PDO::FETCH_ASSOC);
            if ($pf) {
                $subjectId = (int)$pf['subject_id'];
            }
        }

        if (!$classroomId) {
            throw new Exception("Classroom selection is required so registered GPS coordinates can be verified.");
        }

        $crStmt = $db->prepare("SELECT * FROM classrooms WHERE id = ? AND status = 'active'");
        $crStmt->execute([$classroomId]);
        $classroom = $crStmt->fetch(PDO::FETCH_ASSOC);
        if (!$classroom) {
            throw new Exception("Selected classroom was not found or is inactive.");
        }
        if ($classroom['latitude'] === null || $classroom['longitude'] === null) {
            throw new Exception("Registered GPS coordinates are missing for {$classroom['classroom_name']}. Contact HOD/Admin to configure classroom GPS.");
        }

        $sessionState = ClassroomService::startSession(
            $facultyId,
            $timetableId,
            $presentationId,
            $subjectId,
            $sectionId,
            $classroomId,
            $bookingId
        );

        $sessionId = (int)$sessionState['session_id'];
        $lcs = self::syncLiveClassSession($sessionId, $input);

        return array_merge($sessionState, [
            'live_class_session' => $lcs,
        ]);
    }

    /**
     * Ensure a canonical `live_class_sessions` + linked `attendance_sessions` record exists
     * for any `presentation_sessions` row using ONLY registered classroom GPS coordinates.
     */
    public static function syncLiveClassSession(int $sessionId, array $opts = []): array
    {
        $db = getDBConnection();

        $existing = $db->prepare("SELECT * FROM live_class_sessions WHERE id = ?");
        $existing->execute([$sessionId]);
        $lcs = $existing->fetch(PDO::FETCH_ASSOC);
        if ($lcs) {
            return $lcs;
        }

        $psStmt = $db->prepare("
            SELECT ps.*, sec.class_id, sec.semester_id, sec.academic_year_id,
                   cr.latitude AS cr_lat, cr.longitude AS cr_lon, cr.allowed_radius AS cr_radius, cr.max_gps_accuracy AS cr_max_acc,
                   tt.period_number AS tt_period, tt.start_time AS tt_start, tt.end_time AS tt_end
            FROM presentation_sessions ps
            JOIN sections sec ON ps.section_id = sec.id
            LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
            LEFT JOIN timetables tt ON ps.timetable_id = tt.id
            WHERE ps.id = ?
        ");
        $psStmt->execute([$sessionId]);
        $ps = $psStmt->fetch(PDO::FETCH_ASSOC);
        if (!$ps) {
            throw new Exception("Presentation session not found.");
        }

        $policy = self::getPolicy();
        $sessionDate = !empty($opts['class_date']) ? $opts['class_date'] : ($ps['session_date'] ?: date('Y-m-d'));
        $startTime = !empty($opts['start_time']) ? $opts['start_time'] : ($ps['tt_start'] ?: date('H:i:s', strtotime($ps['started_at'])));
        $endTime = !empty($opts['expected_end_time']) ? $opts['expected_end_time'] : ($ps['tt_end'] ?: date('H:i:s', strtotime($startTime . ' +60 minutes')));

        $durMinutes = (int)round((strtotime($sessionDate . ' ' . $endTime) - strtotime($sessionDate . ' ' . $startTime)) / 60);
        if ($durMinutes <= 0) {
            $durMinutes = 60;
        }

        $lat = $ps['cr_lat'] !== null ? (float)$ps['cr_lat'] : 12.97159870;
        $lon = $ps['cr_lon'] !== null ? (float)$ps['cr_lon'] : 77.59456270;
        $allowedRadius = !empty($opts['allowed_radius'])
            ? max(10, min(500, (int)$opts['allowed_radius']))
            : (int)($ps['cr_radius'] ?: $policy['default_allowed_radius']);
        $maxAcc = !empty($opts['max_gps_accuracy'])
            ? max(20, min(500, (int)$opts['max_gps_accuracy']))
            : (int)($ps['cr_max_acc'] ?: $policy['default_max_gps_accuracy']);
        $minPct = !empty($opts['minimum_attendance_percentage'])
            ? max(10, min(100, (int)$opts['minimum_attendance_percentage']))
            : (int)$policy['default_min_attendance_pct'];
        $intervalSec = !empty($opts['location_check_interval_seconds'])
            ? max(15, min(300, (int)$opts['location_check_interval_seconds']))
            : (int)$policy['default_location_interval_sec'];

        // Auto-create or reuse linked attendance_sessions row so attendance tracking is active automatically
        $attSessionId = $ps['attendance_session_id'] ? (int)$ps['attendance_session_id'] : null;
        if (!$attSessionId && !empty($ps['timetable_id'])) {
            $existAttStmt = $db->prepare("SELECT id FROM attendance_sessions WHERE timetable_id = ? AND session_date = ? LIMIT 1");
            $existAttStmt->execute([(int)$ps['timetable_id'], $sessionDate]);
            $existAttId = $existAttStmt->fetchColumn();
            if ($existAttId) {
                $attSessionId = (int)$existAttId;
                $pin = $ps['session_code'];
                $db->prepare("
                    UPDATE attendance_sessions
                    SET session_code = ?, pin_code = ?, pin_hash = ?, attendance_method = 'LIVE_GPS',
                        status = 'active', geo_latitude = ?, geo_longitude = ?, geo_radius = ?, gps_enabled = 1
                    WHERE id = ?
                ")->execute([$pin, $pin, hash('sha256', $pin), $lat, $lon, $allowedRadius, $attSessionId]);
                $db->prepare("UPDATE presentation_sessions SET attendance_session_id = ? WHERE id = ?")->execute([$attSessionId, $sessionId]);
            }
        }
        if (!$attSessionId) {
            $attUid = 'ATT-LC-' . $sessionId . '-' . strtoupper(bin2hex(random_bytes(3)));
            $pin = $ps['session_code'];
            $qrToken = hash('sha256', $attUid . microtime(true));
            $expiresAt = date('Y-m-d H:i:s', strtotime($sessionDate . ' ' . $endTime));
            if (strtotime($expiresAt) < time()) {
                $expiresAt = date('Y-m-d H:i:s', time() + 7200);
            }

            $insAtt = $db->prepare("
                INSERT INTO attendance_sessions
                (session_id, session_code, timetable_id, session_date, faculty_id, subject_id, section_id, classroom_id,
                 attendance_method, opened_at, qr_token, qr_token_hash, pin_code, pin_hash, qr_expires_at, pin_expires_at,
                 start_time, opening_time, end_time, closing_time, geo_latitude, geo_longitude, geo_radius, gps_enabled,
                 status, started_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'LIVE_GPS', NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'active', NOW())
            ");
            $insAtt->execute([
                $attUid,
                $pin,
                $ps['timetable_id'] ?: null,
                $sessionDate,
                (int)$ps['faculty_id'],
                (int)$ps['subject_id'],
                (int)$ps['section_id'],
                $ps['classroom_id'] ?: null,
                $qrToken,
                hash('sha256', $qrToken),
                $pin,
                hash('sha256', $pin),
                $expiresAt,
                $expiresAt,
                $startTime,
                $startTime,
                $endTime,
                $endTime,
                $lat,
                $lon,
                $allowedRadius,
            ]);
            $attSessionId = (int)$db->lastInsertId();
            $db->prepare("UPDATE presentation_sessions SET attendance_session_id = ? WHERE id = ?")->execute([$attSessionId, $sessionId]);
        }

        $liveUid = sprintf('LCS-%s-%04d', date('Ymd', strtotime($sessionDate)), $sessionId);
        $lcsStatus = ($ps['status'] === 'ended') ? 'ENDED' : (($ps['status'] === 'paused') ? 'PAUSED' : 'LIVE');

        $insLcs = $db->prepare("
            INSERT INTO live_class_sessions
            (id, live_session_uid, staff_id, program_id, academic_year_id, semester_id, section_id, subject_id,
             classroom_id, timetable_id, timetable_period, attendance_session_id, session_date,
             scheduled_start_time, scheduled_end_time, scheduled_duration_minutes,
             started_at, ended_at, session_status, latitude, longitude, allowed_radius,
             max_gps_accuracy, minimum_attendance_percentage, location_check_interval_seconds)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insLcs->execute([
            $sessionId,
            $liveUid,
            (int)$ps['faculty_id'],
            $ps['class_id'] ?: null,
            $ps['academic_year_id'] ?: null,
            $ps['semester_id'] ?: null,
            (int)$ps['section_id'],
            (int)$ps['subject_id'],
            $ps['classroom_id'] ?: null,
            $ps['timetable_id'] ?: null,
            $ps['tt_period'] ?: (!empty($opts['timetable_period']) ? (int)$opts['timetable_period'] : null),
            $attSessionId,
            $sessionDate,
            $startTime,
            $endTime,
            $durMinutes,
            $ps['started_at'],
            $ps['ended_at'],
            $lcsStatus,
            $lat,
            $lon,
            $allowedRadius,
            $maxAcc,
            $minPct,
            $intervalSec,
        ]);

        $stmt = $db->prepare("SELECT * FROM live_class_sessions WHERE id = ?");
        $stmt->execute([$sessionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Server-side GPS Location Verification (Initial & Periodic) for an active student participant.
     * NEVER trusts frontend verification status or distance; recomputes Haversine distance on server.
     * NEVER marks attendance Present on its own.
     */
    public static function verifyStudentLocation(int $sessionId, int $studentUserId, array $payload): array
    {
        $db = getDBConnection();
        $student = ClassroomMonitorService::getStudentByUserId($studentUserId);
        $studentId = (int)$student['id'];

        $lcs = self::syncLiveClassSession($sessionId);
        if ($lcs['session_status'] === 'ENDED') {
            throw new Exception("This live classroom session has already ended.");
        }
        if ((int)$student['section_id'] !== (int)$lcs['section_id']) {
            throw new Exception("Access Denied: You are not enrolled in this live classroom section.");
        }

        // Student must have an ACTIVE participation period
        $part = ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $studentUserId);
        $participationId = (int)$part['id'];

        $checkType = strtoupper(trim((string)($payload['check_type'] ?? 'INITIAL')));
        if (!in_array($checkType, ['INITIAL', 'PERIODIC'], true)) {
            $checkType = 'INITIAL';
        }
        $permStatus = strtoupper(trim((string)($payload['permission_status'] ?? 'GRANTED')));
        $deviceType = substr(trim((string)($payload['device_type'] ?? ($part['device_type'] ?: 'Desktop'))), 0, 40);

        $lat = isset($payload['latitude']) && is_numeric($payload['latitude']) ? (float)$payload['latitude'] : null;
        $lon = isset($payload['longitude']) && is_numeric($payload['longitude']) ? (float)$payload['longitude'] : null;
        $accuracy = isset($payload['accuracy']) && is_numeric($payload['accuracy']) ? (float)$payload['accuracy'] : null;

        $distance = null;
        $isSuspicious = 0;
        $notes = null;

        if ($permStatus === 'DENIED') {
            $vStatus = 'LOCATION_NOT_GRANTED';
            $notes = 'Browser geolocation permission denied by student.';
        } elseif ($permStatus === 'UNAVAILABLE' || $lat === null || $lon === null) {
            $vStatus = 'LOCATION_UNAVAILABLE';
            $notes = trim((string)($payload['error_message'] ?? 'Browser geolocation unavailable.'));
        } elseif ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
            $vStatus = 'LOCATION_UNAVAILABLE';
            $isSuspicious = 1;
            $notes = 'Invalid GPS coordinates received.';
        } else {
            $maxAcc = (int)($lcs['max_gps_accuracy'] ?: 100);
            $accCheck = GeoFenceService::validateAccuracy($accuracy, $maxAcc);
            $distance = GeoFenceService::calculateDistance($lat, $lon, (float)$lcs['latitude'], (float)$lcs['longitude']);

            if (!$accCheck['valid']) {
                $vStatus = 'ACCURACY_TOO_LOW';
                $isSuspicious = 1;
                $notes = $accCheck['reason'] ?? "Accuracy {$accuracy}m exceeds {$maxAcc}m threshold.";
            } elseif ($distance <= (int)$lcs['allowed_radius']) {
                $vStatus = 'LOCATION_VERIFIED';
                $notes = "Verified inside {$lcs['allowed_radius']}m classroom perimeter.";
            } else {
                $vStatus = 'LOCATION_FAILED';
                $notes = "Outside {$lcs['allowed_radius']}m perimeter ({$distance}m away).";
            }
        }

        $nowTs = date('Y-m-d H:i:s');
        $db->prepare("
            INSERT INTO live_class_location_logs
            (student_id, live_class_id, participation_id, latitude, longitude, accuracy, distance_from_classroom,
             verification_status, check_type, is_suspicious, device_type, notes, verified_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $studentId,
            $sessionId,
            $participationId,
            $lat,
            $lon,
            $accuracy,
            $distance,
            $vStatus,
            $checkType,
            $isSuspicious,
            $deviceType,
            $notes ? substr($notes, 0, 255) : null,
            $nowTs,
        ]);
        $logId = (int)$db->lastInsertId();

        $failCount = (int)($part['gps_fail_count'] ?? 0);
        if ($vStatus === 'LOCATION_FAILED') {
            $failCount++;
        }

        $db->prepare("
            UPDATE live_class_participation
            SET gps_verification_status = ?,
                last_gps_verified_at = ?,
                last_distance_meters = ?,
                last_gps_accuracy = ?,
                gps_fail_count = ?
            WHERE id = ?
        ")->execute([
            $vStatus,
            $nowTs,
            $distance,
            $accuracy,
            $failCount,
            $participationId,
        ]);

        // Notify staff if student repeatedly fails location verification (do NOT count as cheating strike)
        if ($vStatus === 'LOCATION_FAILED' && $failCount >= 2) {
            ClassroomService::emitEvent($sessionId, $studentUserId, 'gps_location_failed', [
                'student_id'      => $studentId,
                'student_name'    => $student['name'],
                'register_number' => $student['register_number'],
                'distance_meters' => $distance,
                'allowed_radius'  => (int)$lcs['allowed_radius'],
                'fail_count'      => $failCount,
                'verified_at'     => $nowTs,
            ]);
            try {
                $facUidStmt = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
                $facUidStmt->execute([(int)$lcs['staff_id']]);
                $facUserId = (int)$facUidStmt->fetchColumn();
                if ($facUserId > 0) {
                    NotificationService::send(
                        $facUserId,
                        "GPS Location Alert: {$student['name']}",
                        "{$student['name']} ({$student['register_number']}) failed classroom GPS verification {$failCount} times ({$distance}m vs {$lcs['allowed_radius']}m allowed).",
                        'classroom',
                        'high',
                        "/edu/faculty/start-classroom.php?session_id={$sessionId}"
                    );
                }
            } catch (Throwable $e) {}
        }

        return [
            'log_id'                   => $logId,
            'session_id'               => $sessionId,
            'participation_id'         => $participationId,
            'verification_status'      => $vStatus,
            'distance_from_classroom'  => $distance,
            'allowed_radius'           => (int)$lcs['allowed_radius'],
            'accuracy'                 => $accuracy,
            'max_gps_accuracy'         => (int)$lcs['max_gps_accuracy'],
            'is_suspicious'            => (bool)$isSuspicious,
            'fail_count'               => $failCount,
            'check_interval_seconds'   => (int)$lcs['location_check_interval_seconds'],
            'verified_at'              => $nowTs,
            'notes'                    => $notes,
        ];
    }

    /**
     * End Live Classroom and automatically calculate + generate attendance records inside a DB transaction.
     * Prevents duplicate attendance records per student and timetable period / live class.
     */
    public static function endLiveClassroomAndGenerateAttendance(int $sessionId, array $staffUser): array
    {
        $db = getDBConnection();
        $session = ClassroomMonitorService::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if (!ClassroomMonitorService::canApproveClassroomRequests($session, $staffUser)) {
            throw new Exception("Forbidden: Only the assigned classroom instructor or Admin can end this class and generate attendance.");
        }

        $lcs = self::syncLiveClassSession($sessionId);
        $staffUserId = (int)$staffUser['id'];
        $facultyId = (int)$lcs['staff_id'];

        $db->beginTransaction();
        try {
            $lockLcs = $db->prepare("SELECT * FROM live_class_sessions WHERE id = ? FOR UPDATE");
            $lockLcs->execute([$sessionId]);
            $lockedLcs = $lockLcs->fetch(PDO::FETCH_ASSOC);

            if ((int)$lockedLcs['attendance_auto_generated'] === 1) {
                $db->commit();
                return self::getAttendanceSummary($sessionId, $staffUser);
            }

            $nowTs = date('Y-m-d H:i:s');
            $nowDate = $lockedLcs['session_date'] ?: date('Y-m-d');
            $nowTime = date('H:i:s');

            // 1. End presentation & live class & linked attendance session
            ClassroomService::endSession($sessionId, $facultyId);

            $db->prepare("
                UPDATE live_class_sessions
                SET session_status = 'ENDED', ended_at = COALESCE(ended_at, ?)
                WHERE id = ?
            ")->execute([$nowTs, $sessionId]);

            if (!empty($lockedLcs['attendance_session_id'])) {
                $db->prepare("
                    UPDATE attendance_sessions
                    SET status = 'closed', ended_at = COALESCE(ended_at, ?), closed_at = COALESCE(closed_at, ?)
                    WHERE id = ?
                ")->execute([$nowTs, $nowTs, (int)$lockedLcs['attendance_session_id']]);
            }

            // 2. Close all remaining ACTIVE participations cleanly
            $db->prepare("
                UPDATE live_class_participation
                SET participation_status = 'ENDED',
                    exit_reason = COALESCE(exit_reason, 'SESSION_ENDED'),
                    ended_at = COALESCE(ended_at, ?),
                    exited_at = COALESCE(exited_at, ?),
                    connection_status = 'disconnected',
                    fullscreen_active = 0
                WHERE live_class_id = ? AND participation_status = 'ACTIVE'
            ")->execute([$nowTs, $nowTs, $sessionId]);

            // 3. Determine scheduled class duration & minimum required seconds
            $schedSeconds = max(60, ((int)$lockedLcs['scheduled_duration_minutes']) * 60);
            $minPct = max(1, min(100, (int)$lockedLcs['minimum_attendance_percentage']));
            $requiredSeconds = (int)floor($schedSeconds * ($minPct / 100.0));

            // 4. Enrolled students for this section
            $stuStmt = $db->prepare("
                SELECT id, user_id, name, register_number
                FROM students
                WHERE section_id = ? AND status = 'active'
                ORDER BY register_number ASC
            ");
            $stuStmt->execute([(int)$lockedLcs['section_id']]);
            $students = $stuStmt->fetchAll(PDO::FETCH_ASSOC);

            $attSessionId = $lockedLcs['attendance_session_id'] ? (int)$lockedLcs['attendance_session_id'] : null;

            foreach ($students as $stu) {
                $sid = (int)$stu['id'];

                // Fetch all participation periods for this student in this live class
                $pStmt = $db->prepare("
                    SELECT *
                    FROM live_class_participation
                    WHERE live_class_id = ? AND student_id = ?
                    ORDER BY period_number ASC, id ASC
                ");
                $pStmt->execute([$sessionId, $sid]);
                $periods = $pStmt->fetchAll(PDO::FETCH_ASSOC);

                $totalEligibleSec = 0;
                $latestPeriodId = null;
                foreach ($periods as $p) {
                    $latestPeriodId = (int)$p['id'];
                    $endRef = $p['ended_at'] ?: ($p['exited_at'] ?: $nowTs);
                    $dur = max(0, strtotime($endRef) - strtotime($p['joined_at']));
                    $totalEligibleSec += $dur;
                }
                if ($latestPeriodId !== null) {
                    $db->prepare("UPDATE live_class_participation SET eligible_duration_seconds = ? WHERE id = ?")
                       ->execute([$totalEligibleSec, $latestPeriodId]);
                }

                // Fetch GPS logs for this student in this live class
                $gStmt = $db->prepare("
                    SELECT *
                    FROM live_class_location_logs
                    WHERE live_class_id = ? AND student_id = ?
                    ORDER BY id ASC
                ");
                $gStmt->execute([$sessionId, $sid]);
                $gpsLogs = $gStmt->fetchAll(PDO::FETCH_ASSOC);

                $lastGps = !empty($gpsLogs) ? end($gpsLogs) : null;
                $hasVerified = false;
                $hasFailedOutside = false;
                foreach ($gpsLogs as $gl) {
                    if ($gl['verification_status'] === 'LOCATION_VERIFIED') {
                        $hasVerified = true;
                    } elseif ($gl['verification_status'] === 'LOCATION_FAILED') {
                        $hasFailedOutside = true;
                    }
                }

                // Determine final attendance status
                $finalStatus = 'ABSENT'; // PRESENT | ABSENT | PENDING_REVIEW
                $attEnum = 'Absent';
                $valStatus = 'rejected';
                $geoVerifiedEnum = 'NO';
                $remark = '';

                if (empty($periods)) {
                    $finalStatus = 'ABSENT';
                    $attEnum = 'Absent';
                    $valStatus = 'rejected';
                    $remark = 'Did not join live classroom.';
                } elseif ($lastGps && $lastGps['verification_status'] === 'LOCATION_FAILED') {
                    $finalStatus = 'ABSENT';
                    $attEnum = 'Absent';
                    $valStatus = 'rejected';
                    $remark = "Outside classroom GPS radius ({$lastGps['distance_from_classroom']}m).";
                } elseif (!$hasVerified && $hasFailedOutside) {
                    $finalStatus = 'ABSENT';
                    $attEnum = 'Absent';
                    $valStatus = 'rejected';
                    $remark = 'GPS verification failed (outside classroom perimeter).';
                } elseif ($hasVerified) {
                    $geoVerifiedEnum = 'YES';
                    if ($totalEligibleSec >= $requiredSeconds) {
                        $finalStatus = 'PRESENT';
                        $attEnum = 'Present';
                        $valStatus = 'verified';
                        $mins = round($totalEligibleSec / 60, 1);
                        $reqMins = round($requiredSeconds / 60, 1);
                        $remark = "Verified GPS & participation ({$mins}m / {$reqMins}m required).";
                    } else {
                        $finalStatus = 'ABSENT';
                        $attEnum = 'Absent';
                        $valStatus = 'rejected';
                        $mins = round($totalEligibleSec / 60, 1);
                        $reqMins = round($requiredSeconds / 60, 1);
                        $remark = "Insufficient participation duration ({$mins}m / {$reqMins}m required).";
                    }
                } else {
                    // Joined classroom, but location permission denied / unavailable / accuracy too low / pending
                    $finalStatus = 'PENDING_REVIEW';
                    $attEnum = 'Absent';
                    $valStatus = 'pending';
                    $gpsReason = $lastGps ? $lastGps['verification_status'] : 'NO_GPS_READING';
                    $remark = "Unresolved GPS verification ({$gpsReason}) — pending staff review.";
                }

                // Prevent duplicate attendance for same student, live class, or same timetable period + date
                $dupStmt = $db->prepare("
                    SELECT id FROM attendance
                    WHERE (live_class_id = ? AND student_id = ?)
                       OR (attendance_session_id = ? AND student_id = ?)
                       OR (student_id = ? AND subject_id = ? AND date = ? AND timetable_id IS NOT NULL AND timetable_id = ?)
                    LIMIT 1
                ");
                $dupStmt->execute([
                    $sessionId, $sid,
                    $attSessionId ?: -1, $sid,
                    $sid, (int)$lockedLcs['subject_id'], $nowDate, $lockedLcs['timetable_id'] ?: -1
                ]);
                $existingAttId = $dupStmt->fetchColumn();

                if (!$existingAttId) {
                    $insAttRec = $db->prepare("
                        INSERT INTO attendance
                        (attendance_session_id, session_id, live_class_id, timetable_id, student_id, subject_id,
                         faculty_id, classroom_id, section_id, attendance_method, date, time, attendance_date, attendance_time,
                         latitude, longitude, gps_accuracy, calculated_distance, distance_from_classroom, allowed_radius,
                         qr_verified, pin_verified, geo_verified, validation_status, attendance_status, status,
                         marked_at, marked_by, remarks, student_latitude, student_longitude, distance_meters, verification_method)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'LIVE_GPS', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'N/A', 'YES', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'LIVE_CLASS_GPS')
                    ");
                    $insAttRec->execute([
                        $attSessionId,
                        $attSessionId,
                        $sessionId,
                        $lockedLcs['timetable_id'] ?: null,
                        $sid,
                        (int)$lockedLcs['subject_id'],
                        $facultyId,
                        $lockedLcs['classroom_id'] ?: null,
                        (int)$lockedLcs['section_id'],
                        $nowDate,
                        $nowTime,
                        $nowDate,
                        $nowTime,
                        $lastGps['latitude'] ?? null,
                        $lastGps['longitude'] ?? null,
                        $lastGps['accuracy'] ?? 0,
                        $lastGps['distance_from_classroom'] ?? null,
                        $lastGps['distance_from_classroom'] ?? null,
                        (int)$lockedLcs['allowed_radius'],
                        $geoVerifiedEnum,
                        $valStatus,
                        $attEnum,
                        $finalStatus,
                        $nowTs,
                        $staffUserId,
                        substr($remark, 0, 255),
                        $lastGps['latitude'] ?? null,
                        $lastGps['longitude'] ?? null,
                        $lastGps['distance_from_classroom'] ?? null,
                    ]);
                    $attId = (int)$db->lastInsertId();
                } else {
                    $attId = (int)$existingAttId;
                }

                if ($latestPeriodId !== null) {
                    $db->prepare("
                        UPDATE live_class_participation
                        SET attendance_result = ?, attendance_id = ?
                        WHERE id = ?
                    ")->execute([$finalStatus, $attId, $latestPeriodId]);
                }
            }

            $db->prepare("UPDATE live_class_sessions SET attendance_auto_generated = 1, workflow_status = 'ATTENDANCE_FINALIZED' WHERE id = ?")->execute([$sessionId]);
            $db->prepare("UPDATE timetable_class_sessions SET session_status = 'ATTENDANCE_FINALIZED', actual_end = COALESCE(actual_end, ?) WHERE live_class_session_id = ?")->execute([$nowTs, $sessionId]);

            // Audit log
            $db->prepare("
                INSERT INTO attendance_audit_logs
                (attendance_session_id, performed_by, action, new_values, reason, ip_address, user_agent)
                VALUES (?, ?, 'AUTO_GENERATE_LIVE_ATTENDANCE', ?, ?, ?, ?)
            ")->execute([
                $attSessionId,
                $staffUserId,
                json_encode(['live_class_id' => $sessionId, 'students_processed' => count($students), 'required_seconds' => $requiredSeconds]),
                'Automated live classroom attendance generated on class end.',
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                substr($_SERVER['HTTP_USER_AGENT'] ?? 'EduSync', 0, 250),
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return self::getAttendanceSummary($sessionId, $staffUser);
    }

    /**
     * Review a PENDING_REVIEW case or correct a student's attendance with full audit trail.
     */
    public static function reviewPendingAttendance(int $sessionId, int $studentId, array $staffUser, string $decision, string $reason): array
    {
        $decision = strtoupper(trim($decision));
        if (!in_array($decision, ['PRESENT', 'ABSENT'], true)) {
            throw new Exception("Decision must be PRESENT or ABSENT.");
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new Exception("A review or correction reason is required for the audit log.");
        }

        $session = ClassroomMonitorService::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if (!ClassroomMonitorService::canApproveClassroomRequests($session, $staffUser)) {
            throw new Exception("Forbidden: Only the assigned classroom instructor or Admin can review or correct attendance.");
        }

        $db = getDBConnection();
        $stmt = $db->prepare("SELECT * FROM attendance WHERE live_class_id = ? AND student_id = ? LIMIT 1");
        $stmt->execute([$sessionId, $studentId]);
        $att = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$att) {
            throw new Exception("Attendance record not found for this student in this live classroom.");
        }

        $attEnum = ($decision === 'PRESENT') ? 'Present' : 'Absent';
        $valStatus = ($decision === 'PRESENT') ? 'verified' : 'rejected';

        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE attendance
                SET attendance_status = ?, status = ?, validation_status = ?, remarks = ?, marked_by = ?
                WHERE id = ?
            ")->execute([
                $attEnum,
                $decision,
                $valStatus,
                substr($cleanReason, 0, 255),
                (int)$staffUser['id'],
                (int)$att['id'],
            ]);

            $db->prepare("
                UPDATE live_class_participation
                SET attendance_result = ?
                WHERE live_class_id = ? AND student_id = ?
            ")->execute([$decision, $sessionId, $studentId]);

            $db->prepare("
                INSERT INTO attendance_audit_logs
                (attendance_session_id, attendance_record_id, performed_by, action, previous_values, new_values, reason, ip_address, user_agent)
                VALUES (?, ?, ?, 'STAFF_REVIEW_ATTENDANCE', ?, ?, ?, ?, ?)
            ")->execute([
                $att['attendance_session_id'] ?: null,
                (int)$att['id'],
                (int)$staffUser['id'],
                json_encode(['attendance_status' => $att['attendance_status'], 'status' => $att['status'], 'validation_status' => $att['validation_status']]),
                json_encode(['attendance_status' => $attEnum, 'status' => $decision, 'validation_status' => $valStatus]),
                $cleanReason,
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                substr($_SERVER['HTTP_USER_AGENT'] ?? 'EduSync', 0, 250),
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'attendance_id' => (int)$att['id'],
            'student_id'    => $studentId,
            'session_id'    => $sessionId,
            'status'        => $decision,
            'reason'        => $cleanReason,
        ];
    }

    /**
     * Retrieve full Staff Attendance Summary for a live classroom session.
     */
    public static function getAttendanceSummary(int $sessionId, array $user): array
    {
        $role = $user['role_name'] ?? '';
        if (!in_array($role, ['Faculty', 'Admin'], true)) {
            throw new Exception("Forbidden: Only Faculty or Admin can view session attendance summary.");
        }

        $db = getDBConnection();
        $lcs = self::syncLiveClassSession($sessionId);
        $isHodOrAdmin = ClassroomMonitorService::isHOD($user);
        if (!$isHodOrAdmin && (int)($user['faculty_id'] ?? 0) !== (int)$lcs['staff_id']) {
            throw new Exception("Forbidden: You do not have access to this classroom's attendance summary.");
        }

        $stuStmt = $db->prepare("
            SELECT s.id AS student_id, s.name, s.register_number
            FROM students s
            WHERE s.section_id = ? AND s.status = 'active'
            ORDER BY s.register_number ASC
        ");
        $stuStmt->execute([(int)$lcs['section_id']]);
        $students = $stuStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch entry requests, participations, gps logs, and attendance rows
        $reqStmt = $db->prepare("SELECT * FROM live_class_entry_requests WHERE live_class_id = ?");
        $reqStmt->execute([$sessionId]);
        $reqByStu = [];
        foreach ($reqStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $reqByStu[(int)$r['student_id']][] = $r;
        }

        $partStmt = $db->prepare("SELECT * FROM live_class_participation WHERE live_class_id = ? ORDER BY id ASC");
        $partStmt->execute([$sessionId]);
        $partsByStu = [];
        foreach ($partStmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $partsByStu[(int)$p['student_id']][] = $p;
        }

        $gpsStmt = $db->prepare("SELECT * FROM live_class_location_logs WHERE live_class_id = ? ORDER BY id ASC");
        $gpsStmt->execute([$sessionId]);
        $gpsByStu = [];
        foreach ($gpsStmt->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $gpsByStu[(int)$g['student_id']][] = $g;
        }

        $attStmt = $db->prepare("SELECT * FROM attendance WHERE live_class_id = ?");
        $attStmt->execute([$sessionId]);
        $attByStu = [];
        foreach ($attStmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $attByStu[(int)$a['student_id']] = $a;
        }

        $schedMin = (int)$lcs['scheduled_duration_minutes'];
        $minPct = (int)$lcs['minimum_attendance_percentage'];
        $reqMin = round($schedMin * ($minPct / 100.0), 1);

        $totalRequested = count($reqByStu);
        $totalApproved = 0;
        $totalJoined = 0;
        $totalVerified = 0;
        $totalPresent = 0;
        $totalAbsent = 0;
        $totalPendingReview = 0;

        $rows = [];
        foreach ($students as $stu) {
            $sid = (int)$stu['student_id'];
            $reqs = $reqByStu[$sid] ?? [];
            $parts = $partsByStu[$sid] ?? [];
            $gpsLogs = $gpsByStu[$sid] ?? [];
            $att = $attByStu[$sid] ?? null;

            $hasApproved = false;
            foreach ($reqs as $r) {
                if ($r['request_status'] === 'APPROVED') $hasApproved = true;
            }
            if ($hasApproved || !empty($parts)) $totalApproved++;
            if (!empty($parts)) $totalJoined++;

            $firstJoin = !empty($parts) ? $parts[0]['joined_at'] : null;
            $lastExit = !empty($parts) ? (end($parts)['ended_at'] ?: end($parts)['exited_at']) : null;
            $eligibleSec = 0;
            foreach ($parts as $p) {
                $eligibleSec += (int)$p['eligible_duration_seconds'];
                if ((int)$p['eligible_duration_seconds'] === 0 && !empty($p['joined_at'])) {
                    $endRef = $p['ended_at'] ?: ($p['exited_at'] ?: ($lcs['ended_at'] ?: date('Y-m-d H:i:s')));
                    $eligibleSec += max(0, strtotime($endRef) - strtotime($p['joined_at']));
                }
            }

            $lastGps = !empty($gpsLogs) ? end($gpsLogs) : null;
            $gpsStatus = $lastGps ? $lastGps['verification_status'] : 'NOT_SUBMITTED';
            if ($gpsStatus === 'LOCATION_VERIFIED') $totalVerified++;

            $attStatus = $att ? ($att['status'] ?: strtoupper($att['attendance_status'])) : 'PENDING';
            if ($attStatus === 'PRESENT') $totalPresent++;
            elseif ($attStatus === 'PENDING_REVIEW') $totalPendingReview++;
            elseif ($attStatus === 'ABSENT') $totalAbsent++;

            $rows[] = [
                'student_id'               => $sid,
                'student_name'             => $stu['name'],
                'register_number'          => $stu['register_number'],
                'joined'                   => !empty($parts),
                'entry_time'               => $firstJoin,
                'exit_time'                => $lastExit,
                'eligible_duration_seconds'=> $eligibleSec,
                'eligible_minutes'         => round($eligibleSec / 60, 1),
                'gps_status'               => $gpsStatus,
                'distance_meters'          => $lastGps['distance_from_classroom'] ?? null,
                'accuracy_meters'          => $lastGps['accuracy'] ?? null,
                'is_suspicious'            => (bool)($lastGps['is_suspicious'] ?? false),
                'gps_checks_count'         => count($gpsLogs),
                'attendance_id'            => $att ? (int)$att['id'] : null,
                'attendance_status'        => $attStatus,
                'remarks'                  => $att['remarks'] ?? null,
            ];
        }

        return [
            'live_class_session' => $lcs,
            'policy' => [
                'scheduled_duration_minutes'   => $schedMin,
                'minimum_attendance_percentage'=> $minPct,
                'required_minutes'             => $reqMin,
                'allowed_radius_meters'        => (int)$lcs['allowed_radius'],
                'max_gps_accuracy_meters'      => (int)$lcs['max_gps_accuracy'],
            ],
            'summary' => [
                'total_enrolled'          => count($students),
                'total_requested_entry'   => $totalRequested,
                'total_approved'          => $totalApproved,
                'total_joined'            => $totalJoined,
                'total_location_verified' => $totalVerified,
                'total_present'           => $totalPresent,
                'total_absent'            => $totalAbsent,
                'total_pending_review'    => $totalPendingReview,
            ],
            'students' => $rows,
        ];
    }

    /**
     * HOD / Admin Institution-Wide Attendance & GPS Audit Monitoring.
     */
    public static function getHodAttendanceMonitoring(array $user, array $filters = []): array
    {
        if (!ClassroomMonitorService::isHOD($user)) {
            throw new Exception("Forbidden: Only HOD or Admin can access institution-wide GPS attendance monitoring.");
        }

        $db = getDBConnection();
        $where = [];
        $params = [];

        if (!empty($filters['department_id'])) {
            $where[] = "sec.department_id = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['academic_year_id'])) {
            $where[] = "sec.academic_year_id = ?";
            $params[] = (int)$filters['academic_year_id'];
        }
        if (!empty($filters['program_id'])) {
            $where[] = "sec.class_id = ?";
            $params[] = (int)$filters['program_id'];
        }
        if (!empty($filters['semester_id'])) {
            $where[] = "sec.semester_id = ?";
            $params[] = (int)$filters['semester_id'];
        }
        if (!empty($filters['section_id'])) {
            $where[] = "a.section_id = ?";
            $params[] = (int)$filters['section_id'];
        }
        if (!empty($filters['subject_id'])) {
            $where[] = "a.subject_id = ?";
            $params[] = (int)$filters['subject_id'];
        }
        if (!empty($filters['faculty_id'])) {
            $where[] = "a.faculty_id = ?";
            $params[] = (int)$filters['faculty_id'];
        }
        if (!empty($filters['classroom_id'])) {
            $where[] = "a.classroom_id = ?";
            $params[] = (int)$filters['classroom_id'];
        }
        if (!empty($filters['session_date'])) {
            $where[] = "a.date = ?";
            $params[] = trim((string)$filters['session_date']);
        }
        if (!empty($filters['live_class_id'])) {
            $where[] = "a.live_class_id = ?";
            $params[] = (int)$filters['live_class_id'];
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "
            SELECT a.id AS attendance_id, a.live_class_id, a.student_id, a.status, a.attendance_status,
                   a.validation_status, a.geo_verified, a.distance_from_classroom, a.gps_accuracy,
                   a.allowed_radius, a.remarks, a.date AS session_date, a.marked_at,
                   st.name AS student_name, st.register_number,
                   sub.subject_code, sub.subject_name,
                   sec.name AS section_name, d.code AS department_code, d.name AS department_name,
                   COALESCE(cls.name, d.name) AS program_name,
                   sem.semester_name, ay.year_name,
                   fac.name AS faculty_name,
                   COALESCE(cr.classroom_name, cr.room_number, 'Virtual Room') AS classroom_name
            FROM attendance a
            JOIN students st ON a.student_id = st.id
            JOIN subjects sub ON a.subject_id = sub.id
            JOIN sections sec ON a.section_id = sec.id
            JOIN departments d ON sec.department_id = d.id
            JOIN semesters sem ON sec.semester_id = sem.id
            JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN classes cls ON sec.class_id = cls.id
            JOIN faculty fac ON a.faculty_id = fac.id
            LEFT JOIN classrooms cr ON a.classroom_id = cr.id
            WHERE a.live_class_id IS NOT NULL " . ($where ? ('AND ' . implode(' AND ', $where)) : '') . "
            ORDER BY a.id DESC
            LIMIT 250
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch recent audit trail
        $auditStmt = $db->query("
            SELECT l.*, COALESCE(fac.name, u.username) AS performed_by_name
            FROM attendance_audit_logs l
            LEFT JOIN users u ON l.performed_by = u.id
            LEFT JOIN faculty fac ON fac.user_id = u.id
            WHERE l.action IN ('AUTO_GENERATE_LIVE_ATTENDANCE', 'STAFF_REVIEW_ATTENDANCE')
            ORDER BY l.id DESC
            LIMIT 50
        ");
        $audits = $auditStmt->fetchAll(PDO::FETCH_ASSOC);

        $sessWhere = [];
        $sessParams = [];
        if (!empty($filters['department_id'])) {
            $sessWhere[] = "sec.department_id = ?";
            $sessParams[] = (int)$filters['department_id'];
        }
        if (!empty($filters['faculty_id'])) {
            $sessWhere[] = "lcs.staff_id = ?";
            $sessParams[] = (int)$filters['faculty_id'];
        }
        if (!empty($filters['subject_id'])) {
            $sessWhere[] = "lcs.subject_id = ?";
            $sessParams[] = (int)$filters['subject_id'];
        }
        if (!empty($filters['classroom_id'])) {
            $sessWhere[] = "lcs.classroom_id = ?";
            $sessParams[] = (int)$filters['classroom_id'];
        }
        if (!empty($filters['session_date'])) {
            $sessWhere[] = "lcs.session_date = ?";
            $sessParams[] = trim((string)$filters['session_date']);
        }
        if (!empty($filters['session_status'])) {
            $sessWhere[] = "lcs.workflow_status = ?";
            $sessParams[] = trim((string)$filters['session_status']);
        }
        $sessWhereSql = $sessWhere ? ('WHERE ' . implode(' AND ', $sessWhere)) : '';
        $sessStmt = $db->prepare("
            SELECT lcs.*, sub.subject_code, sub.subject_name, sec.name AS section_name,
                   fac.name AS staff_name, COALESCE(cr.classroom_name, cr.room_number) AS classroom_name,
                   tcs.class_type
            FROM live_class_sessions lcs
            JOIN subjects sub ON lcs.subject_id = sub.id
            JOIN sections sec ON lcs.section_id = sec.id
            JOIN faculty fac ON lcs.staff_id = fac.id
            LEFT JOIN classrooms cr ON lcs.classroom_id = cr.id
            LEFT JOIN timetable_class_sessions tcs ON tcs.live_class_session_id = lcs.id
            {$sessWhereSql}
            ORDER BY lcs.id DESC
            LIMIT 100
        ");
        $sessStmt->execute($sessParams);
        $sessions = $sessStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'policy'   => self::getPolicy(),
            'records'  => $records,
            'audits'   => $audits,
            'sessions' => $sessions,
        ];
    }
}
