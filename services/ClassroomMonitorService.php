<?php
/**
 * ClassroomMonitorService
 * Server-authoritative Fullscreen Lock, Browser Activity Monitoring,
 * Staff-Controlled Entry & Re-entry Approval, Exit Timestamp Tracking,
 * Three-Strike Restriction, Session Restoration, and Staff/HOD Monitoring.
 *
 * CRITICAL SCOPE RULE:
 * Classroom entry, exit, violation, or re-entry actions NEVER modify
 * academic attendance, internal marks, or examination records.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ClassroomService.php';
require_once __DIR__ . '/NotificationService.php';

class ClassroomMonitorService
{
    public const MAX_VIOLATIONS = 3;
    public const FREE_ENTRY_LIMIT = 3;
    public const DEDUP_WINDOW_SECONDS = 3;

    public const ALLOWED_VIOLATION_TYPES = [
        'FULLSCREEN_EXIT',
        'TAB_SWITCH',
        'PAGE_HIDDEN',
        'WINDOW_BLUR',
        'NAVIGATION_AWAY',
    ];

    /**
     * Get or create session CSRF token.
     */
    public static function getCsrfToken(): string
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Verify CSRF token when running inside an HTTP session context.
     */
    public static function verifyCsrfToken(?string $providedToken): bool
    {
        if (empty($_SESSION['csrf_token']) || empty($providedToken)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $providedToken);
    }

    /**
     * Extract CSRF token from HTTP header or request payload.
     */
    public static function extractRequestCsrfToken(array $input = []): ?string
    {
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!empty($headerToken)) {
            return trim($headerToken);
        }
        if (!empty($input['csrf_token'])) {
            return trim((string)$input['csrf_token']);
        }
        if (!empty($_POST['csrf_token'])) {
            return trim((string)$_POST['csrf_token']);
        }
        return null;
    }

    /**
     * Determine whether an authenticated user has HOD (or Admin) institution-wide monitoring rights.
     */
    public static function isHOD(array $user): bool
    {
        $role = $user['role_name'] ?? '';
        if (strcasecmp($role, 'Admin') === 0) {
            return true;
        }
        if (strcasecmp($role, 'Faculty') !== 0) {
            return false;
        }

        $designation = (string)($user['profile']['designation'] ?? '');
        if (stripos($designation, 'Head') !== false || stripos($designation, 'HOD') !== false) {
            return true;
        }

        $name = trim((string)($user['profile']['name'] ?? ''));
        if ($name !== '') {
            $db = getDBConnection();
            $stmt = $db->prepare("SELECT COUNT(*) FROM departments WHERE hod_name = ?");
            $stmt->execute([$name]);
            if ((int)$stmt->fetchColumn() > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Strictly enforce who can APPROVE / REJECT live classroom requests.
     * Only the assigned classroom staff member or Admin is permitted.
     * Unassigned staff and non-assigned HODs can monitor read-only, not approve.
     */
    public static function canApproveClassroomRequests(array $session, array $user): bool
    {
        $role = $user['role_name'] ?? '';
        if (strcasecmp($role, 'Admin') === 0) {
            return true;
        }
        if (strcasecmp($role, 'Faculty') !== 0) {
            return false;
        }
        $facultyId = (int)($user['faculty_id'] ?? ($user['profile']['id'] ?? 0));
        return $facultyId > 0 && $facultyId === (int)$session['faculty_id'];
    }

    /**
     * Look up student profile from user_id.
     */
    public static function getStudentByUserId(int $studentUserId): array
    {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT s.*, sec.name AS section_name, d.name AS department_name, d.code AS department_code,
                   sem.semester_name, ay.year_name, COALESCE(c.name, d.name) AS program_name
            FROM students s
            JOIN sections sec ON s.section_id = sec.id
            JOIN departments d ON s.department_id = d.id
            JOIN semesters sem ON s.semester_id = sem.id
            JOIN academic_years ay ON s.academic_year_id = ay.id
            LEFT JOIN classes c ON sec.class_id = c.id
            WHERE s.user_id = ?
        ");
        $stmt->execute([$studentUserId]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$student) {
            throw new Exception("Student profile not found for this account.");
        }
        return $student;
    }

    /**
     * Fetch canonical live classroom session metadata by 6-digit code or session ID.
     */
    public static function findLiveClass(string $codeOrId): ?array
    {
        $db = getDBConnection();
        $trimmed = trim($codeOrId);
        $baseSql = "
            SELECT ps.*,
                   pf.title AS presentation_title, pf.file_path, pf.file_name, pf.file_type,
                   sub.subject_name, sub.subject_code,
                   sec.name AS section_name, sec.class_id,
                   COALESCE(cls.name, CONCAT('B.E ', d.code)) AS program_name,
                   COALESCE(cls.code, d.code) AS program_code,
                   d.name AS department_name, d.code AS department_code,
                   sem.semester_name, sem.semester_number,
                   ay.year_name,
                   fac.name AS faculty_name, fac.designation AS faculty_designation, fac.user_id AS faculty_user_id,
                   cr.room_number, cr.classroom_name
            FROM presentation_sessions ps
            JOIN presentation_files pf ON ps.presentation_id = pf.id
            JOIN subjects sub ON ps.subject_id = sub.id
            JOIN sections sec ON ps.section_id = sec.id
            JOIN departments d ON sec.department_id = d.id
            JOIN semesters sem ON sec.semester_id = sem.id
            JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN classes cls ON sec.class_id = cls.id
            JOIN faculty fac ON ps.faculty_id = fac.id
            LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
        ";

        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed) && strlen($trimmed) === 6) {
            $stmt = $db->prepare($baseSql . " WHERE ps.session_code = ? ORDER BY ps.id DESC LIMIT 1");
            $stmt->execute([$trimmed]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        }

        if (ctype_digit($trimmed)) {
            $stmt = $db->prepare($baseSql . " WHERE ps.id = ? LIMIT 1");
            $stmt->execute([(int)$trimmed]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Get the student's latest participation period for a live classroom.
     */
    private static function getLatestParticipation(int $sessionId, int $studentId, bool $forUpdate = false): ?array
    {
        $db = getDBConnection();
        $sql = "
            SELECT lcp.*, u.username AS approved_by_username,
                   COALESCE(fac.name, u.username) AS approved_by_name
            FROM live_class_participation lcp
            LEFT JOIN users u ON lcp.approved_by = u.id
            LEFT JOIN faculty fac ON fac.user_id = u.id
            WHERE lcp.live_class_id = ? AND lcp.student_id = ?
            ORDER BY lcp.period_number DESC, lcp.id DESC
            LIMIT 1
        " . ($forUpdate ? " FOR UPDATE" : "");
        $stmt = $db->prepare($sql);
        $stmt->execute([$sessionId, $studentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get the student's latest entry/re-entry request for a live classroom.
     */
    private static function getLatestRequest(int $sessionId, int $studentId, ?string $requestType = null, bool $forUpdate = false): ?array
    {
        $db = getDBConnection();
        $where = "lcer.live_class_id = ? AND lcer.student_id = ?";
        $params = [$sessionId, $studentId];
        if ($requestType !== null) {
            $where .= " AND lcer.request_type = ?";
            $params[] = $requestType;
        }
        $sql = "
            SELECT lcer.*,
                   COALESCE(fac.name, u.username) AS reviewed_by_name
            FROM live_class_entry_requests lcer
            LEFT JOIN users u ON lcer.reviewed_by = u.id
            LEFT JOIN faculty fac ON fac.user_id = u.id
            WHERE {$where}
            ORDER BY lcer.id DESC
            LIMIT 1
        " . ($forUpdate ? " FOR UPDATE" : "");
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Aggregate cumulative exit times & total violations across ALL periods of this live classroom.
     */
    private static function getCumulativeExitSummary(int $sessionId, int $studentId): array
    {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT lcv.id, lcv.participation_id, lcv.violation_type, lcv.violation_count,
                   lcv.event_id, lcv.device_type, lcv.browser_name, lcv.details,
                   lcv.violation_time, lcv.exit_time, lcv.return_time,
                   COALESCE(lcp.period_number, 1) AS period_number
            FROM live_class_violations lcv
            LEFT JOIN live_class_participation lcp ON lcv.participation_id = lcp.id
            WHERE lcv.live_class_id = ? AND lcv.student_id = ?
            ORDER BY lcv.id ASC
        ");
        $stmt->execute([$sessionId, $studentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $exitTimes = array_values(array_map(
            fn($r) => $r['exit_time'] ?: $r['violation_time'],
            $rows
        ));

        return [
            'total_violations' => count($rows),
            'first_exit_time'  => $exitTimes[0] ?? null,
            'second_exit_time' => $exitTimes[1] ?? null,
            'third_exit_time'  => $exitTimes[2] ?? null,
            'last_exit_time'   => !empty($exitTimes) ? end($exitTimes) : null,
            'violations'       => $rows,
        ];
    }

    /**
     * Send notification safely without failing core transactions if notification delivery has warnings.
     */
    private static function notifyUserSafely(?int $targetUserId, string $title, string $message, string $priority = 'high', string $actionUrl = ''): void
    {
        if (!$targetUserId || $targetUserId <= 0) {
            return;
        }
        try {
            NotificationService::send($targetUserId, $title, $message, 'classroom', $priority, $actionUrl ?: null);
        } catch (Throwable $e) {
            error_log('ClassroomMonitorService notify error: ' . $e->getMessage());
        }
    }

    /**
     * Sync compatibility row in presentation_participants for live session counts / slide sync / hand raise.
     */
    private static function syncPresentationParticipant(
        int $sessionId,
        int $studentId,
        string $pUid,
        string $status,
        string $connectionStatus,
        string $partStatusForLegacy,
        int $violationCount,
        ?string $exitReason,
        string $deviceType,
        string $browserName,
        int $fsSupported,
        int $fsActive,
        bool $markEnded = false
    ): void {
        $db = getDBConnection();
        $endedExpr = $markEnded ? 'NOW()' : 'NULL';
        $stmt = $db->prepare("
            INSERT INTO presentation_participants
            (participation_uid, session_id, student_id, joined_at, last_ping, status, connection_status,
             violation_count, participation_status, exit_reason, device_type, browser_name, fullscreen_supported, fullscreen_active, ended_at)
            VALUES (?, ?, ?, NOW(), NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, {$endedExpr})
            ON DUPLICATE KEY UPDATE
                participation_uid = VALUES(participation_uid),
                last_ping = NOW(),
                status = VALUES(status),
                connection_status = VALUES(connection_status),
                violation_count = VALUES(violation_count),
                participation_status = VALUES(participation_status),
                exit_reason = VALUES(exit_reason),
                device_type = VALUES(device_type),
                browser_name = VALUES(browser_name),
                fullscreen_supported = VALUES(fullscreen_supported),
                fullscreen_active = VALUES(fullscreen_active),
                ended_at = " . ($markEnded ? "COALESCE(ended_at, NOW())" : "NULL") . ",
                left_at = " . ($markEnded ? "COALESCE(left_at, NOW())" : "NULL") . "
        ");
        $stmt->execute([
            $pUid,
            $sessionId,
            $studentId,
            $status,
            $connectionStatus,
            $violationCount,
            $partStatusForLegacy,
            $exitReason,
            $deviceType,
            $browserName,
            $fsSupported,
            $fsActive,
        ]);
    }

    /**
     * Validate a 6-digit PIN and verify student authorization without starting participation yet.
     */
    public static function validatePinAndAccess(string $codeOrId, int $studentUserId): array
    {
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass($codeOrId);

        if (!$session) {
            throw new Exception("Invalid 6-digit classroom PIN or live class not found.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("This live classroom session has already ended.");
        }
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("Access Denied: This live classroom is restricted to Section {$session['section_name']}.");
        }

        $sessionId = (int)$session['id'];
        $studentId = (int)$student['id'];
        $part = self::getLatestParticipation($sessionId, $studentId);
        $req = self::getLatestRequest($sessionId, $studentId);
        $cum = self::getCumulativeExitSummary($sessionId, $studentId);

        if ($req && $req['request_type'] === 'INITIAL_ENTRY' && $req['request_status'] === 'REJECTED' && !$part) {
            throw new Exception("Access Denied: Your entry request for this live classroom was rejected by the instructor.");
        }
        if ($part && $part['participation_status'] === 'BLOCKED') {
            throw new Exception("Access Denied: Your re-entry request was rejected by the instructor.");
        }

        $maxLimit = $part ? (int)$part['max_violations_limit'] : self::MAX_VIOLATIONS;
        $periodNum = $part ? (int)$part['period_number'] : 0;
        $needsReentryApproval = $part && (
            $part['participation_status'] === 'REENTRY_APPROVAL_REQUIRED'
            || ($part['participation_status'] === 'ENDED' && $periodNum >= self::FREE_ENTRY_LIMIT)
        );
        $hasApprovedAfterEnd = $needsReentryApproval && $req && $req['request_status'] === 'APPROVED'
            && strtotime($req['reviewed_at'] ?: $req['requested_at']) >= strtotime($part['ended_at'] ?: '1970-01-01');
        if ($hasApprovedAfterEnd) {
            $needsReentryApproval = false;
        }

        return [
            'session_id'                  => $sessionId,
            'live_class_id'               => $sessionId,
            'session_code'                => $session['session_code'],
            'title'                       => $session['presentation_title'],
            'subject_name'                => $session['subject_name'],
            'subject_code'                => $session['subject_code'],
            'faculty_name'                => $session['faculty_name'],
            'program_name'                => $session['program_name'],
            'semester_name'               => $session['semester_name'],
            'year_name'                   => $session['year_name'],
            'section_name'                => $session['section_name'],
            'classroom_name'              => $session['classroom_name'] ?: ($session['room_number'] ?: 'Virtual Room'),
            'status'                      => $session['status'],
            'total_slides'                => (int)$session['total_slides'],
            'existing_violations'         => $part ? (int)$part['violation_count'] : 0,
            'total_violations_session'    => $cum['total_violations'],
            'first_exit_time'             => $part['first_exit_time'] ?? $cum['first_exit_time'],
            'second_exit_time'            => $part['second_exit_time'] ?? $cum['second_exit_time'],
            'third_exit_time'             => $part['third_exit_time'] ?? $cum['third_exit_time'],
            'has_active_session'          => ($part && $part['participation_status'] === 'ACTIVE'),
            'period_number'               => $periodNum,
            'free_entry_limit'            => self::FREE_ENTRY_LIMIT,
            'participation_status'        => $part ? $part['participation_status'] : 'NOT_JOINED',
            'entry_request_status'        => $req ? $req['request_status'] : null,
            'entry_request_type'          => $req ? $req['request_type'] : null,
            'entry_request_id'            => $req ? (int)$req['id'] : null,
            'requires_reentry'            => (bool)$needsReentryApproval,
            'can_enter_without_approval'  => !$needsReentryApproval && ($periodNum < self::FREE_ENTRY_LIMIT || ($part && $part['participation_status'] === 'ACTIVE')),
            'allow_student_reentry'       => (bool)($session['allow_student_reentry'] ?? 1),
            'max_violations'              => $maxLimit,
            'csrf_token'                  => self::getCsrfToken(),
        ];
    }

    /**
     * Step 1 of Staff-Controlled Entry:
     * Student submits PIN + confirmation -> creates PENDING INITIAL_ENTRY request (or returns existing request state).
     * Never grants access automatically; prevents duplicate PENDING requests.
     */
    public static function requestInitialEntry(string $codeOrId, int $studentUserId, array $clientMeta = []): array
    {
        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass($codeOrId);

        if (!$session) {
            throw new Exception("Invalid 6-digit classroom PIN or live class not found.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("This live classroom session has already ended.");
        }
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("Access Denied: This live classroom is restricted to Section {$session['section_name']}.");
        }

        $sessionId = (int)$session['id'];
        $studentId = (int)$student['id'];
        $deviceType = self::sanitizeDeviceType($clientMeta['device_type'] ?? 'Desktop');
        $browserName = substr(trim((string)($clientMeta['browser_name'] ?? 'Unknown')), 0, 60);
        $fsSupported = isset($clientMeta['fullscreen_supported']) ? ($clientMeta['fullscreen_supported'] ? 1 : 0) : 1;

        $newlyCreated = false;
        $requestRow = null;
        $partRow = null;

        $db->beginTransaction();
        try {
            $partRow = self::getLatestParticipation($sessionId, $studentId, true);
            $reqRow = self::getLatestRequest($sessionId, $studentId, null, true);

            // Case A: Student already has an ACTIVE participation period OR is within first 3 free entries
            $periodNum = $partRow ? (int)$partRow['period_number'] : 0;
            $inBlockedState = $partRow && in_array($partRow['participation_status'], ['REENTRY_APPROVAL_REQUIRED', 'BLOCKED'], true);
            $withinFreeEntries = !$inBlockedState && $periodNum < self::FREE_ENTRY_LIMIT;

            if (($partRow && $partRow['participation_status'] === 'ACTIVE') || $withinFreeEntries) {
                $db->commit();
                return [
                    'session_id'           => $sessionId,
                    'live_class_id'        => $sessionId,
                    'request_id'           => $reqRow ? (int)$reqRow['id'] : null,
                    'request_type'         => $reqRow ? $reqRow['request_type'] : 'INITIAL_ENTRY',
                    'request_status'       => ($partRow && $partRow['participation_status'] === 'ACTIVE') ? 'APPROVED' : 'AUTO_ALLOWED',
                    'approval_required'    => false,
                    'participation_status' => $partRow ? $partRow['participation_status'] : 'NOT_JOINED',
                    'period_number'        => $periodNum,
                    'can_enter'            => true,
                    'requires_reentry'     => false,
                    'duplicate_prevented'  => false,
                    'classroom'            => self::buildClassroomSummary($session),
                    'csrf_token'           => self::getCsrfToken(),
                ];
            }

            // Case B: Student reached 3 violations or 3 entries -> must go through re-entry approval workflow
            if ($partRow && (in_array($partRow['participation_status'], ['REENTRY_APPROVAL_REQUIRED', 'BLOCKED'], true) || ($partRow['participation_status'] === 'ENDED' && $periodNum >= self::FREE_ENTRY_LIMIT))) {
                $hasApprovedReentry = $partRow['participation_status'] === 'ENDED'
                    && $reqRow && $reqRow['request_status'] === 'APPROVED'
                    && strtotime($reqRow['reviewed_at'] ?: $reqRow['requested_at']) >= strtotime($partRow['ended_at'] ?: '1970-01-01');
                $db->commit();
                return [
                    'session_id'           => $sessionId,
                    'live_class_id'        => $sessionId,
                    'request_id'           => $reqRow ? (int)$reqRow['id'] : null,
                    'request_type'         => $reqRow ? $reqRow['request_type'] : 'REENTRY',
                    'request_status'       => $hasApprovedReentry ? 'APPROVED' : ($reqRow ? $reqRow['request_status'] : 'NOT_REQUESTED'),
                    'rejection_reason'     => $reqRow['rejection_reason'] ?? null,
                    'participation_status' => $partRow['participation_status'],
                    'period_number'        => $periodNum,
                    'approval_required'    => !$hasApprovedReentry,
                    'can_enter'            => $hasApprovedReentry,
                    'requires_reentry'     => !$hasApprovedReentry,
                    'duplicate_prevented'  => true,
                    'classroom'            => self::buildClassroomSummary($session),
                    'csrf_token'           => self::getCsrfToken(),
                ];
            }

            // Case C: Existing request check (prevent duplicate PENDING, honor REJECTED or recent APPROVED)
            if ($reqRow) {
                $reqAfterLastEnd = !$partRow || empty($partRow['ended_at'])
                    || strtotime($reqRow['reviewed_at'] ?: $reqRow['requested_at']) >= strtotime($partRow['ended_at']);

                if ($reqRow['request_status'] === 'PENDING') {
                    $db->commit();
                    return [
                        'session_id'           => $sessionId,
                        'live_class_id'        => $sessionId,
                        'request_id'           => (int)$reqRow['id'],
                        'request_type'         => $reqRow['request_type'],
                        'request_status'       => 'PENDING',
                        'requested_at'         => $reqRow['requested_at'],
                        'participation_status' => $partRow ? $partRow['participation_status'] : 'NOT_JOINED',
                        'can_enter'            => false,
                        'requires_reentry'     => false,
                        'duplicate_prevented'  => true,
                        'classroom'            => self::buildClassroomSummary($session),
                        'csrf_token'           => self::getCsrfToken(),
                    ];
                }

                if ($reqRow['request_status'] === 'APPROVED' && $reqAfterLastEnd) {
                    $db->commit();
                    return [
                        'session_id'           => $sessionId,
                        'live_class_id'        => $sessionId,
                        'request_id'           => (int)$reqRow['id'],
                        'request_type'         => $reqRow['request_type'],
                        'request_status'       => 'APPROVED',
                        'reviewed_at'          => $reqRow['reviewed_at'],
                        'reviewed_by_name'     => $reqRow['reviewed_by_name'] ?? null,
                        'participation_status' => $partRow ? $partRow['participation_status'] : 'APPROVED_WAITING_JOIN',
                        'can_enter'            => true,
                        'requires_reentry'     => false,
                        'duplicate_prevented'  => true,
                        'classroom'            => self::buildClassroomSummary($session),
                        'csrf_token'           => self::getCsrfToken(),
                    ];
                }

                if ($reqRow['request_status'] === 'REJECTED' && $reqRow['request_type'] === 'INITIAL_ENTRY' && !$partRow) {
                    $db->commit();
                    return [
                        'session_id'           => $sessionId,
                        'live_class_id'        => $sessionId,
                        'request_id'           => (int)$reqRow['id'],
                        'request_type'         => 'INITIAL_ENTRY',
                        'request_status'       => 'REJECTED',
                        'reviewed_at'          => $reqRow['reviewed_at'],
                        'reviewed_by_name'     => $reqRow['reviewed_by_name'] ?? null,
                        'rejection_reason'     => $reqRow['rejection_reason'],
                        'participation_status' => 'REJECTED',
                        'can_enter'            => false,
                        'requires_reentry'     => false,
                        'duplicate_prevented'  => true,
                        'classroom'            => self::buildClassroomSummary($session),
                        'csrf_token'           => self::getCsrfToken(),
                    ];
                }
            }

            // Create new PENDING initial entry request
            $ins = $db->prepare("
                INSERT INTO live_class_entry_requests
                (student_id, live_class_id, request_type, request_status, requested_at, device_type, browser_name, fullscreen_supported)
                VALUES (?, ?, 'INITIAL_ENTRY', 'PENDING', NOW(), ?, ?, ?)
            ");
            $ins->execute([$studentId, $sessionId, $deviceType, $browserName, $fsSupported]);
            $newReqId = (int)$db->lastInsertId();
            $newlyCreated = true;

            $requestRow = [
                'id'           => $newReqId,
                'request_type' => 'INITIAL_ENTRY',
                'request_status' => 'PENDING',
                'requested_at' => date('Y-m-d H:i:s'),
            ];

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if ($newlyCreated) {
            ClassroomService::emitEvent($sessionId, $studentUserId, 'entry_requested', [
                'request_id'      => $requestRow['id'],
                'request_type'    => 'INITIAL_ENTRY',
                'student_id'      => $studentId,
                'student_name'    => $student['name'],
                'register_number' => $student['register_number'],
                'requested_at'    => $requestRow['requested_at'],
            ]);
            self::notifyUserSafely(
                (int)($session['faculty_user_id'] ?? 0),
                "Live Classroom Entry Request: {$student['name']}",
                "{$student['name']} ({$student['register_number']}) requested approval to join {$session['subject_code']} ({$session['presentation_title']}).",
                'high',
                "/edu/faculty/start-classroom.php?session_id={$sessionId}"
            );
        }

        return [
            'session_id'           => $sessionId,
            'live_class_id'        => $sessionId,
            'request_id'           => (int)$requestRow['id'],
            'request_type'         => 'INITIAL_ENTRY',
            'request_status'       => 'PENDING',
            'requested_at'         => $requestRow['requested_at'],
            'participation_status' => 'PENDING_APPROVAL',
            'can_enter'            => false,
            'requires_reentry'     => false,
            'duplicate_prevented'  => false,
            'classroom'            => self::buildClassroomSummary($session),
            'csrf_token'           => self::getCsrfToken(),
        ];
    }

    /**
     * Join or resume an APPROVED live classroom participation period.
     * Strictly enforces prior staff approval in `live_class_entry_requests`.
     */
    public static function joinClassroom(string $codeOrId, int $studentUserId, array $clientMeta = []): array
    {
        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass($codeOrId);

        if (!$session) {
            throw new Exception("Invalid 6-digit classroom PIN or live class not found.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("This live classroom session has already ended.");
        }
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("Access Denied: This live classroom is restricted to Section {$session['section_name']}.");
        }

        $sessionId = (int)$session['id'];
        $studentId = (int)$student['id'];
        $deviceType = self::sanitizeDeviceType($clientMeta['device_type'] ?? 'Desktop');
        $browserName = substr(trim((string)($clientMeta['browser_name'] ?? 'Unknown')), 0, 60);
        $fsSupported = isset($clientMeta['fullscreen_supported']) ? ($clientMeta['fullscreen_supported'] ? 1 : 0) : 1;
        $fsActive = !empty($clientMeta['fullscreen_active']) ? 1 : 0;

        $db->beginTransaction();
        try {
            $existing = self::getLatestParticipation($sessionId, $studentId, true);
            $latestReq = self::getLatestRequest($sessionId, $studentId, null, true);

            if ($existing && $existing['participation_status'] === 'ACTIVE') {
                // Active approved period already running -> update device/connection metadata
                $pUid = $existing['participation_uid'];
                $upd = $db->prepare("
                    UPDATE live_class_participation
                    SET last_activity_time = NOW(),
                        connection_status = 'connected',
                        device_type = ?,
                        browser_name = ?,
                        fullscreen_supported = ?,
                        fullscreen_active = ?
                    WHERE id = ?
                ");
                $upd->execute([$deviceType, $browserName, $fsSupported, $fsActive, $existing['id']]);

                $participationId = (int)$existing['id'];
                $periodNumber = (int)$existing['period_number'];
                $violationCount = (int)$existing['violation_count'];
                $maxLimit = (int)$existing['max_violations_limit'];
                $approvedByName = $existing['approved_by_name'] ?? $session['faculty_name'];
                $approvalTime = $existing['approval_time'];
            } else {
                // Must have an APPROVED request not yet superseded by a blocked/re-entry-required/rejected status
                if ($existing && $existing['participation_status'] === 'REENTRY_APPROVAL_REQUIRED') {
                    $db->rollBack();
                    throw new Exception("Re-entry Approval Required: Classroom access is temporarily paused until staff approves your re-entry request.");
                }
                if ($existing && $existing['participation_status'] === 'BLOCKED') {
                    $db->rollBack();
                    throw new Exception("Access Denied: Your re-entry request was rejected by staff.");
                }

                $hasValidApproval = false;
                if ($latestReq && $latestReq['request_status'] === 'APPROVED') {
                    if (!$existing || empty($existing['ended_at'])) {
                        $hasValidApproval = true;
                    } elseif (strtotime($latestReq['reviewed_at'] ?: $latestReq['requested_at']) >= strtotime($existing['ended_at'])) {
                        $hasValidApproval = true;
                    }
                }

                $prevPeriodNum = $existing ? (int)$existing['period_number'] : 0;
                $withinFreeEntries = ($prevPeriodNum < self::FREE_ENTRY_LIMIT);

                if (!$hasValidApproval && !$withinFreeEntries) {
                    $db->rollBack();
                    if ($latestReq && $latestReq['request_status'] === 'PENDING') {
                        throw new Exception("Waiting for Staff Approval: After 3 entries, your re-entry request is pending instructor approval.");
                    }
                    if ($latestReq && $latestReq['request_status'] === 'REJECTED') {
                        throw new Exception("Access Denied: Your classroom re-entry request was rejected by the instructor.");
                    }
                    throw new Exception("Re-entry Approval Required: After 3 classroom entries or 3 strikes, instructor permission is required to re-enter.");
                }

                $periodNumber = $prevPeriodNum + 1;
                $maxLimit = ($latestReq && $latestReq['request_type'] === 'REENTRY')
                    ? max(1, (int)($session['reentry_max_violations'] ?? self::MAX_VIOLATIONS))
                    : self::MAX_VIOLATIONS;
                $pUid = sprintf('PART-%d-%d-P%d-%s', $sessionId, $studentId, $periodNumber, bin2hex(random_bytes(3)));
                $entryReqId = $hasValidApproval ? (int)$latestReq['id'] : null;
                $approvedById = $hasValidApproval ? ($latestReq['reviewed_by'] ?: null) : null;
                $approvalTs = $hasValidApproval ? ($latestReq['reviewed_at'] ?: date('Y-m-d H:i:s')) : null;
                $approvedByName = $hasValidApproval ? ($latestReq['reviewed_by_name'] ?? $session['faculty_name']) : null;
                $approvalTime = $approvalTs;

                $ins = $db->prepare("
                    INSERT INTO live_class_participation
                    (participation_uid, student_id, live_class_id, entry_request_id, period_number,
                     joined_at, last_activity_time, violation_count, max_violations_limit,
                     participation_status, approved_by, approval_time,
                     device_type, browser_name, fullscreen_supported, fullscreen_active, connection_status)
                    VALUES (?, ?, ?, ?, ?, NOW(), NOW(), 0, ?, 'ACTIVE', ?, ?, ?, ?, ?, ?, 'connected')
                ");
                $ins->execute([
                    $pUid,
                    $studentId,
                    $sessionId,
                    $entryReqId,
                    $periodNumber,
                    $maxLimit,
                    $approvedById,
                    $approvalTs,
                    $deviceType,
                    $browserName,
                    $fsSupported,
                    $fsActive,
                ]);
                $participationId = (int)$db->lastInsertId();
                $violationCount = 0;

                ClassroomService::emitEvent($sessionId, $studentUserId, 'participant_joined', [
                    'student_id'       => $studentId,
                    'participation_id' => $participationId,
                    'period_number'    => $periodNumber,
                    'name'             => $student['name'],
                    'joined_at'        => date('H:i:s'),
                ]);
            }

            self::syncPresentationParticipant(
                $sessionId,
                $studentId,
                $pUid,
                'active',
                'connected',
                'ACTIVE',
                $violationCount,
                null,
                $deviceType,
                $browserName,
                $fsSupported,
                $fsActive,
                false
            );

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $cum = self::getCumulativeExitSummary($sessionId, $studentId);
        $state = ClassroomService::getSessionState($sessionId, $studentUserId, 'Student');
        $state['participation_id'] = $participationId;
        $state['participation_uid'] = $pUid;
        $state['period_number'] = $periodNumber;
        $state['participation_status'] = 'ACTIVE';
        $state['violation_count'] = $violationCount;
        $state['max_violations'] = $maxLimit;
        $state['total_violations_session'] = $cum['total_violations'];
        $state['first_exit_time'] = $cum['first_exit_time'];
        $state['second_exit_time'] = $cum['second_exit_time'];
        $state['third_exit_time'] = $cum['third_exit_time'];
        $state['approved_by_name'] = $approvedByName;
        $state['approval_time'] = $approvalTime;
        $state['program_name'] = $session['program_name'];
        $state['semester_name'] = $session['semester_name'];
        $state['year_name'] = $session['year_name'];
        $state['student_slide_control_enabled'] = (bool)($session['student_slide_control_enabled'] ?? 0);
        $state['reentry_max_violations'] = (int)($session['reentry_max_violations'] ?? 3);
        $state['allow_student_reentry'] = (bool)($session['allow_student_reentry'] ?? 1);
        $state['csrf_token'] = self::getCsrfToken();

        return $state;
    }

    /**
     * Strictly enforce that a student holds an ACTIVE, staff-approved participation period.
     * Prevents direct classroom URL or API bypasses.
     */
    public static function assertStudentCanAccessPresentation(int $sessionId, int $studentUserId): array
    {
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("Access Denied: You are not enrolled in Section {$session['section_name']}.");
        }

        $part = self::getLatestParticipation($sessionId, (int)$student['id']);
        if (!$part) {
            $req = self::getLatestRequest($sessionId, (int)$student['id']);
            if ($req && $req['request_status'] === 'PENDING') {
                throw new Exception("Staff Approval Required: Your entry request is waiting for staff approval.");
            }
            if ($req && $req['request_status'] === 'REJECTED') {
                throw new Exception("Access Denied: Your entry request was rejected by staff.");
            }
            throw new Exception("Staff Approval Required: Please join using the 6-digit PIN and wait for staff approval.");
        }

        if ($part['participation_status'] === 'REENTRY_APPROVAL_REQUIRED') {
            throw new Exception("Re-entry Approval Required: Classroom access is temporarily blocked pending staff re-entry approval.");
        }
        if ($part['participation_status'] === 'BLOCKED') {
            throw new Exception("Access Denied: Your classroom re-entry request was rejected by staff.");
        }
        if ($part['participation_status'] === 'ENDED') {
            throw new Exception("Access Blocked: Your live classroom participation has ended.");
        }

        return $part;
    }

    /**
     * Get live classroom details (with student participation + request status if Student).
     */
    public static function getClassroomDetails(int $sessionId, array $user): array
    {
        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }

        $participation = null;
        $request = null;
        $cum = null;
        if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
            $student = self::getStudentByUserId((int)$user['id']);
            if ((int)$student['section_id'] !== (int)$session['section_id']) {
                throw new Exception("Access Denied: You are not enrolled in Section {$session['section_name']}.");
            }
            $participation = self::getLatestParticipation($sessionId, (int)$student['id']);
            $request = self::getLatestRequest($sessionId, (int)$student['id']);
            $cum = self::getCumulativeExitSummary($sessionId, (int)$student['id']);
        }

        return [
            'session_id'                    => (int)$session['id'],
            'live_class_id'                 => (int)$session['id'],
            'session_code'                  => $session['session_code'],
            'title'                         => $session['presentation_title'],
            'subject_name'                  => $session['subject_name'],
            'subject_code'                  => $session['subject_code'],
            'faculty_name'                  => $session['faculty_name'],
            'program_name'                  => $session['program_name'],
            'semester_name'                 => $session['semester_name'],
            'year_name'                     => $session['year_name'],
            'section_name'                  => $session['section_name'],
            'classroom_name'                => $session['classroom_name'] ?: ($session['room_number'] ?: 'Virtual Room'),
            'status'                        => $session['status'],
            'current_slide'                 => (int)$session['current_slide'],
            'total_slides'                  => (int)$session['total_slides'],
            'student_slide_control_enabled' => (bool)($session['student_slide_control_enabled'] ?? 0),
            'reentry_max_violations'        => (int)($session['reentry_max_violations'] ?? 3),
            'allow_student_reentry'         => (bool)($session['allow_student_reentry'] ?? 1),
            'participation'                 => $participation ? self::formatParticipation($participation, $cum) : null,
            'entry_request'                 => $request ? self::formatRequest($request) : null,
            'csrf_token'                    => self::getCsrfToken(),
        ];
    }

    /**
     * Get student's participation status and latest entry/re-entry request status.
     */
    public static function getParticipationStatus(int $sessionId, int $studentUserId): array
    {
        $student = self::getStudentByUserId($studentUserId);
        $studentId = (int)$student['id'];
        $part = self::getLatestParticipation($sessionId, $studentId);
        $req = self::getLatestRequest($sessionId, $studentId);
        $cum = self::getCumulativeExitSummary($sessionId, $studentId);

        if (!$part) {
            return [
                'joined'                   => false,
                'participation_status'     => $req ? ('REQUEST_' . $req['request_status']) : 'NOT_JOINED',
                'violation_count'          => 0,
                'max_violations'           => self::MAX_VIOLATIONS,
                'total_violations_session' => $cum['total_violations'],
                'first_exit_time'          => $cum['first_exit_time'],
                'second_exit_time'         => $cum['second_exit_time'],
                'third_exit_time'          => $cum['third_exit_time'],
                'exit_reason'              => null,
                'entry_request'            => $req ? self::formatRequest($req) : null,
            ];
        }

        return array_merge([
            'joined'        => true,
            'entry_request' => $req ? self::formatRequest($req) : null,
        ], self::formatParticipation($part, $cum));
    }

    /**
     * Record a browser activity violation with transaction locking, event_id + burst deduplication,
     * server-side 1st/2nd/3rd exit timestamp tracking, staff notifications on strike 2 & 3,
     * and 3rd-strike REENTRY_APPROVAL_REQUIRED pause.
     */
    public static function recordViolation(
        int $sessionId,
        int $studentUserId,
        string $violationType,
        string $eventId,
        array $meta = []
    ): array {
        $violationType = strtoupper(trim($violationType));
        if (!in_array($violationType, self::ALLOWED_VIOLATION_TYPES, true)) {
            throw new Exception("Unsupported violation type: {$violationType}");
        }

        $eventId = trim($eventId);
        if ($eventId === '' || strlen($eventId) > 100) {
            throw new Exception("Valid unique event_id is required.");
        }

        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $studentId = (int)$student['id'];
        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }

        $deviceType = self::sanitizeDeviceType($meta['device_type'] ?? 'Desktop');
        $browserName = substr(trim((string)($meta['browser_name'] ?? 'Unknown')), 0, 60);
        $details = substr(trim((string)($meta['details'] ?? '')), 0, 255);

        $notifyStrikeLevel = 0;
        $newCount = 0;
        $maxLimit = self::MAX_VIOLATIONS;
        $pausedForReentry = false;

        $db->beginTransaction();
        try {
            $part = self::getLatestParticipation($sessionId, $studentId, true);
            if (!$part) {
                $db->rollBack();
                throw new Exception("Active classroom participation record not found.");
            }

            if (!empty($meta['participation_id']) && (int)$meta['participation_id'] !== (int)$part['id']) {
                $db->rollBack();
                throw new Exception("Participation ownership verification failed.");
            }

            $participationId = (int)$part['id'];
            $currentCount = (int)$part['violation_count'];
            $maxLimit = max(1, (int)($part['max_violations_limit'] ?? self::MAX_VIOLATIONS));

            // 1. Already paused/blocked/ended
            if (in_array($part['participation_status'], ['REENTRY_APPROVAL_REQUIRED', 'BLOCKED', 'ENDED'], true) || $session['status'] === 'ended') {
                $db->commit();
                $cum = self::getCumulativeExitSummary($sessionId, $studentId);
                return [
                    'recorded'                 => false,
                    'deduplicated'             => true,
                    'already_ended'            => true,
                    'participation_id'         => $participationId,
                    'participation_uid'        => $part['participation_uid'],
                    'period_number'            => (int)$part['period_number'],
                    'violation_count'          => $currentCount,
                    'max_violations'           => $maxLimit,
                    'total_violations_session' => $cum['total_violations'],
                    'first_exit_time'          => $part['first_exit_time'] ?: $cum['first_exit_time'],
                    'second_exit_time'         => $part['second_exit_time'] ?: $cum['second_exit_time'],
                    'third_exit_time'          => $part['third_exit_time'] ?: $cum['third_exit_time'],
                    'participation_status'     => $part['participation_status'],
                    'exit_reason'              => $part['exit_reason'],
                    'requires_reentry'         => ($part['participation_status'] === 'REENTRY_APPROVAL_REQUIRED'),
                    'terminated'               => ($part['participation_status'] !== 'ACTIVE'),
                    'warning_message'          => self::getWarningMessage($currentCount, $maxLimit),
                ];
            }

            // 2. Deduplicate by unique event_id
            $evStmt = $db->prepare("SELECT * FROM live_class_violations WHERE event_id = ? LIMIT 1");
            $evStmt->execute([$eventId]);
            if ($evStmt->fetch(PDO::FETCH_ASSOC)) {
                $db->commit();
                return [
                    'recorded'             => false,
                    'deduplicated'         => true,
                    'dedup_reason'         => 'event_id',
                    'participation_id'     => $participationId,
                    'participation_uid'    => $part['participation_uid'],
                    'period_number'        => (int)$part['period_number'],
                    'violation_count'      => $currentCount,
                    'max_violations'       => $maxLimit,
                    'participation_status' => $part['participation_status'],
                    'exit_reason'          => $part['exit_reason'],
                    'requires_reentry'     => false,
                    'terminated'           => false,
                    'warning_message'      => self::getWarningMessage($currentCount, $maxLimit),
                ];
            }

            // 3. Server-side burst deduplication (e.g. blur + visibilitychange + fullscreenchange from same action)
            $burstStmt = $db->prepare("
                SELECT id, violation_type, violation_time
                FROM live_class_violations
                WHERE participation_id = ?
                  AND violation_time >= DATE_SUB(NOW(), INTERVAL " . self::DEDUP_WINDOW_SECONDS . " SECOND)
                ORDER BY id DESC LIMIT 1
            ");
            $burstStmt->execute([$participationId]);
            if ($burstStmt->fetch(PDO::FETCH_ASSOC)) {
                $db->commit();
                return [
                    'recorded'             => false,
                    'deduplicated'         => true,
                    'dedup_reason'         => 'action_burst_window',
                    'participation_id'     => $participationId,
                    'participation_uid'    => $part['participation_uid'],
                    'period_number'        => (int)$part['period_number'],
                    'violation_count'      => $currentCount,
                    'max_violations'       => $maxLimit,
                    'participation_status' => $part['participation_status'],
                    'exit_reason'          => $part['exit_reason'],
                    'requires_reentry'     => false,
                    'terminated'           => false,
                    'warning_message'      => self::getWarningMessage($currentCount, $maxLimit),
                ];
            }

            // 4. Ceiling guard
            if ($currentCount >= $maxLimit) {
                $db->prepare("
                    UPDATE live_class_participation
                    SET participation_status = 'REENTRY_APPROVAL_REQUIRED',
                        exit_reason = COALESCE(exit_reason, 'REENTRY_APPROVAL_REQUIRED'),
                        ended_at = COALESCE(ended_at, NOW()),
                        last_activity_time = NOW(),
                        connection_status = 'disconnected',
                        fullscreen_active = 0
                    WHERE id = ?
                ")->execute([$participationId]);
                $db->commit();
                return [
                    'recorded'             => false,
                    'deduplicated'         => true,
                    'participation_id'     => $participationId,
                    'participation_uid'    => $part['participation_uid'],
                    'period_number'        => (int)$part['period_number'],
                    'violation_count'      => $currentCount,
                    'max_violations'       => $maxLimit,
                    'participation_status' => 'REENTRY_APPROVAL_REQUIRED',
                    'exit_reason'          => 'REENTRY_APPROVAL_REQUIRED',
                    'requires_reentry'     => true,
                    'terminated'           => true,
                    'warning_message'      => self::getWarningMessage($maxLimit, $maxLimit),
                ];
            }

            // 5. Record authoritative strike + server timestamp
            $nowTs = date('Y-m-d H:i:s');
            $newCount = $currentCount + 1;
            $ins = $db->prepare("
                INSERT INTO live_class_violations
                (participation_id, student_id, live_class_id, violation_type, violation_count, event_id,
                 exit_time, device_type, browser_name, details, violation_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $participationId,
                $studentId,
                $sessionId,
                $violationType,
                $newCount,
                $eventId,
                $nowTs,
                $deviceType,
                $browserName,
                $details ?: null,
                $nowTs,
            ]);
            $violationId = (int)$db->lastInsertId();

            $firstExit = $part['first_exit_time'] ?: ($newCount === 1 ? $nowTs : null);
            $secondExit = $part['second_exit_time'] ?: ($newCount === 2 ? $nowTs : null);
            $thirdExit = $part['third_exit_time'] ?: ($newCount >= 3 ? $nowTs : null);
            $newTotalExits = (int)$part['total_exit_count'] + 1;

            $pausedForReentry = ($newCount >= $maxLimit);

            if ($pausedForReentry) {
                $upd = $db->prepare("
                    UPDATE live_class_participation
                    SET violation_count = ?,
                        total_exit_count = ?,
                        first_exit_time = ?,
                        second_exit_time = ?,
                        third_exit_time = ?,
                        last_activity_time = ?,
                        participation_status = 'REENTRY_APPROVAL_REQUIRED',
                        exit_reason = 'REENTRY_APPROVAL_REQUIRED',
                        ended_at = ?,
                        connection_status = 'disconnected',
                        fullscreen_active = 0,
                        device_type = ?,
                        browser_name = ?
                    WHERE id = ?
                ");
                $upd->execute([
                    $newCount,
                    $newTotalExits,
                    $firstExit,
                    $secondExit,
                    $thirdExit,
                    $nowTs,
                    $nowTs,
                    $deviceType,
                    $browserName,
                    $participationId,
                ]);

                self::syncPresentationParticipant(
                    $sessionId,
                    $studentId,
                    $part['participation_uid'],
                    'left',
                    'disconnected',
                    'ENDED',
                    $newCount,
                    'REENTRY_APPROVAL_REQUIRED',
                    $deviceType,
                    $browserName,
                    (int)$part['fullscreen_supported'],
                    0,
                    true
                );

                ClassroomService::emitEvent($sessionId, $studentUserId, 'participant_reentry_required', [
                    'student_id'       => $studentId,
                    'student_name'     => $student['name'],
                    'register_number'  => $student['register_number'],
                    'participation_id' => $participationId,
                    'violation_count'  => $newCount,
                    'max_violations'   => $maxLimit,
                    'violation_type'   => $violationType,
                    'exit_time'        => $nowTs,
                    'exit_reason'      => 'REENTRY_APPROVAL_REQUIRED',
                ]);
                $notifyStrikeLevel = 3;
            } else {
                $upd = $db->prepare("
                    UPDATE live_class_participation
                    SET violation_count = ?,
                        total_exit_count = ?,
                        first_exit_time = ?,
                        second_exit_time = ?,
                        third_exit_time = ?,
                        last_activity_time = ?,
                        fullscreen_active = ?,
                        device_type = ?,
                        browser_name = ?
                    WHERE id = ?
                ");
                $fsNow = ($violationType === 'FULLSCREEN_EXIT') ? 0 : (int)$part['fullscreen_active'];
                $upd->execute([
                    $newCount,
                    $newTotalExits,
                    $firstExit,
                    $secondExit,
                    $thirdExit,
                    $nowTs,
                    $fsNow,
                    $deviceType,
                    $browserName,
                    $participationId,
                ]);

                self::syncPresentationParticipant(
                    $sessionId,
                    $studentId,
                    $part['participation_uid'],
                    'active',
                    'connected',
                    'ACTIVE',
                    $newCount,
                    null,
                    $deviceType,
                    $browserName,
                    (int)$part['fullscreen_supported'],
                    $fsNow,
                    false
                );

                ClassroomService::emitEvent($sessionId, $studentUserId, 'participant_violation', [
                    'student_id'       => $studentId,
                    'student_name'     => $student['name'],
                    'participation_id' => $participationId,
                    'violation_count'  => $newCount,
                    'max_violations'   => $maxLimit,
                    'violation_type'   => $violationType,
                    'exit_time'        => $nowTs,
                ]);

                if ($newCount >= 2 || ($maxLimit > 1 && $newCount === $maxLimit - 1)) {
                    $notifyStrikeLevel = 2;
                }
            }

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Notify assigned staff member on Strike 2 and Strike 3
        $staffUserId = (int)($session['faculty_user_id'] ?? 0);
        if ($notifyStrikeLevel === 2) {
            self::notifyUserSafely(
                $staffUserId,
                "Warning 2/{$maxLimit} Alert: {$student['name']}",
                "{$student['name']} ({$student['register_number']}) recorded violation {$newCount}/{$maxLimit} ({$violationType}) in {$session['subject_code']}.",
                'high',
                "/edu/faculty/dashboard.php"
            );
        } elseif ($notifyStrikeLevel === 3) {
            self::notifyUserSafely(
                $staffUserId,
                "Re-entry Required ({$newCount}/{$maxLimit}): {$student['name']}",
                "{$student['name']} ({$student['register_number']}) reached {$newCount}/{$maxLimit} violations ({$violationType}) in {$session['subject_code']}. Classroom access is paused pending your re-entry approval.",
                'urgent',
                "/edu/faculty/dashboard.php"
            );
        }

        $cum = self::getCumulativeExitSummary($sessionId, $studentId);

        return [
            'recorded'                 => true,
            'deduplicated'             => false,
            'violation_id'             => $violationId,
            'violation_type'           => $violationType,
            'event_id'                 => $eventId,
            'participation_id'         => $participationId,
            'participation_uid'        => $part['participation_uid'],
            'period_number'            => (int)$part['period_number'],
            'violation_count'          => $newCount,
            'max_violations'           => $maxLimit,
            'total_violations_session' => $cum['total_violations'],
            'first_exit_time'          => $firstExit,
            'second_exit_time'         => $secondExit,
            'third_exit_time'          => $thirdExit,
            'last_exit_time'           => $nowTs,
            'total_exit_count'         => $newTotalExits,
            'participation_status'     => $pausedForReentry ? 'REENTRY_APPROVAL_REQUIRED' : 'ACTIVE',
            'exit_reason'              => $pausedForReentry ? 'REENTRY_APPROVAL_REQUIRED' : null,
            'requires_reentry'         => $pausedForReentry,
            'terminated'               => $pausedForReentry,
            'warning_message'          => self::getWarningMessage($newCount, $maxLimit),
        ];
    }

    /**
     * Authoritative warning messages for 1st, 2nd, and 3rd strikes.
     */
    public static function getWarningMessage(int $count, int $maxLimit = self::MAX_VIOLATIONS): string
    {
        if ($maxLimit > 1 && $count <= 1) {
            return "Warning 1/{$maxLimit}: You have left the live classroom or exited fullscreen. Please return to the classroom immediately.";
        }
        if ($count < $maxLimit) {
            return "Warning {$count}/{$maxLimit}: This is your final warning. One more violation will pause your live classroom access and require staff re-entry approval.";
        }
        return "Warning {$maxLimit}/{$maxLimit}: Maximum violations reached. Classroom access is temporarily blocked until your instructor approves re-entry.";
    }

    /**
     * Student submits a Re-entry Request after hitting maximum violations.
     * Prevents duplicate pending requests and notifies the responsible staff member.
     */
    public static function requestReentry(int $sessionId, int $studentUserId, array $clientMeta = []): array
    {
        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass((string)$sessionId);

        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("This live classroom session has already ended.");
        }
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("Access Denied: You are not enrolled in Section {$session['section_name']}.");
        }
        if (empty($session['allow_student_reentry'])) {
            throw new Exception("Re-entry requests are disabled by the instructor for this classroom session.");
        }

        $studentId = (int)$student['id'];
        $deviceType = self::sanitizeDeviceType($clientMeta['device_type'] ?? 'Desktop');
        $browserName = substr(trim((string)($clientMeta['browser_name'] ?? 'Unknown')), 0, 60);
        $fsSupported = isset($clientMeta['fullscreen_supported']) ? ($clientMeta['fullscreen_supported'] ? 1 : 0) : 1;

        $newlyCreated = false;
        $requestId = 0;
        $requestedAt = date('Y-m-d H:i:s');

        $db->beginTransaction();
        try {
            $part = self::getLatestParticipation($sessionId, $studentId, true);
            if (!$part) {
                $db->rollBack();
                throw new Exception("No prior participation record found for re-entry.");
            }
            if ($part['participation_status'] === 'ACTIVE') {
                $db->commit();
                return [
                    'request_status'       => 'APPROVED',
                    'participation_status' => 'ACTIVE',
                    'can_enter'            => true,
                    'duplicate_prevented'  => true,
                ];
            }
            if ($part['participation_status'] === 'BLOCKED') {
                $db->rollBack();
                throw new Exception("Your re-entry request was previously rejected by the instructor.");
            }
            $canRequestReentry = ($part['participation_status'] === 'REENTRY_APPROVAL_REQUIRED')
                || ($part['participation_status'] === 'ENDED' && (int)$part['period_number'] >= self::FREE_ENTRY_LIMIT);
            if (!$canRequestReentry) {
                $db->rollBack();
                throw new Exception("Re-entry request is only required after 3 classroom entries or reaching maximum violations.");
            }

            $existingReq = self::getLatestRequest($sessionId, $studentId, 'REENTRY', true);
            if ($existingReq && $existingReq['request_status'] === 'PENDING' && strtotime($existingReq['requested_at']) >= strtotime($part['joined_at'])) {
                $requestId = (int)$existingReq['id'];
                $requestedAt = $existingReq['requested_at'];
                $db->commit();
                return array_merge(self::getStudentRequestStatus($sessionId, $studentUserId), [
                    'request_id'          => $requestId,
                    'request_type'        => 'REENTRY',
                    'request_status'      => 'PENDING',
                    'requested_at'        => $requestedAt,
                    'duplicate_prevented' => true,
                ]);
            }

            $ins = $db->prepare("
                INSERT INTO live_class_entry_requests
                (student_id, live_class_id, request_type, request_status, requested_at, device_type, browser_name, fullscreen_supported)
                VALUES (?, ?, 'REENTRY', 'PENDING', ?, ?, ?, ?)
            ");
            $ins->execute([$studentId, $sessionId, $requestedAt, $deviceType, $browserName, $fsSupported]);
            $requestId = (int)$db->lastInsertId();
            $newlyCreated = true;

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if ($newlyCreated) {
            ClassroomService::emitEvent($sessionId, $studentUserId, 'reentry_requested', [
                'request_id'      => $requestId,
                'request_type'    => 'REENTRY',
                'student_id'      => $studentId,
                'student_name'    => $student['name'],
                'register_number' => $student['register_number'],
                'requested_at'    => $requestedAt,
            ]);
            self::notifyUserSafely(
                (int)($session['faculty_user_id'] ?? 0),
                "Re-entry Request: {$student['name']}",
                "{$student['name']} ({$student['register_number']}) requested re-entry permission in {$session['subject_code']} ({$session['presentation_title']}).",
                'urgent',
                "/edu/faculty/dashboard.php"
            );
        }

        return array_merge(self::getStudentRequestStatus($sessionId, $studentUserId), [
            'request_id'          => $requestId,
            'request_type'        => 'REENTRY',
            'request_status'      => 'PENDING',
            'requested_at'        => $requestedAt,
            'duplicate_prevented' => false,
        ]);
    }

    /**
     * Get comprehensive status payload for student entry/waiting/re-entry screens.
     */
    public static function getStudentRequestStatus(int $sessionId, int $studentUserId): array
    {
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            throw new Exception("Access Denied: You are not enrolled in Section {$session['section_name']}.");
        }

        $studentId = (int)$student['id'];
        $part = self::getLatestParticipation($sessionId, $studentId);
        $req = self::getLatestRequest($sessionId, $studentId);
        $cum = self::getCumulativeExitSummary($sessionId, $studentId);

        $canEnter = false;
        if ($part && $part['participation_status'] === 'ACTIVE') {
            $canEnter = true;
        } elseif (!$part && $req && $req['request_status'] === 'APPROVED') {
            $canEnter = true;
        } elseif ($part && $part['participation_status'] === 'ENDED' && $req && $req['request_status'] === 'APPROVED' && strtotime($req['reviewed_at'] ?: $req['requested_at']) >= strtotime($part['ended_at'] ?: '1970-01-01')) {
            $canEnter = true;
        }

        $periodNum = $part ? (int)$part['period_number'] : 0;
        $needsReentry = $part && (
            $part['participation_status'] === 'REENTRY_APPROVAL_REQUIRED'
            || ($part['participation_status'] === 'ENDED' && $periodNum >= self::FREE_ENTRY_LIMIT)
        );
        if ($part && $part['participation_status'] === 'ACTIVE') {
            $needsReentry = false;
        }

        return [
            'session_id'               => $sessionId,
            'live_class_id'            => $sessionId,
            'session_status'           => $session['status'],
            'classroom'                => self::buildClassroomSummary($session),
            'request_id'               => $req ? (int)$req['id'] : null,
            'request_type'             => $req ? $req['request_type'] : null,
            'request_status'           => $req ? $req['request_status'] : 'NOT_REQUESTED',
            'requested_at'             => $req['requested_at'] ?? null,
            'reviewed_at'              => $req['reviewed_at'] ?? null,
            'reviewed_by_name'         => $req['reviewed_by_name'] ?? null,
            'rejection_reason'         => $req['rejection_reason'] ?? null,
            'participation_id'         => $part ? (int)$part['id'] : null,
            'period_number'            => $periodNum,
            'free_entry_limit'         => self::FREE_ENTRY_LIMIT,
            'participation_status'     => $part ? $part['participation_status'] : 'NOT_JOINED',
            'violation_count'          => $part ? (int)$part['violation_count'] : 0,
            'max_violations'           => $part ? (int)$part['max_violations_limit'] : self::MAX_VIOLATIONS,
            'total_violations_session' => $cum['total_violations'],
            'first_exit_time'          => $part['first_exit_time'] ?? $cum['first_exit_time'],
            'second_exit_time'         => $part['second_exit_time'] ?? $cum['second_exit_time'],
            'third_exit_time'          => $part['third_exit_time'] ?? $cum['third_exit_time'],
            'last_exit_time'           => $cum['last_exit_time'],
            'exit_history'             => $cum['violations'],
            'allow_student_reentry'    => (bool)($session['allow_student_reentry'] ?? 1),
            'can_enter'                => $canEnter && $session['status'] !== 'ended',
            'requires_reentry'         => $needsReentry,
            'csrf_token'               => self::getCsrfToken(),
        ];
    }

    /**
     * Staff Approve or Reject an Entry or Re-entry Request.
     * Transactionally records reviewer, updates status, preserves all violation history,
     * and creates a NEW participation period on approval (especially on REENTRY).
     */
    public static function reviewEntryRequest(int $requestId, array $staffUser, string $decision, ?string $reason = null): array
    {
        $decision = strtoupper(trim($decision));
        if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            throw new Exception("Invalid review decision. Must be APPROVED or REJECTED.");
        }

        $db = getDBConnection();
        $stmt = $db->prepare("SELECT * FROM live_class_entry_requests WHERE id = ? LIMIT 1");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            throw new Exception("Entry or re-entry request not found.");
        }

        $sessionId = (int)$req['live_class_id'];
        $studentId = (int)$req['student_id'];
        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }

        if (!self::canApproveClassroomRequests($session, $staffUser)) {
            throw new Exception("Forbidden: Only the assigned classroom instructor or Admin can approve or reject student requests.");
        }

        $staffUserId = (int)$staffUser['id'];
        $cleanReason = $reason ? substr(trim($reason), 0, 255) : null;
        $nowTs = date('Y-m-d H:i:s');

        $stuStmt = $db->prepare("SELECT id, user_id, name, register_number FROM students WHERE id = ?");
        $stuStmt->execute([$studentId]);
        $student = $stuStmt->fetch(PDO::FETCH_ASSOC);

        $newPartId = null;
        $newPeriodNum = 1;

        $db->beginTransaction();
        try {
            $lockStmt = $db->prepare("SELECT * FROM live_class_entry_requests WHERE id = ? FOR UPDATE");
            $lockStmt->execute([$requestId]);
            $lockedReq = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedReq) {
                $db->rollBack();
                throw new Exception("Entry or re-entry request not found.");
            }

            if ($lockedReq['request_status'] === $decision) {
                $existingPeriod = $db->prepare("SELECT id, period_number FROM live_class_participation WHERE entry_request_id = ? LIMIT 1");
                $existingPeriod->execute([$requestId]);
                $ep = $existingPeriod->fetch(PDO::FETCH_ASSOC);
                $db->commit();
                return [
                    'request_id'       => $requestId,
                    'request_type'     => $lockedReq['request_type'],
                    'request_status'   => $decision,
                    'reviewed_by'      => (int)$lockedReq['reviewed_by'],
                    'reviewed_at'      => $lockedReq['reviewed_at'],
                    'participation_id' => $ep ? (int)$ep['id'] : null,
                    'period_number'    => $ep ? (int)$ep['period_number'] : null,
                    'already_reviewed' => true,
                ];
            }

            if ($lockedReq['request_status'] !== 'PENDING') {
                $db->rollBack();
                throw new Exception("This request has already been {$lockedReq['request_status']}.");
            }

            $updReq = $db->prepare("
                UPDATE live_class_entry_requests
                SET request_status = ?, reviewed_by = ?, reviewed_at = ?, rejection_reason = ?
                WHERE id = ?
            ");
            $updReq->execute([
                $decision,
                $staffUserId,
                $nowTs,
                ($decision === 'REJECTED' ? $cleanReason : null),
                $requestId,
            ]);

            $prevPart = self::getLatestParticipation($sessionId, $studentId, true);

            if ($decision === 'APPROVED') {
                // Prevent creating duplicate participation period for same request
                $chkPeriod = $db->prepare("SELECT * FROM live_class_participation WHERE entry_request_id = ? LIMIT 1");
                $chkPeriod->execute([$requestId]);
                $alreadyPart = $chkPeriod->fetch(PDO::FETCH_ASSOC);

                if ($alreadyPart) {
                    $newPartId = (int)$alreadyPart['id'];
                    $newPeriodNum = (int)$alreadyPart['period_number'];
                } elseif ($prevPart && $prevPart['participation_status'] === 'ACTIVE') {
                    $newPartId = (int)$prevPart['id'];
                    $newPeriodNum = (int)$prevPart['period_number'];
                } else {
                    // Start a NEW participation period preserving ALL previous periods & violations!
                    $newPeriodNum = $prevPart ? ((int)$prevPart['period_number'] + 1) : 1;
                    $maxLimit = ($lockedReq['request_type'] === 'REENTRY')
                        ? max(1, (int)($session['reentry_max_violations'] ?? self::MAX_VIOLATIONS))
                        : self::MAX_VIOLATIONS;
                    $pUid = sprintf('PART-%d-%d-P%d-%s', $sessionId, $studentId, $newPeriodNum, bin2hex(random_bytes(3)));
                    $deviceType = self::sanitizeDeviceType($lockedReq['device_type'] ?? ($prevPart['device_type'] ?? 'Desktop'));
                    $browserName = substr(trim((string)($lockedReq['browser_name'] ?? ($prevPart['browser_name'] ?? 'Unknown'))), 0, 60);
                    $fsSupported = (int)($lockedReq['fullscreen_supported'] ?? ($prevPart['fullscreen_supported'] ?? 1));

                    $insPart = $db->prepare("
                        INSERT INTO live_class_participation
                        (participation_uid, student_id, live_class_id, entry_request_id, period_number,
                         joined_at, last_activity_time, violation_count, max_violations_limit,
                         participation_status, approved_by, approval_time,
                         device_type, browser_name, fullscreen_supported, fullscreen_active, connection_status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 'ACTIVE', ?, ?, ?, ?, ?, 0, 'connected')
                    ");
                    $insPart->execute([
                        $pUid,
                        $studentId,
                        $sessionId,
                        $requestId,
                        $newPeriodNum,
                        $nowTs,
                        $nowTs,
                        $maxLimit,
                        $staffUserId,
                        $nowTs,
                        $deviceType,
                        $browserName,
                        $fsSupported,
                    ]);
                    $newPartId = (int)$db->lastInsertId();

                    self::syncPresentationParticipant(
                        $sessionId,
                        $studentId,
                        $pUid,
                        'active',
                        'connected',
                        'ACTIVE',
                        0,
                        null,
                        $deviceType,
                        $browserName,
                        $fsSupported,
                        0,
                        false
                    );
                }

                ClassroomService::emitEvent($sessionId, $staffUserId, 'entry_request_approved', [
                    'request_id'       => $requestId,
                    'request_type'     => $lockedReq['request_type'],
                    'student_id'       => $studentId,
                    'participation_id' => $newPartId,
                    'period_number'    => $newPeriodNum,
                    'approved_by'      => $staffUserId,
                    'approval_time'    => $nowTs,
                ]);
            } else {
                // REJECTED
                if ($lockedReq['request_type'] === 'REENTRY' && $prevPart && in_array($prevPart['participation_status'], ['REENTRY_APPROVAL_REQUIRED', 'ENDED'], true)) {
                    $db->prepare("
                        UPDATE live_class_participation
                        SET participation_status = 'BLOCKED',
                            exit_reason = 'REENTRY_REJECTED',
                            last_activity_time = ?
                        WHERE id = ?
                    ")->execute([$nowTs, $prevPart['id']]);
                }

                ClassroomService::emitEvent($sessionId, $staffUserId, 'entry_request_rejected', [
                    'request_id'       => $requestId,
                    'request_type'     => $lockedReq['request_type'],
                    'student_id'       => $studentId,
                    'rejection_reason' => $cleanReason,
                    'reviewed_by'      => $staffUserId,
                    'reviewed_at'      => $nowTs,
                ]);
            }

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if ($student) {
            $stuUserId = (int)$student['user_id'];
            if ($decision === 'APPROVED') {
                $kind = ($req['request_type'] === 'REENTRY') ? 'Re-entry Approved' : 'Classroom Entry Approved';
                self::notifyUserSafely(
                    $stuUserId,
                    "{$kind}: {$session['subject_code']}",
                    "Your instructor approved your request for {$session['presentation_title']}. You may enter the live classroom now.",
                    'high',
                    "/edu/student/classroom.php?session_id={$sessionId}"
                );
            } else {
                $kind = ($req['request_type'] === 'REENTRY') ? 'Re-entry Rejected' : 'Classroom Entry Rejected';
                self::notifyUserSafely(
                    $stuUserId,
                    "{$kind}: {$session['subject_code']}",
                    "Your instructor did not approve entry to {$session['presentation_title']}." . ($cleanReason ? " Reason: {$cleanReason}" : ""),
                    'urgent',
                    "/edu/student/join-classroom.php"
                );
            }
        }

        return [
            'request_id'       => $requestId,
            'request_type'     => $req['request_type'],
            'request_status'   => $decision,
            'reviewed_by'      => $staffUserId,
            'reviewed_at'      => $nowTs,
            'rejection_reason' => ($decision === 'REJECTED' ? $cleanReason : null),
            'participation_id' => $newPartId,
            'period_number'    => $newPartId ? $newPeriodNum : null,
            'session_id'       => $sessionId,
            'student_id'       => $studentId,
            'already_reviewed' => false,
        ];
    }

    /**
     * Configure post-reentry violation policy for a live classroom session (assigned staff or Admin only).
     */
    public static function updateSessionReentryPolicy(int $sessionId, array $staffUser, int $reentryMaxViolations, bool $allowReentry): array
    {
        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }
        if (!self::canApproveClassroomRequests($session, $staffUser)) {
            throw new Exception("Forbidden: Only the assigned classroom instructor or Admin can change re-entry policy.");
        }

        $limit = max(1, min(5, $reentryMaxViolations));
        $allow = $allowReentry ? 1 : 0;

        $db = getDBConnection();
        $db->prepare("
            UPDATE presentation_sessions
            SET reentry_max_violations = ?, allow_student_reentry = ?
            WHERE id = ?
        ")->execute([$limit, $allow, $sessionId]);

        return [
            'session_id'             => $sessionId,
            'reentry_max_violations' => $limit,
            'allow_student_reentry'  => (bool)$allow,
        ];
    }

    /**
     * Get student's authoritative violation count and read-only history across this live classroom.
     */
    public static function getStudentViolations(int $sessionId, int $studentUserId): array
    {
        $student = self::getStudentByUserId($studentUserId);
        $studentId = (int)$student['id'];
        $part = self::getLatestParticipation($sessionId, $studentId);
        $cum = self::getCumulativeExitSummary($sessionId, $studentId);

        if (!$part) {
            return [
                'violation_count'          => 0,
                'max_violations'           => self::MAX_VIOLATIONS,
                'total_violations_session' => $cum['total_violations'],
                'participation_status'     => 'NOT_JOINED',
                'exit_reason'              => null,
                'first_exit_time'          => $cum['first_exit_time'],
                'second_exit_time'         => $cum['second_exit_time'],
                'third_exit_time'          => $cum['third_exit_time'],
                'violations'               => $cum['violations'],
            ];
        }

        return [
            'participation_id'         => (int)$part['id'],
            'participation_uid'        => $part['participation_uid'],
            'period_number'            => (int)$part['period_number'],
            'violation_count'          => (int)$part['violation_count'],
            'max_violations'           => (int)$part['max_violations_limit'],
            'total_violations_session' => $cum['total_violations'],
            'participation_status'     => $part['participation_status'],
            'exit_reason'              => $part['exit_reason'],
            'first_exit_time'          => $part['first_exit_time'] ?: $cum['first_exit_time'],
            'second_exit_time'         => $part['second_exit_time'] ?: $cum['second_exit_time'],
            'third_exit_time'          => $part['third_exit_time'] ?: $cum['third_exit_time'],
            'violations'               => $cum['violations'],
        ];
    }

    /**
     * Restore student classroom session after refresh or temporary disconnection.
     * Enforces that latest participation is still ACTIVE.
     */
    public static function restoreSession(int $sessionId, int $studentUserId, array $clientMeta = []): array
    {
        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass((string)$sessionId);

        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }

        $studentId = (int)$student['id'];
        $part = self::getLatestParticipation($sessionId, $studentId);
        if (!$part) {
            throw new Exception("Staff approval required. Please join using the 6-digit PIN.");
        }
        if ($part['participation_status'] === 'REENTRY_APPROVAL_REQUIRED') {
            throw new Exception("Re-entry Approval Required: Classroom access is paused pending instructor re-entry approval.");
        }
        if ($part['participation_status'] === 'BLOCKED') {
            throw new Exception("Access Denied: Your classroom re-entry request was rejected by staff.");
        }
        if ($part['participation_status'] === 'ENDED') {
            throw new Exception("Participation Ended: Your live classroom session has already ended.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("This live classroom session has ended.");
        }

        $deviceType = self::sanitizeDeviceType($clientMeta['device_type'] ?? ($part['device_type'] ?: 'Desktop'));
        $browserName = substr(trim((string)($clientMeta['browser_name'] ?? ($part['browser_name'] ?: 'Unknown'))), 0, 60);
        $fsSupported = isset($clientMeta['fullscreen_supported']) ? ($clientMeta['fullscreen_supported'] ? 1 : 0) : (int)$part['fullscreen_supported'];

        $db->prepare("
            UPDATE live_class_participation
            SET last_activity_time = NOW(),
                connection_status = 'connected',
                device_type = ?,
                browser_name = ?,
                fullscreen_supported = ?
            WHERE id = ?
        ")->execute([$deviceType, $browserName, $fsSupported, $part['id']]);

        self::syncPresentationParticipant(
            $sessionId,
            $studentId,
            $part['participation_uid'],
            'active',
            'connected',
            'ACTIVE',
            (int)$part['violation_count'],
            null,
            $deviceType,
            $browserName,
            $fsSupported,
            (int)$part['fullscreen_active'],
            false
        );

        $cum = self::getCumulativeExitSummary($sessionId, $studentId);
        $state = ClassroomService::getSessionState($sessionId, $studentUserId, 'Student');
        $state['restored'] = true;
        $state['participation_id'] = (int)$part['id'];
        $state['participation_uid'] = $part['participation_uid'];
        $state['period_number'] = (int)$part['period_number'];
        $state['participation_status'] = $part['participation_status'];
        $state['violation_count'] = (int)$part['violation_count'];
        $state['max_violations'] = (int)$part['max_violations_limit'];
        $state['total_violations_session'] = $cum['total_violations'];
        $state['first_exit_time'] = $part['first_exit_time'] ?: $cum['first_exit_time'];
        $state['second_exit_time'] = $part['second_exit_time'] ?: $cum['second_exit_time'];
        $state['third_exit_time'] = $part['third_exit_time'] ?: $cum['third_exit_time'];
        $state['program_name'] = $session['program_name'];
        $state['semester_name'] = $session['semester_name'];
        $state['year_name'] = $session['year_name'];
        $state['student_slide_control_enabled'] = (bool)($session['student_slide_control_enabled'] ?? 0);
        $state['csrf_token'] = self::getCsrfToken();

        return $state;
    }

    /**
     * End student participation cleanly (voluntary exit) while preserving violation history.
     */
    public static function endParticipation(int $sessionId, int $studentUserId, string $reason = 'USER_EXIT'): array
    {
        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $studentId = (int)$student['id'];

        $db->beginTransaction();
        try {
            $part = self::getLatestParticipation($sessionId, $studentId, true);
            if (!$part) {
                $db->commit();
                return ['ended' => false, 'participation_status' => 'NOT_JOINED'];
            }

            if ($part['participation_status'] === 'ACTIVE') {
                $db->prepare("
                    UPDATE live_class_participation
                    SET participation_status = 'ENDED',
                        exit_reason = ?,
                        ended_at = NOW(),
                        last_activity_time = NOW(),
                        connection_status = 'disconnected',
                        fullscreen_active = 0
                    WHERE id = ?
                ")->execute([$reason, $part['id']]);

                self::syncPresentationParticipant(
                    $sessionId,
                    $studentId,
                    $part['participation_uid'],
                    'left',
                    'disconnected',
                    'ENDED',
                    (int)$part['violation_count'],
                    $reason,
                    $part['device_type'] ?: 'Desktop',
                    $part['browser_name'] ?: 'Unknown',
                    (int)$part['fullscreen_supported'],
                    0,
                    true
                );

                ClassroomService::emitEvent($sessionId, $studentUserId, 'participant_left', [
                    'student_id'  => $studentId,
                    'exit_reason' => $reason,
                ]);
            }

            $db->commit();

            return [
                'ended'                => true,
                'participation_id'     => (int)$part['id'],
                'participation_uid'    => $part['participation_uid'],
                'participation_status' => ($part['participation_status'] === 'ACTIVE') ? 'ENDED' : $part['participation_status'],
                'exit_reason'          => ($part['participation_status'] === 'ACTIVE') ? $reason : ($part['exit_reason'] ?: $reason),
                'violation_count'      => (int)$part['violation_count'],
            ];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Get presentation metadata & file path (gated by ACTIVE participation for students).
     */
    public static function getPresentationInfo(int $sessionId, array $user): array
    {
        if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
            self::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
        }

        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }

        return [
            'session_id'                    => (int)$session['id'],
            'presentation_id'               => (int)$session['presentation_id'],
            'title'                         => $session['presentation_title'],
            'file_name'                     => $session['file_name'],
            'file_path'                     => $session['file_path'],
            'file_type'                     => $session['file_type'],
            'current_slide'                 => (int)$session['current_slide'],
            'total_slides'                  => (int)$session['total_slides'],
            'status'                        => $session['status'],
            'student_slide_control_enabled' => (bool)($session['student_slide_control_enabled'] ?? 0),
        ];
    }

    /**
     * Get or update presentation slide position with strict ACTIVE approval enforcement.
     */
    public static function handlePresentationPosition(
        int $sessionId,
        array $user,
        bool $isWrite = false,
        ?string $action = null,
        ?int $targetSlide = null
    ): array {
        $role = $user['role_name'] ?? '';
        $isStudent = (strcasecmp($role, 'Student') === 0);

        if ($isStudent) {
            self::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
        }

        $session = self::findLiveClass((string)$sessionId);
        if (!$session) {
            throw new Exception("Live classroom session not found.");
        }

        if ($isWrite) {
            if ($session['status'] === 'ended') {
                throw new Exception("Classroom session has already ended.");
            }
            if ($isStudent && empty($session['student_slide_control_enabled'])) {
                throw new Exception("Slide navigation is controlled by the instructor.");
            }
            if (strcasecmp($role, 'Faculty') === 0 && (int)$session['faculty_id'] !== (int)($user['faculty_id'] ?? 0)) {
                throw new Exception("Unauthorized: You do not instruct this live classroom.");
            }
            $state = ClassroomService::changeSlide($sessionId, (int)$user['id'], $action ?: 'next', $targetSlide);
            return [
                'session_id'                    => $sessionId,
                'current_slide'                 => (int)$state['current_slide'],
                'total_slides'                  => (int)$state['total_slides'],
                'status'                        => $state['status'],
                'student_slide_control_enabled' => (bool)($session['student_slide_control_enabled'] ?? 0),
            ];
        }

        return [
            'session_id'                    => $sessionId,
            'current_slide'                 => (int)$session['current_slide'],
            'total_slides'                  => (int)$session['total_slides'],
            'status'                        => $session['status'],
            'student_slide_control_enabled' => (bool)($session['student_slide_control_enabled'] ?? 0),
        ];
    }

    /**
     * Heartbeat / connection status endpoint for network resilience.
     */
    public static function updateConnectionStatus(int $sessionId, int $studentUserId, ?bool $fullscreenActive = null): array
    {
        $db = getDBConnection();
        $student = self::getStudentByUserId($studentUserId);
        $session = self::findLiveClass((string)$sessionId);

        if (!$session) {
            throw new Exception("Classroom session not found.");
        }

        $part = self::getLatestParticipation($sessionId, (int)$student['id']);
        if (!$part) {
            throw new Exception("Participation record not found.");
        }

        if ($part['participation_status'] === 'ACTIVE' && $session['status'] !== 'ended') {
            if ($fullscreenActive !== null) {
                $db->prepare("
                    UPDATE live_class_participation
                    SET last_activity_time = NOW(), connection_status = 'connected', fullscreen_active = ?
                    WHERE id = ?
                ")->execute([$fullscreenActive ? 1 : 0, $part['id']]);
            } else {
                $db->prepare("
                    UPDATE live_class_participation
                    SET last_activity_time = NOW(), connection_status = 'connected'
                    WHERE id = ?
                ")->execute([$part['id']]);
            }
        }

        $req = self::getLatestRequest($sessionId, (int)$student['id']);

        return [
            'connected'            => true,
            'server_time'          => date('Y-m-d H:i:s'),
            'session_status'       => $session['status'],
            'current_slide'        => (int)$session['current_slide'],
            'participation_id'     => (int)$part['id'],
            'participation_uid'    => $part['participation_uid'],
            'period_number'        => (int)$part['period_number'],
            'participation_status' => $part['participation_status'],
            'violation_count'      => (int)$part['violation_count'],
            'max_violations'       => (int)$part['max_violations_limit'],
            'exit_reason'          => $part['exit_reason'],
            'request_status'       => $req ? $req['request_status'] : null,
            'request_type'         => $req ? $req['request_type'] : null,
        ];
    }

    /**
     * Staff & HOD Live Classroom Entry Approval, Re-entry & Exit Monitoring Dashboard Data.
     * - Assigned Staff: can approve/reject requests for their own classes and view full exit history.
     * - HOD / Admin: institution-wide visibility across ALL live classrooms; Admin can approve any,
     *   non-assigned HOD monitors all requests read-only unless assigned to that class.
     */
    public static function getMonitoringDashboardData(array $user, array $filters = []): array
    {
        $db = getDBConnection();
        $isHodOrAdmin = self::isHOD($user);
        $isAdmin = strcasecmp($user['role_name'] ?? '', 'Admin') === 0;
        $facultyId = (int)($user['faculty_id'] ?? 0);

        $whereSess = [];
        $paramsSess = [];
        if (!$isHodOrAdmin) {
            $whereSess[] = "ps.faculty_id = ?";
            $paramsSess[] = $facultyId;
        }
        if (!empty($filters['session_id'])) {
            $whereSess[] = "ps.id = ?";
            $paramsSess[] = (int)$filters['session_id'];
        }
        if (!empty($filters['subject_id'])) {
            $whereSess[] = "ps.subject_id = ?";
            $paramsSess[] = (int)$filters['subject_id'];
        }
        $baseWhereSql = $whereSess ? ('WHERE ' . implode(' AND ', $whereSess)) : '';

        // 1. Entry & Re-entry Requests table
        $reqWhere = $whereSess;
        $reqParams = $paramsSess;
        if (!empty($filters['request_status']) && in_array($filters['request_status'], ['PENDING', 'APPROVED', 'REJECTED'], true)) {
            $reqWhere[] = "lcer.request_status = ?";
            $reqParams[] = $filters['request_status'];
        }
        $reqWhereSql = $reqWhere ? ('WHERE ' . implode(' AND ', $reqWhere)) : '';

        $reqSql = "
            SELECT lcer.*,
                   st.name AS student_name, st.register_number,
                   ps.id AS session_id, ps.session_code, ps.status AS session_status, ps.faculty_id,
                   ps.reentry_max_violations, ps.allow_student_reentry,
                   pf.title AS live_class_title,
                   sub.id AS subject_id, sub.subject_code, sub.subject_name,
                   sec.name AS section_name,
                   fac.name AS faculty_name,
                   COALESCE(cr.classroom_name, cr.room_number, 'Virtual Room') AS classroom_name,
                   COALESCE(rev_fac.name, rev_u.username) AS reviewed_by_name
            FROM live_class_entry_requests lcer
            JOIN presentation_sessions ps ON lcer.live_class_id = ps.id
            JOIN presentation_files pf ON ps.presentation_id = pf.id
            JOIN students st ON lcer.student_id = st.id
            JOIN subjects sub ON ps.subject_id = sub.id
            JOIN sections sec ON ps.section_id = sec.id
            JOIN faculty fac ON ps.faculty_id = fac.id
            LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
            LEFT JOIN users rev_u ON lcer.reviewed_by = rev_u.id
            LEFT JOIN faculty rev_fac ON rev_fac.user_id = rev_u.id
            {$reqWhereSql}
            ORDER BY FIELD(lcer.request_status, 'PENDING', 'APPROVED', 'REJECTED'), lcer.requested_at DESC, lcer.id DESC
            LIMIT 250
        ";
        $rStmt = $db->prepare($reqSql);
        $rStmt->execute($reqParams);
        $requestRows = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        // 2. Participation records (all periods; latest periods sorted nicely)
        $partWhere = $whereSess;
        $partParams = $paramsSess;
        if (!empty($filters['status']) && in_array($filters['status'], ['ACTIVE', 'REENTRY_APPROVAL_REQUIRED', 'BLOCKED', 'ENDED'], true)) {
            $partWhere[] = "lcp.participation_status = ?";
            $partParams[] = $filters['status'];
        }
        $partWhereSql = $partWhere ? ('WHERE ' . implode(' AND ', $partWhere)) : '';

        $partSql = "
            SELECT lcp.*,
                   st.name AS student_name, st.register_number,
                   ps.session_code, ps.status AS session_status, ps.faculty_id,
                   ps.reentry_max_violations, ps.allow_student_reentry,
                   pf.title AS live_class_title,
                   sub.id AS subject_id, sub.subject_code, sub.subject_name,
                   sec.id AS section_id, sec.name AS section_name,
                   cls.id AS class_id, cls.name AS class_name,
                   ay.id AS academic_year_id, ay.year_name,
                   sem.semester_name,
                   fac.name AS faculty_name,
                   COALESCE(cr.classroom_name, cr.room_number, 'Virtual Room') AS classroom_name,
                   COALESCE(app_fac.name, app_u.username) AS approved_by_name
            FROM live_class_participation lcp
            JOIN presentation_sessions ps ON lcp.live_class_id = ps.id
            JOIN presentation_files pf ON ps.presentation_id = pf.id
            JOIN students st ON lcp.student_id = st.id
            JOIN subjects sub ON ps.subject_id = sub.id
            JOIN sections sec ON ps.section_id = sec.id
            LEFT JOIN classes cls ON sec.class_id = cls.id
            LEFT JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN semesters sem ON sec.semester_id = sem.id
            JOIN faculty fac ON ps.faculty_id = fac.id
            LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
            LEFT JOIN users app_u ON lcp.approved_by = app_u.id
            LEFT JOIN faculty app_fac ON app_fac.user_id = app_u.id
            {$partWhereSql}
            ORDER BY lcp.joined_at DESC, lcp.id DESC
            LIMIT 250
        ";
        $pStmt = $db->prepare($partSql);
        $pStmt->execute($partParams);
        $partRows = $pStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch all violations across returned student+session pairs in one query
        $historyByPart = [];
        $historyByPair = [];
        $sessionIdsNeeded = array_values(array_unique(array_merge(
            array_map(fn($r) => (int)$r['live_class_id'], $requestRows),
            array_map(fn($p) => (int)$p['live_class_id'], $partRows)
        )));

        if (!empty($sessionIdsNeeded)) {
            $placeholders = implode(',', array_fill(0, count($sessionIdsNeeded), '?'));
            $vStmt = $db->prepare("
                SELECT lcv.*, COALESCE(lcp.period_number, 1) AS period_number
                FROM live_class_violations lcv
                LEFT JOIN live_class_participation lcp ON lcv.participation_id = lcp.id
                WHERE lcv.live_class_id IN ({$placeholders})
                ORDER BY lcv.id ASC
            ");
            $vStmt->execute($sessionIdsNeeded);
            foreach ($vStmt->fetchAll(PDO::FETCH_ASSOC) as $v) {
                $pid = (int)$v['participation_id'];
                $pairKey = $v['live_class_id'] . ':' . $v['student_id'];
                $historyByPart[$pid][] = $v;
                $historyByPair[$pairKey][] = $v;
            }
        }

        // Index latest participation per (session, student) for enriching requests
        $latestPartByPair = [];
        foreach ($partRows as $p) {
            $k = $p['live_class_id'] . ':' . $p['student_id'];
            if (!isset($latestPartByPair[$k]) || (int)$p['id'] > (int)$latestPartByPair[$k]['id']) {
                $latestPartByPair[$k] = $p;
            }
        }

        $entryRequests = array_map(function ($r) use ($latestPartByPair, $historyByPair, $isAdmin, $facultyId) {
            $pairKey = $r['live_class_id'] . ':' . $r['student_id'];
            $lp = $latestPartByPair[$pairKey] ?? null;
            $pairViolations = $historyByPair[$pairKey] ?? [];
            $exitTimes = array_values(array_map(fn($v) => $v['exit_time'] ?: $v['violation_time'], $pairViolations));
            $canApprove = $isAdmin || ($facultyId > 0 && $facultyId === (int)$r['faculty_id']);

            return [
                'request_id'               => (int)$r['id'],
                'student_id'               => (int)$r['student_id'],
                'student_name'             => $r['student_name'],
                'register_number'          => $r['register_number'],
                'live_class_id'            => (int)$r['live_class_id'],
                'session_code'             => $r['session_code'],
                'session_status'           => $r['session_status'],
                'live_class_title'         => $r['live_class_title'],
                'subject_id'               => (int)$r['subject_id'],
                'subject_code'             => $r['subject_code'],
                'subject_name'             => $r['subject_name'],
                'section_name'             => $r['section_name'],
                'classroom_name'           => $r['classroom_name'],
                'faculty_id'               => (int)$r['faculty_id'],
                'faculty_name'             => $r['faculty_name'],
                'request_type'             => $r['request_type'],
                'request_status'           => $r['request_status'],
                'requested_at'             => $r['requested_at'],
                'reviewed_by'              => $r['reviewed_by'] ? (int)$r['reviewed_by'] : null,
                'reviewed_by_name'         => $r['reviewed_by_name'],
                'reviewed_at'              => $r['reviewed_at'],
                'rejection_reason'         => $r['rejection_reason'],
                'device_type'              => $r['device_type'] ?: 'Desktop',
                'browser_name'             => $r['browser_name'] ?: 'Unknown',
                'violation_count'          => $lp ? (int)$lp['violation_count'] : 0,
                'max_violations'           => $lp ? (int)$lp['max_violations_limit'] : self::MAX_VIOLATIONS,
                'total_violations_session' => count($pairViolations),
                'period_number'            => $lp ? (int)$lp['period_number'] : 0,
                'participation_status'     => $lp ? $lp['participation_status'] : 'NOT_JOINED',
                'first_exit_time'          => ($lp['first_exit_time'] ?? null) ?: ($exitTimes[0] ?? null),
                'second_exit_time'         => ($lp['second_exit_time'] ?? null) ?: ($exitTimes[1] ?? null),
                'third_exit_time'          => ($lp['third_exit_time'] ?? null) ?: ($exitTimes[2] ?? null),
                'last_exit_time'           => !empty($exitTimes) ? end($exitTimes) : null,
                'last_violation_type'      => !empty($pairViolations) ? end($pairViolations)['violation_type'] : null,
                'violations'               => $pairViolations,
                'can_approve'              => $canApprove,
            ];
        }, $requestRows);

        $records = array_map(function ($r) use ($historyByPart, $historyByPair, $isAdmin, $facultyId) {
            $pid = (int)$r['id'];
            $pairKey = $r['live_class_id'] . ':' . $r['student_id'];
            $pairViolations = $historyByPair[$pairKey] ?? [];
            $partViolations = $historyByPart[$pid] ?? [];
            $exitTimes = array_values(array_map(fn($v) => $v['exit_time'] ?: $v['violation_time'], $pairViolations));
            $canApprove = $isAdmin || ($facultyId > 0 && $facultyId === (int)$r['faculty_id']);

            return [
                'participation_id'         => $pid,
                'participation_uid'        => $r['participation_uid'],
                'entry_request_id'         => $r['entry_request_id'] ? (int)$r['entry_request_id'] : null,
                'period_number'            => (int)$r['period_number'],
                'live_class_id'            => (int)$r['live_class_id'],
                'session_code'             => $r['session_code'],
                'session_status'           => $r['session_status'],
                'student_id'               => (int)$r['student_id'],
                'student_name'             => $r['student_name'],
                'register_number'          => $r['register_number'],
                'subject_id'               => (int)$r['subject_id'],
                'subject_code'             => $r['subject_code'],
                'subject_name'             => $r['subject_name'],
                'section_name'             => $r['section_name'],
                'classroom_name'           => $r['classroom_name'],
                'faculty_id'               => (int)$r['faculty_id'],
                'faculty_name'             => $r['faculty_name'],
                'live_class_title'         => $r['live_class_title'],
                'joined_at'                => $r['joined_at'],
                'ended_at'                 => $r['ended_at'],
                'first_exit_time'          => $r['first_exit_time'] ?: ($exitTimes[0] ?? null),
                'second_exit_time'         => $r['second_exit_time'] ?: ($exitTimes[1] ?? null),
                'third_exit_time'          => $r['third_exit_time'] ?: ($exitTimes[2] ?? null),
                'last_exit_time'           => !empty($exitTimes) ? end($exitTimes) : null,
                'last_activity_time'       => $r['last_activity_time'] ?: $r['updated_at'],
                'total_exit_count'         => (int)$r['total_exit_count'],
                'approved_by'              => $r['approved_by'] ? (int)$r['approved_by'] : null,
                'approved_by_name'         => $r['approved_by_name'],
                'approval_time'            => $r['approval_time'],
                'device_type'              => $r['device_type'] ?: 'Desktop',
                'browser_name'             => $r['browser_name'] ?: 'Unknown',
                'fullscreen_supported'     => (bool)$r['fullscreen_supported'],
                'fullscreen_active'        => (bool)$r['fullscreen_active'],
                'connection_status'        => $r['connection_status'],
                'violation_count'          => (int)$r['violation_count'],
                'max_violations'           => (int)$r['max_violations_limit'],
                'total_violations_session' => count($pairViolations),
                'participation_status'     => $r['participation_status'],
                'exit_reason'              => $r['exit_reason'],
                'last_violation_type'      => !empty($partViolations) ? end($partViolations)['violation_type'] : (!empty($pairViolations) ? end($pairViolations)['violation_type'] : null),
                'violations'               => $pairViolations,
                'period_violations'        => $partViolations,
                'can_approve'              => $canApprove,
            ];
        }, $partRows);

        // Summary counters
        $pendingRequestsCount = count(array_filter($entryRequests, fn($r) => $r['request_status'] === 'PENDING'));
        $pendingReentryCount = count(array_filter($entryRequests, fn($r) => $r['request_status'] === 'PENDING' && $r['request_type'] === 'REENTRY'));
        $activeCount = count(array_filter($records, fn($r) => $r['participation_status'] === 'ACTIVE'));
        $reentryRequiredCount = count(array_filter($records, fn($r) => $r['participation_status'] === 'REENTRY_APPROVAL_REQUIRED'));
        $blockedCount = count(array_filter($records, fn($r) => $r['participation_status'] === 'BLOCKED'));
        $withViolations = count(array_filter($records, fn($r) => $r['violation_count'] > 0));

        // Fetch sessions list for filter dropdown & re-entry policy controls
        $sessSql = "
            SELECT ps.id, ps.session_code, pf.title, sub.subject_code, sec.name AS section_name,
                   ps.status, ps.started_at, ps.faculty_id, ps.reentry_max_violations, ps.allow_student_reentry
            FROM presentation_sessions ps
            JOIN presentation_files pf ON ps.presentation_id = pf.id
            JOIN subjects sub ON ps.subject_id = sub.id
            JOIN sections sec ON ps.section_id = sec.id
        ";
        $sessParams = [];
        if (!$isHodOrAdmin) {
            $sessSql .= " WHERE ps.faculty_id = ?";
            $sessParams[] = $facultyId;
        }
        $sessSql .= " ORDER BY ps.id DESC LIMIT 30";
        $sessStmt = $db->prepare($sessSql);
        $sessStmt->execute($sessParams);
        $sessions = $sessStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'scope'          => $isHodOrAdmin ? 'ALL_INSTITUTION' : 'FACULTY_SCOPED',
            'is_hod'         => $isHodOrAdmin,
            'read_only'      => false,
            'summary'        => [
                'total_records'          => count($records),
                'pending_requests_count' => $pendingRequestsCount,
                'pending_reentry_count'  => $pendingReentryCount,
                'active_count'           => $activeCount,
                'reentry_required_count' => $reentryRequiredCount,
                'blocked_count'          => $blockedCount,
                'terminated_count'       => $reentryRequiredCount + $blockedCount,
                'flagged_students'       => $withViolations,
            ],
            'sessions'       => $sessions,
            'entry_requests' => $entryRequests,
            'records'        => $records,
        ];
    }

    private static function buildClassroomSummary(array $session): array
    {
        return [
            'session_id'     => (int)$session['id'],
            'session_code'   => $session['session_code'],
            'title'          => $session['presentation_title'],
            'subject_name'   => $session['subject_name'],
            'subject_code'   => $session['subject_code'],
            'faculty_name'   => $session['faculty_name'],
            'program_name'   => $session['program_name'],
            'semester_name'  => $session['semester_name'],
            'section_name'   => $session['section_name'],
            'classroom_name' => $session['classroom_name'] ?: ($session['room_number'] ?: 'Virtual Room'),
            'status'         => $session['status'],
        ];
    }

    private static function formatParticipation(array $p, ?array $cum = null): array
    {
        return [
            'participation_id'         => (int)$p['id'],
            'participation_uid'        => $p['participation_uid'],
            'session_id'               => (int)$p['live_class_id'],
            'student_id'               => (int)$p['student_id'],
            'entry_request_id'         => $p['entry_request_id'] ? (int)$p['entry_request_id'] : null,
            'period_number'            => (int)$p['period_number'],
            'joined_at'                => $p['joined_at'],
            'ended_at'                 => $p['ended_at'],
            'first_exit_time'          => $p['first_exit_time'] ?: ($cum['first_exit_time'] ?? null),
            'second_exit_time'         => $p['second_exit_time'] ?: ($cum['second_exit_time'] ?? null),
            'third_exit_time'          => $p['third_exit_time'] ?: ($cum['third_exit_time'] ?? null),
            'last_activity_time'       => $p['last_activity_time'],
            'total_exit_count'         => (int)$p['total_exit_count'],
            'violation_count'          => (int)$p['violation_count'],
            'max_violations'           => (int)($p['max_violations_limit'] ?? self::MAX_VIOLATIONS),
            'total_violations_session' => $cum ? (int)$cum['total_violations'] : (int)$p['violation_count'],
            'participation_status'     => $p['participation_status'],
            'exit_reason'              => $p['exit_reason'],
            'approved_by'              => $p['approved_by'] ? (int)$p['approved_by'] : null,
            'approved_by_name'         => $p['approved_by_name'] ?? null,
            'approval_time'            => $p['approval_time'],
            'device_type'              => $p['device_type'],
            'browser_name'             => $p['browser_name'],
            'fullscreen_supported'     => (bool)$p['fullscreen_supported'],
            'fullscreen_active'        => (bool)$p['fullscreen_active'],
            'connection_status'        => $p['connection_status'],
        ];
    }

    private static function formatRequest(array $r): array
    {
        return [
            'request_id'       => (int)$r['id'],
            'request_type'     => $r['request_type'],
            'request_status'   => $r['request_status'],
            'requested_at'     => $r['requested_at'],
            'reviewed_by'      => $r['reviewed_by'] ? (int)$r['reviewed_by'] : null,
            'reviewed_by_name' => $r['reviewed_by_name'] ?? null,
            'reviewed_at'      => $r['reviewed_at'],
            'rejection_reason' => $r['rejection_reason'],
        ];
    }

    private static function sanitizeDeviceType(string $device): string
    {
        $clean = trim($device);
        $allowed = ['Desktop', 'Laptop', 'Android Phone', 'Android Tablet', 'iPhone', 'iPad', 'Mobile', 'Tablet'];
        foreach ($allowed as $a) {
            if (strcasecmp($clean, $a) === 0) {
                return $a;
            }
        }
        return substr($clean ?: 'Desktop', 0, 40);
    }
}
