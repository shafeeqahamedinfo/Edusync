<?php
/**
 * LiveClassroomCommandService
 * Orchestrates the EduSync Live Classroom Command Console:
 * - Today's Timetable, Active Sessions, Upcoming Periods, Completed Classes, Summary
 * - Class Command Console (Option A: Physical Class w/ QR + 4-Digit PIN; Option B: Live Classroom w/ 6-Digit PIN)
 * - Duplicate active session prevention per timetable period & date
 * - Staff Control Panel helpers (Regenerate PIN, Live Attendance Dashboard w/ filters)
 * - Timetable-based Next Class Automation & Daily Class Summary
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ClassroomService.php';
require_once __DIR__ . '/ClassroomMonitorService.php';
require_once __DIR__ . '/LiveClassroomAttendanceService.php';
require_once __DIR__ . '/GeoFenceService.php';

class LiveClassroomCommandService
{
    /**
     * Check if user is authorized to manage a timetable period (assigned staff or HOD/Admin).
     */
    public static function canManageTimetable(array $tt, array $user): bool
    {
        if (ClassroomMonitorService::isHOD($user)) {
            return true;
        }
        $facultyId = (int)($user['faculty_id'] ?? 0);
        return $facultyId > 0 && ((int)$tt['faculty_id'] === $facultyId || (int)($tt['staff_id'] ?? 0) === $facultyId);
    }

    /**
     * Load full timetable period metadata with academic hierarchy & classroom GPS.
     */
    public static function getTimetableDetails(int $timetableId): ?array
    {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT t.*,
                   s.subject_name, s.subject_code,
                   c.name AS program_name, c.code AS program_code,
                   sec.name AS section_name,
                   sem.name AS semester_name,
                   ay.year_name AS academic_year_name,
                   cr.classroom_name, cr.room_number, cr.building_name, cr.building, cr.floor,
                   cr.latitude, cr.longitude,
                   COALESCE(cr.allowed_radius, cr.allowed_radius_meters, 50) AS allowed_radius,
                   COALESCE(cr.max_gps_accuracy, 100) AS max_gps_accuracy,
                   cr.status AS classroom_status,
                   f.name AS staff_name, f.employee_id AS staff_code
            FROM timetables t
            JOIN subjects s ON t.subject_id = s.id
            JOIN sections sec ON t.section_id = sec.id
            JOIN classes c ON t.class_id = c.id
            JOIN classrooms cr ON t.classroom_id = cr.id
            JOIN faculty f ON t.faculty_id = f.id
            LEFT JOIN semesters sem ON COALESCE(t.semester_id, sec.semester_id) = sem.id
            LEFT JOIN academic_years ay ON COALESCE(t.academic_year_id, sec.academic_year_id) = ay.id
            WHERE t.id = ?
        ");
        $stmt->execute([$timetableId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get today's Live Classroom module overview for a faculty member (or HOD).
     */
    public static function getFacultyModuleOverview(int $facultyId, array $user, ?string $date = null): array
    {
        $db = getDBConnection();
        $date = $date ?: date('Y-m-d');
        $dayName = date('l', strtotime($date));
        $nowTime = date('H:i:s');
        $isHod = ClassroomMonitorService::isHOD($user);

        // Today's timetable periods
        $sql = "
            SELECT t.*,
                   s.subject_name, s.subject_code,
                   c.name AS program_name, c.code AS program_code,
                   sec.name AS section_name,
                   sem.name AS semester_name,
                   ay.year_name AS academic_year_name,
                   cr.classroom_name, cr.room_number,
                   f.name AS staff_name,
                   tcs.id AS tcs_id, tcs.class_type, tcs.live_class_session_id,
                   tcs.attendance_session_id AS tcs_att_session_id,
                   tcs.session_status AS tcs_status, tcs.actual_start, tcs.actual_end,
                   ps.session_code AS live_pin, ps.status AS ps_status,
                   att_s.pin_code AS physical_pin, att_s.status AS att_s_status
            FROM timetables t
            JOIN subjects s ON t.subject_id = s.id
            JOIN sections sec ON t.section_id = sec.id
            JOIN classes c ON t.class_id = c.id
            JOIN classrooms cr ON t.classroom_id = cr.id
            JOIN faculty f ON t.faculty_id = f.id
            LEFT JOIN semesters sem ON COALESCE(t.semester_id, sec.semester_id) = sem.id
            LEFT JOIN academic_years ay ON COALESCE(t.academic_year_id, sec.academic_year_id) = ay.id
            LEFT JOIN timetable_class_sessions tcs
                   ON tcs.timetable_id = t.id AND tcs.session_date = ? AND tcs.session_status != 'CANCELLED'
            LEFT JOIN presentation_sessions ps ON tcs.live_class_session_id = ps.id
            LEFT JOIN attendance_sessions att_s ON tcs.attendance_session_id = att_s.id
            WHERE t.day_of_week = ? AND t.status != 'cancelled'
        ";
        $params = [$date, $dayName];
        if (!$isHod || $facultyId > 0) {
            $sql .= " AND (t.faculty_id = ? OR t.staff_id = ?)";
            $params[] = $facultyId;
            $params[] = $facultyId;
        }
        $sql .= " ORDER BY t.period_number ASC, t.start_time ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $upcoming = [];
        $completed = [];
        foreach ($periods as &$p) {
            $status = $p['tcs_status'] ?: 'NOT_STARTED';
            $p['effective_status'] = $status;
            if (in_array($status, ['ENDED', 'ATTENDANCE_PENDING', 'ATTENDANCE_FINALIZED'], true)) {
                $completed[] = $p;
            } elseif (!in_array($status, ['ACTIVE', 'PAUSED', 'CREATED', 'READY'], true)) {
                if ($p['end_time'] >= $nowTime || $status === 'NOT_STARTED') {
                    $upcoming[] = $p;
                }
            }
        }
        unset($p);

        // Active live classroom sessions for this faculty
        $actStmt = $db->prepare("
            SELECT ps.*, pf.title, s.subject_name, s.subject_code, sec.name AS section_name,
                   cr.classroom_name, cr.room_number, lcs.workflow_status, lcs.live_session_uid,
                   tcs.class_type
            FROM presentation_sessions ps
            LEFT JOIN presentation_files pf ON ps.presentation_id = pf.id
            JOIN subjects s ON ps.subject_id = s.id
            JOIN sections sec ON ps.section_id = sec.id
            LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
            LEFT JOIN live_class_sessions lcs ON lcs.id = ps.id
            LEFT JOIN timetable_class_sessions tcs ON tcs.live_class_session_id = ps.id
            WHERE ps.faculty_id = ? AND ps.status IN ('active', 'paused')
            ORDER BY ps.started_at DESC
        ");
        $actStmt->execute([$facultyId]);
        $activeSessions = $actStmt->fetchAll(PDO::FETCH_ASSOC);

        // Today's attendance summary
        $sumStmt = $db->prepare("
            SELECT
                COUNT(DISTINCT a.id) AS total_records,
                SUM(CASE WHEN a.attendance_status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN a.attendance_status = 'Absent' AND a.validation_status != 'pending' THEN 1 ELSE 0 END) AS absent_count,
                SUM(CASE WHEN a.validation_status = 'pending' OR a.status = 'PENDING_REVIEW' THEN 1 ELSE 0 END) AS pending_count
            FROM attendance a
            WHERE a.faculty_id = ? AND a.date = ?
        ");
        $sumStmt->execute([$facultyId, $date]);
        $attSummary = $sumStmt->fetch(PDO::FETCH_ASSOC) ?: [
            'total_records' => 0, 'present_count' => 0, 'absent_count' => 0, 'pending_count' => 0
        ];

        return [
            'date'               => $date,
            'day_name'           => $dayName,
            'today_periods'      => $periods,
            'active_sessions'    => $activeSessions,
            'upcoming_periods'   => $upcoming,
            'completed_classes'  => $completed,
            'attendance_summary' => [
                'total_records' => (int)($attSummary['total_records'] ?? 0),
                'present_count' => (int)($attSummary['present_count'] ?? 0),
                'absent_count'  => (int)($attSummary['absent_count'] ?? 0),
                'pending_count' => (int)($attSummary['pending_count'] ?? 0),
            ],
        ];
    }

    /**
     * Get Command Console data for a specific timetable period.
     */
    public static function getCommandConsoleData(int $timetableId, array $user, ?string $date = null): array
    {
        $tt = self::getTimetableDetails($timetableId);
        if (!$tt) {
            throw new Exception("Timetable period #{$timetableId} was not found.");
        }
        if (!self::canManageTimetable($tt, $user)) {
            throw new Exception("Unauthorized: Only the assigned staff member or HOD can open this Class Command Console.");
        }

        $date = $date ?: date('Y-m-d');
        $db = getDBConnection();

        $tcsStmt = $db->prepare("
            SELECT tcs.*, ps.session_code AS live_pin, ps.status AS ps_status,
                   att_s.pin_code AS physical_pin, att_s.qr_token, att_s.status AS att_status
            FROM timetable_class_sessions tcs
            LEFT JOIN presentation_sessions ps ON tcs.live_class_session_id = ps.id
            LEFT JOIN attendance_sessions att_s ON tcs.attendance_session_id = att_s.id
            WHERE tcs.timetable_id = ? AND tcs.session_date = ? AND tcs.session_status != 'CANCELLED'
            ORDER BY tcs.id DESC LIMIT 1
        ");
        $tcsStmt->execute([$timetableId, $date]);
        $existingSession = $tcsStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        // Check classroom GPS readiness
        $gpsReady = ($tt['latitude'] !== null && $tt['longitude'] !== null && ((float)$tt['latitude'] != 0.0 || (float)$tt['longitude'] != 0.0));
        $classroomActive = ($tt['classroom_status'] === 'active');

        return [
            'timetable'        => $tt,
            'session_date'     => $date,
            'existing_session' => $existingSession,
            'gps_ready'        => $gpsReady,
            'classroom_active' => $classroomActive,
        ];
    }

    /**
     * Prevent duplicate active session for the same timetable period & date.
     */
    private static function assertNoDuplicateTimetableSession(PDO $db, int $timetableId, string $date): void
    {
        $stmt = $db->prepare("
            SELECT id, class_type, session_status
            FROM timetable_class_sessions
            WHERE timetable_id = ? AND session_date = ?
              AND session_status IN ('CREATED', 'READY', 'ACTIVE', 'PAUSED')
            LIMIT 1
        ");
        $stmt->execute([$timetableId, $date]);
        $dup = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($dup) {
            throw new Exception("A {$dup['class_type']} session is already {$dup['session_status']} for this timetable period today. Resume or end it instead of creating a duplicate.");
        }
    }

    /**
     * Option A: Start Physical Class (Dynamic QR + 4-Digit PIN + GPS + Real-Time Attendance).
     */
    public static function startPhysicalClass(int $timetableId, array $user, ?string $date = null): array
    {
        $tt = self::getTimetableDetails($timetableId);
        if (!$tt) {
            throw new Exception("Timetable period not found.");
        }
        if (!self::canManageTimetable($tt, $user)) {
            throw new Exception("Unauthorized: You are not assigned to this timetable period.");
        }
        if ($tt['status'] === 'cancelled') {
            throw new Exception("Cannot start class: Timetable period is cancelled.");
        }
        if ($tt['classroom_status'] !== 'active') {
            throw new Exception("Selected classroom is currently inactive.");
        }
        if ($tt['latitude'] === null || $tt['longitude'] === null) {
            throw new Exception("Classroom GPS coordinates are not configured. Contact HOD/Admin.");
        }

        $date = $date ?: date('Y-m-d');
        $db = getDBConnection();
        self::assertNoDuplicateTimetableSession($db, $timetableId, $date);

        $facultyId = (int)$tt['faculty_id'];
        $userId = (int)$user['id'];
        $pin4 = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
        $qrToken = bin2hex(random_bytes(16));
        $attUid = 'ATT-PHY-' . $timetableId . '-' . strtoupper(bin2hex(random_bytes(3)));
        $expiresAt = date('Y-m-d H:i:s', time() + 7200);
        $nowTs = date('Y-m-d H:i:s');

        $db->beginTransaction();
        try {
            $existAttStmt = $db->prepare("SELECT id, session_id FROM attendance_sessions WHERE timetable_id = ? AND session_date = ? LIMIT 1 FOR UPDATE");
            $existAttStmt->execute([$timetableId, $date]);
            $existAtt = $existAttStmt->fetch(PDO::FETCH_ASSOC);

            if ($existAtt) {
                $attSessionId = (int)$existAtt['id'];
                $attUid = $existAtt['session_id'] ?: $attUid;
                $updAtt = $db->prepare("
                    UPDATE attendance_sessions
                    SET session_code = ?, faculty_id = ?, subject_id = ?, section_id = ?, classroom_id = ?,
                        attendance_method = 'QR_PIN', opened_by = ?, opened_at = COALESCE(opened_at, ?),
                        qr_token = ?, qr_token_hash = ?, pin_code = ?, pin_hash = ?,
                        qr_expires_at = ?, pin_expires_at = ?,
                        geo_latitude = ?, geo_longitude = ?, geo_radius = ?, gps_enabled = 1,
                        status = 'active', started_at = COALESCE(started_at, ?), ended_at = NULL, closed_at = NULL
                    WHERE id = ?
                ");
                $updAtt->execute([
                    $pin4,
                    $facultyId,
                    (int)$tt['subject_id'],
                    (int)$tt['section_id'],
                    (int)$tt['classroom_id'],
                    $userId,
                    $nowTs,
                    $qrToken,
                    hash('sha256', $qrToken),
                    $pin4,
                    hash('sha256', $pin4),
                    $expiresAt,
                    $expiresAt,
                    (float)$tt['latitude'],
                    (float)$tt['longitude'],
                    (int)$tt['allowed_radius'],
                    $nowTs,
                    $attSessionId,
                ]);
            } else {
                $insAtt = $db->prepare("
                    INSERT INTO attendance_sessions
                    (session_id, session_code, timetable_id, session_date, faculty_id, subject_id, section_id, classroom_id,
                     attendance_method, opened_by, opened_at, created_by, qr_token, qr_token_hash, pin_code, pin_hash,
                     qr_expires_at, pin_expires_at, start_time, opening_time, end_time, closing_time,
                     geo_latitude, geo_longitude, geo_radius, gps_enabled, status, started_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'QR_PIN', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'active', ?)
                ");
                $insAtt->execute([
                    $attUid,
                    $pin4,
                    $timetableId,
                    $date,
                    $facultyId,
                    (int)$tt['subject_id'],
                    (int)$tt['section_id'],
                    (int)$tt['classroom_id'],
                    $userId,
                    $nowTs,
                    $userId,
                    $qrToken,
                    hash('sha256', $qrToken),
                    $pin4,
                    hash('sha256', $pin4),
                    $expiresAt,
                    $expiresAt,
                    $tt['start_time'],
                    $tt['start_time'],
                    $tt['end_time'],
                    $tt['end_time'],
                    (float)$tt['latitude'],
                    (float)$tt['longitude'],
                    (int)$tt['allowed_radius'],
                    $nowTs,
                ]);
                $attSessionId = (int)$db->lastInsertId();
            }

            $insTcs = $db->prepare("
                INSERT INTO timetable_class_sessions
                (timetable_id, session_date, class_type, staff_id, classroom_id, attendance_session_id,
                 session_status, scheduled_start, scheduled_end, actual_start, created_by)
                VALUES (?, ?, 'PHYSICAL', ?, ?, ?, 'ACTIVE', ?, ?, ?, ?)
            ");
            $insTcs->execute([
                $timetableId,
                $date,
                $facultyId,
                (int)$tt['classroom_id'],
                $attSessionId,
                $tt['start_time'],
                $tt['end_time'],
                $nowTs,
                $userId,
            ]);
            $tcsId = (int)$db->lastInsertId();

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'timetable_class_session_id' => $tcsId,
            'attendance_session_id'      => $attSessionId,
            'session_uid'                => $attUid,
            'class_type'                 => 'PHYSICAL',
            'pin_code'                   => $pin4,
            'qr_token'                   => $qrToken,
            'qr_payload'                 => json_encode(['session_id' => $attSessionId, 'token' => $qrToken, 'pin' => $pin4]),
            'session_status'             => 'ACTIVE',
            'timetable'                  => $tt,
        ];
    }

    /**
     * Option B: Create Live Classroom from a timetable period.
     */
    public static function createLiveClassroom(int $timetableId, array $user, array $opts = []): array
    {
        $tt = self::getTimetableDetails($timetableId);
        if (!$tt) {
            throw new Exception("Timetable period not found.");
        }
        if (!self::canManageTimetable($tt, $user)) {
            throw new Exception("Unauthorized: You are not assigned to this timetable period.");
        }
        if ($tt['status'] === 'cancelled') {
            throw new Exception("Cannot create live classroom: Timetable period is cancelled.");
        }

        $date = $opts['session_date'] ?? date('Y-m-d');
        $db = getDBConnection();
        self::assertNoDuplicateTimetableSession($db, $timetableId, $date);

        $facultyId = (int)$tt['faculty_id'];
        $res = LiveClassroomAttendanceService::startLiveClassroomWithAttendance($facultyId, [
            'timetable_id'     => $timetableId,
            'presentation_id'  => $opts['presentation_id'] ?? null,
            'subject_id'       => (int)$tt['subject_id'],
            'section_id'       => (int)$tt['section_id'],
            'classroom_id'     => (int)$tt['classroom_id'],
            'class_date'       => $date,
            'start_time'       => $tt['start_time'],
            'expected_end_time'=> $tt['end_time'],
            'timetable_period' => (int)$tt['period_number'],
        ]);

        $sessionId = (int)$res['session_id'];
        $attSessionId = !empty($res['live_class_session']['attendance_session_id'])
            ? (int)$res['live_class_session']['attendance_session_id']
            : null;

        $db->prepare("UPDATE live_class_sessions SET workflow_status = 'ACTIVE' WHERE id = ?")->execute([$sessionId]);

        $insTcs = $db->prepare("
            INSERT INTO timetable_class_sessions
            (timetable_id, session_date, class_type, staff_id, classroom_id, live_class_session_id,
             attendance_session_id, session_status, scheduled_start, scheduled_end, actual_start, created_by)
            VALUES (?, ?, 'LIVE_CLASSROOM', ?, ?, ?, ?, 'ACTIVE', ?, ?, NOW(), ?)
        ");
        $insTcs->execute([
            $timetableId,
            $date,
            $facultyId,
            (int)$tt['classroom_id'],
            $sessionId,
            $attSessionId,
            $tt['start_time'],
            $tt['end_time'],
            (int)$user['id'],
        ]);
        $tcsId = (int)$db->lastInsertId();

        $res['timetable_class_session_id'] = $tcsId;
        $res['class_type'] = 'LIVE_CLASSROOM';
        return $res;
    }

    /**
     * Regenerate 6-digit PIN if no active entry or participation depends on the old PIN.
     */
    public static function regeneratePin(int $sessionId, array $user): array
    {
        $db = getDBConnection();
        $session = ClassroomMonitorService::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if (!ClassroomMonitorService::canApproveClassroomRequests($session, $user)) {
            throw new Exception("Forbidden: Only the assigned instructor or HOD can regenerate the PIN.");
        }
        if (($session['status'] ?? '') === 'ended') {
            throw new Exception("Cannot regenerate PIN for an ended session.");
        }

        // Check if any entry request or active participation already exists
        $depStmt = $db->prepare("
            SELECT
                (SELECT COUNT(*) FROM live_class_entry_requests WHERE live_class_id = ? AND request_status IN ('PENDING', 'APPROVED')) +
                (SELECT COUNT(*) FROM live_class_participation WHERE live_class_id = ? AND participation_status = 'ACTIVE')
                AS deps
        ");
        $depStmt->execute([$sessionId, $sessionId]);
        $deps = (int)$depStmt->fetchColumn();
        if ($deps > 0) {
            throw new Exception("Cannot regenerate PIN: {$deps} active student entry/participation record(s) already depend on the current PIN.");
        }

        $newPin = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $db->prepare("UPDATE presentation_sessions SET session_code = ? WHERE id = ?")->execute([$newPin, $sessionId]);
        $db->prepare("UPDATE live_class_sessions SET pin_regenerated_at = NOW() WHERE id = ?")->execute([$sessionId]);

        if (!empty($session['attendance_session_id'])) {
            $db->prepare("UPDATE attendance_sessions SET session_code = ?, pin_code = ?, pin_hash = ? WHERE id = ?")
               ->execute([$newPin, $newPin, hash('sha256', $newPin), (int)$session['attendance_session_id']]);
        }

        logAudit((int)$user['id'], 'REGENERATE_LIVE_CLASS_PIN', 'presentation_sessions', $sessionId, "PIN regenerated to {$newPin}");

        return ['session_id' => $sessionId, 'session_code' => $newPin];
    }

    /**
     * Real-time Staff Live Attendance Dashboard with server-calculated participation & filters.
     */
    public static function getLiveAttendanceDashboard(int $sessionId, array $user, string $filter = 'all'): array
    {
        $db = getDBConnection();
        $session = ClassroomMonitorService::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if (!ClassroomMonitorService::canApproveClassroomRequests($session, $user)) {
            throw new Exception("Forbidden: Only assigned instructor or HOD can view live attendance.");
        }

        $lcs = LiveClassroomAttendanceService::syncLiveClassSession($sessionId);
        $schedSec = max(60, ((int)$lcs['scheduled_duration_minutes']) * 60);
        $minPct = max(1, min(100, (int)$lcs['minimum_attendance_percentage']));
        $reqSec = (int)floor($schedSec * ($minPct / 100.0));
        $nowTs = time();

        $stuStmt = $db->prepare("
            SELECT id, user_id, name, register_number
            FROM students
            WHERE section_id = ? AND status = 'active'
            ORDER BY register_number ASC
        ");
        $stuStmt->execute([(int)$lcs['section_id']]);
        $students = $stuStmt->fetchAll(PDO::FETCH_ASSOC);

        $rows = [];
        $counts = [
            'all' => count($students), 'joined' => 0, 'waiting' => 0,
            'rejected' => 0, 'location_failed' => 0, 'pending_review' => 0, 'reentry_required' => 0
        ];

        foreach ($students as $stu) {
            $sid = (int)$stu['id'];

            // Latest entry/reentry request
            $reqStmt = $db->prepare("
                SELECT * FROM live_class_entry_requests
                WHERE live_class_id = ? AND student_id = ?
                ORDER BY id DESC LIMIT 1
            ");
            $reqStmt->execute([$sessionId, $sid]);
            $lastReq = $reqStmt->fetch(PDO::FETCH_ASSOC);

            // Participation intervals
            $pStmt = $db->prepare("
                SELECT * FROM live_class_participation
                WHERE live_class_id = ? AND student_id = ?
                ORDER BY id ASC
            ");
            $pStmt->execute([$sessionId, $sid]);
            $periods = $pStmt->fetchAll(PDO::FETCH_ASSOC);

            $totalSec = 0;
            $entryTime = null;
            $currentPartStatus = 'NOT_JOINED';
            $reentryReq = false;
            $violations = 0;

            foreach ($periods as $idx => $p) {
                if ($idx === 0) {
                    $entryTime = $p['joined_at'];
                }
                $endRef = $p['ended_at'] ?: ($p['exited_at'] ?: null);
                $endTs = $endRef ? strtotime($endRef) : $nowTs;
                $totalSec += max(0, $endTs - strtotime($p['joined_at']));
                $currentPartStatus = $p['participation_status'];
                $violations = max($violations, (int)$p['violation_count']);
                if ($p['participation_status'] === 'REENTRY_APPROVAL_REQUIRED') {
                    $reentryReq = true;
                }
            }

            // Latest GPS
            $gStmt = $db->prepare("
                SELECT verification_status, distance_from_classroom, accuracy, verified_at
                FROM live_class_location_logs
                WHERE live_class_id = ? AND student_id = ?
                ORDER BY id DESC LIMIT 1
            ");
            $gStmt->execute([$sessionId, $sid]);
            $lastGps = $gStmt->fetch(PDO::FETCH_ASSOC);
            $gpsStatus = $lastGps ? $lastGps['verification_status'] : 'NOT_CHECKED';

            // Determine entry status label
            $entryStatus = 'NOT_REQUESTED';
            if ($reentryReq) {
                $entryStatus = 'REENTRY_APPROVAL_REQUIRED';
            } elseif (!empty($periods)) {
                $entryStatus = ($currentPartStatus === 'ACTIVE') ? 'APPROVED' : $currentPartStatus;
            } elseif ($lastReq) {
                $entryStatus = $lastReq['request_status'] === 'PENDING' ? 'REQUESTED' : $lastReq['request_status'];
            }

            // Eligibility indicator (while live, never show final Present prematurely)
            $pct = round(min(100, ($totalSec / $schedSec) * 100), 1);
            if (empty($periods)) {
                $eligibility = $entryStatus === 'REJECTED' ? 'REJECTED' : 'NOT_JOINED';
            } elseif ($gpsStatus === 'LOCATION_FAILED') {
                $eligibility = 'LOCATION_FAILED';
            } elseif ($gpsStatus !== 'LOCATION_VERIFIED') {
                $eligibility = 'PENDING_REVIEW';
            } elseif ($totalSec >= $reqSec) {
                $eligibility = 'ELIGIBLE';
            } else {
                $eligibility = 'IN_PROGRESS';
            }

            // Update filter counters
            if (!empty($periods)) $counts['joined']++;
            if ($entryStatus === 'REQUESTED') $counts['waiting']++;
            if ($entryStatus === 'REJECTED') $counts['rejected']++;
            if ($gpsStatus === 'LOCATION_FAILED') $counts['location_failed']++;
            if ($eligibility === 'PENDING_REVIEW') $counts['pending_review']++;
            if ($reentryReq) $counts['reentry_required']++;

            // Apply filter
            $include = match ($filter) {
                'joined'           => !empty($periods),
                'waiting'          => $entryStatus === 'REQUESTED',
                'rejected'         => $entryStatus === 'REJECTED',
                'location_failed'  => $gpsStatus === 'LOCATION_FAILED',
                'pending_review'   => $eligibility === 'PENDING_REVIEW',
                'reentry_required' => $reentryReq,
                default            => true,
            };

            if ($include) {
                $rows[] = [
                    'student_id'             => $sid,
                    'register_number'        => $stu['register_number'],
                    'student_name'           => $stu['name'],
                    'entry_status'           => $entryStatus,
                    'entry_time'             => $entryTime,
                    'participation_seconds'  => $totalSec,
                    'participation_pct'      => $pct,
                    'gps_status'             => $gpsStatus,
                    'gps_distance'           => $lastGps['distance_from_classroom'] ?? null,
                    'violation_count'        => $violations,
                    'attendance_eligibility' => $eligibility,
                    'current_status'         => $currentPartStatus,
                ];
            }
        }

        return [
            'session_id'       => $sessionId,
            'workflow_status'  => $lcs['workflow_status'] ?? $lcs['session_status'],
            'required_seconds' => $reqSec,
            'min_percentage'   => $minPct,
            'counts'           => $counts,
            'students'         => $rows,
        ];
    }

    /**
     * Check remaining timetable periods for today; if none remain, return Daily Class Summary.
     */
    public static function getNextPeriodOrDailySummary(int $facultyId, ?string $date = null): array
    {
        $db = getDBConnection();
        $date = $date ?: date('Y-m-d');
        $dayName = date('l', strtotime($date));

        $stmt = $db->prepare("
            SELECT t.*, s.subject_name, s.subject_code, c.name AS program_name,
                   sec.name AS section_name, cr.classroom_name, cr.room_number,
                   f.name AS staff_name,
                   tcs.id AS tcs_id, tcs.class_type, tcs.session_status AS tcs_status,
                   tcs.live_class_session_id, tcs.attendance_session_id
            FROM timetables t
            JOIN subjects s ON t.subject_id = s.id
            JOIN classes c ON t.class_id = c.id
            JOIN sections sec ON t.section_id = sec.id
            JOIN classrooms cr ON t.classroom_id = cr.id
            JOIN faculty f ON t.faculty_id = f.id
            LEFT JOIN timetable_class_sessions tcs
                   ON tcs.timetable_id = t.id AND tcs.session_date = ? AND tcs.session_status != 'CANCELLED'
            WHERE (t.faculty_id = ? OR t.staff_id = ?) AND t.day_of_week = ? AND t.status != 'cancelled'
            ORDER BY t.period_number ASC, t.start_time ASC
        ");
        $stmt->execute([$date, $facultyId, $facultyId, $dayName]);
        $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $nextPeriod = null;
        $physicalCompleted = 0;
        $liveCompleted = 0;
        $attFinalized = 0;
        $attPending = 0;
        $totalEnrolled = 0;
        $totalPresent = 0;
        $totalAbsent = 0;
        $periodSummaries = [];

        foreach ($periods as $p) {
            $status = $p['tcs_status'] ?: 'NOT_STARTED';
            $isDone = in_array($status, ['ENDED', 'ATTENDANCE_PENDING', 'ATTENDANCE_FINALIZED'], true);

            if (!$isDone && $nextPeriod === null) {
                $nextPeriod = $p;
            }

            if ($isDone) {
                if ($p['class_type'] === 'PHYSICAL') $physicalCompleted++;
                if ($p['class_type'] === 'LIVE_CLASSROOM') $liveCompleted++;
                if ($status === 'ATTENDANCE_FINALIZED') $attFinalized++;
                if ($status === 'ATTENDANCE_PENDING') $attPending++;
            }

            // Enrolled count for section
            $enrStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE section_id = ? AND status = 'active'");
            $enrStmt->execute([(int)$p['section_id']]);
            $enrolled = (int)$enrStmt->fetchColumn();
            $totalEnrolled += $enrolled;

            // Attendance breakdown for this specific timetable period + date
            $attStmt = $db->prepare("
                SELECT
                    SUM(CASE WHEN attendance_status = 'Present' THEN 1 ELSE 0 END) AS present_cnt,
                    SUM(CASE WHEN attendance_status = 'Absent' AND validation_status != 'pending' THEN 1 ELSE 0 END) AS absent_cnt,
                    SUM(CASE WHEN validation_status = 'pending' OR status = 'PENDING_REVIEW' THEN 1 ELSE 0 END) AS pending_cnt
                FROM attendance
                WHERE timetable_id = ? AND date = ?
            ");
            $attStmt->execute([(int)$p['id'], $date]);
            $attRow = $attStmt->fetch(PDO::FETCH_ASSOC);
            $pPresent = (int)($attRow['present_cnt'] ?? 0);
            $pAbsent = (int)($attRow['absent_cnt'] ?? 0);
            $pPending = (int)($attRow['pending_cnt'] ?? 0);
            $totalPresent += $pPresent;
            $totalAbsent += $pAbsent;

            $periodSummaries[] = [
                'timetable_id'   => (int)$p['id'],
                'period_number'  => (int)$p['period_number'],
                'subject_name'   => $p['subject_name'],
                'subject_code'   => $p['subject_code'],
                'section_name'   => $p['section_name'],
                'classroom'      => $p['classroom_name'] ?: $p['room_number'],
                'start_time'     => $p['start_time'],
                'end_time'       => $p['end_time'],
                'class_type'     => $p['class_type'] ?: 'NOT_STARTED',
                'session_status' => $status,
                'enrolled'       => $enrolled,
                'present'        => $pPresent,
                'absent'         => $pAbsent,
                'pending_review' => $pPending,
            ];
        }

        return [
            'date'            => $date,
            'has_next_period' => $nextPeriod !== null,
            'next_period'     => $nextPeriod,
            'daily_summary'   => [
                'total_scheduled_periods'   => count($periods),
                'physical_classes_completed'=> $physicalCompleted,
                'live_classrooms_completed' => $liveCompleted,
                'attendance_finalized'      => $attFinalized,
                'attendance_pending_review' => $attPending,
                'total_enrolled_students'   => $totalEnrolled,
                'total_present'             => $totalPresent,
                'total_absent'              => $totalAbsent,
                'periods'                   => $periodSummaries,
            ],
        ];
    }
}
