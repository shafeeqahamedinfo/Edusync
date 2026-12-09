<?php
/**
 * StudentEarlyExitService
 * Implements the 15-Minute Student Login Exit Restriction with Mentor PIN Approval:
 * - Server-side login timer preserved across page refreshes & module navigation
 * - Blocks student logout before 15 minutes unless a mentor-generated 4-digit PIN is verified
 * - Allows normal logout automatically once 15 minutes have elapsed
 * - Private mentor messaging for request & PIN delivery
 * - Single-use hashed 4-digit PIN (10-min expiry, max 5 attempts, bound to student + active login session)
 * - HOD policy configuration & institution-wide monitoring
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class StudentEarlyExitService
{
    public const DEFAULT_REQUEST_MESSAGE = "Dear Mentor, I need to log out of my EduSync account before completing the required 15-minute login duration. Please generate a 4-digit early logout authorization PIN.";

    public static function getPolicy(): array
    {
        $db = getDBConnection();
        $row = $db->query("SELECT * FROM student_login_lock_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        return $row ?: [
            'id'                       => 1,
            'is_enabled'               => 1,
            'min_login_minutes'        => 15,
            'pin_expiry_minutes'       => 10,
            'max_pin_attempts'         => 5,
            'request_cooldown_seconds' => 60,
        ];
    }

    public static function updatePolicy(array $hodUser, array $input): array
    {
        if (strcasecmp($hodUser['role_name'] ?? '', 'Admin') !== 0) {
            throw new Exception("Forbidden: Only HOD / Admin can configure Student Exit Restriction settings.");
        }
        $isEnabled  = !empty($input['is_enabled']) ? 1 : 0;
        $minMinutes = max(1, min(120, (int)($input['min_login_minutes'] ?? 15)));
        $pinExpiry  = max(1, min(60, (int)($input['pin_expiry_minutes'] ?? 10)));
        $maxAtt     = max(1, min(10, (int)($input['max_pin_attempts'] ?? 5)));
        $cooldown   = max(10, min(600, (int)($input['request_cooldown_seconds'] ?? 60)));

        $db = getDBConnection();
        $db->prepare("
            INSERT INTO student_login_lock_settings
            (id, is_enabled, min_login_minutes, pin_expiry_minutes, max_pin_attempts, request_cooldown_seconds, updated_by)
            VALUES (1, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                is_enabled = VALUES(is_enabled),
                min_login_minutes = VALUES(min_login_minutes),
                pin_expiry_minutes = VALUES(pin_expiry_minutes),
                max_pin_attempts = VALUES(max_pin_attempts),
                request_cooldown_seconds = VALUES(request_cooldown_seconds),
                updated_by = VALUES(updated_by)
        ")->execute([$isEnabled, $minMinutes, $pinExpiry, $maxAtt, $cooldown, (int)$hodUser['id']]);

        return self::getPolicy();
    }

    public static function logAudit(int $studentId, ?int $loginSessionId, string $action, ?int $performedBy, string $reason): void
    {
        try {
            $db = getDBConnection();
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $db->prepare("
                INSERT INTO student_early_exit_audit (student_id, login_session_id, action, performed_by, reason, ip_address)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([$studentId, $loginSessionId, $action, $performedBy, $reason, $ip]);
        } catch (Throwable $e) {
            // Non-blocking
        }
    }

    public static function getAssignedMentor(int $studentId): ?array
    {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT f.id AS mentor_id, f.user_id AS mentor_user_id, f.name AS mentor_name,
                   f.employee_id, f.designation, f.email AS mentor_email,
                   d.name AS department_name
            FROM mentor_assignments ma
            JOIN faculty f ON ma.mentor_id = f.id
            LEFT JOIN departments d ON f.department_id = d.id
            WHERE ma.student_id = ? AND ma.assignment_status = 'active'
            ORDER BY ma.id DESC LIMIT 1
        ");
        $stmt->execute([$studentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Start a new server-side login session timer when a student authenticates.
     */
    public static function startLoginSession(int $studentId, ?string $phpSessionId = null): array
    {
        $db = getDBConnection();
        $policy = self::getPolicy();
        $minSec = ((int)$policy['min_login_minutes']) * 60;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        // Close any prior unclosed ACTIVE sessions as expired/disconnected (never lock)
        $db->prepare("
            UPDATE student_login_sessions
            SET session_status = 'EXPIRED_OR_DISCONNECTED'
            WHERE student_id = ? AND session_status = 'ACTIVE'
        ")->execute([$studentId]);

        $ins = $db->prepare("
            INSERT INTO student_login_sessions
            (student_id, php_session_id, login_at, minimum_duration_seconds, session_status, ip_address)
            VALUES (?, ?, NOW(), ?, 'ACTIVE', ?)
        ");
        $ins->execute([$studentId, $phpSessionId, $minSec, $ip]);
        $sessId = (int)$db->lastInsertId();

        self::logAudit($studentId, $sessId, 'LOGIN_TIMER_STARTED', null, "Started {$policy['min_login_minutes']}-minute login timer.");

        return [
            'login_session_id'         => $sessId,
            'minimum_duration_seconds' => $minSec,
        ];
    }

    /**
     * Resolve the student's active login session row.
     */
    private static function resolveActiveSession(PDO $db, int $studentId, ?int $sessionRowId = null): ?array
    {
        if ($sessionRowId && $sessionRowId > 0) {
            $stmt = $db->prepare("SELECT * FROM student_login_sessions WHERE id = ? AND student_id = ? AND session_status = 'ACTIVE' LIMIT 1");
            $stmt->execute([$sessionRowId, $studentId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) return $row;
        }
        $stmt = $db->prepare("SELECT * FROM student_login_sessions WHERE student_id = ? AND session_status = 'ACTIVE' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$studentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get live timer & early-exit request state for the logged-in student.
     */
    public static function getActiveSessionState(int $studentId, ?int $sessionRowId = null, ?int $overrideNowTs = null): array
    {
        $db = getDBConnection();
        $policy = self::getPolicy();
        $sess = self::resolveActiveSession($db, $studentId, $sessionRowId);

        if (!$sess) {
            // Provision one if missing (e.g. session existed prior to migration)
            $started = self::startLoginSession($studentId, session_id());
            $sess = self::resolveActiveSession($db, $studentId, (int)$started['login_session_id']);
        }

        $nowTs = $overrideNowTs ?? time();
        $loginTs = strtotime($sess['login_at']);
        $minSec = (int)($sess['minimum_duration_seconds'] ?: (((int)$policy['min_login_minutes']) * 60));
        $elapsedSec = max(0, $nowTs - $loginTs);
        $remainingSec = max(0, $minSec - $elapsedSec);
        $isEnabled = ((int)$policy['is_enabled'] === 1);
        $canLogout = (!$isEnabled || $elapsedSec >= $minSec);

        $mentor = self::getAssignedMentor($studentId);

        $reqStmt = $db->prepare("
            SELECT r.*, f.name AS mentor_name
            FROM student_early_exit_requests r
            JOIN faculty f ON r.mentor_id = f.id
            WHERE r.student_id = ? AND r.login_session_id = ?
            ORDER BY r.id DESC LIMIT 1
        ");
        $reqStmt->execute([$studentId, (int)$sess['id']]);
        $latestReq = $reqStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $messages = [];
        $activePinInfo = null;
        if ($latestReq) {
            $mStmt = $db->prepare("
                SELECT id, sender_role, message_text, is_pin_delivery, created_at
                FROM student_early_exit_messages
                WHERE request_id = ?
                ORDER BY id ASC
            ");
            $mStmt->execute([(int)$latestReq['id']]);
            $messages = $mStmt->fetchAll(PDO::FETCH_ASSOC);

            $pStmt = $db->prepare("
                SELECT id, expires_at, attempts, max_attempts, pin_status, created_at
                FROM student_early_exit_pins
                WHERE request_id = ?
                ORDER BY id DESC LIMIT 1
            ");
            $pStmt->execute([(int)$latestReq['id']]);
            $activePinInfo = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        return [
            'login_session_id'         => (int)$sess['id'],
            'login_at'                 => $sess['login_at'],
            'login_time_formatted'     => date('h:i A', $loginTs),
            'minimum_minutes'          => (int)round($minSec / 60),
            'minimum_duration_seconds' => $minSec,
            'elapsed_seconds'          => $elapsedSec,
            'remaining_seconds'        => $remainingSec,
            'can_logout'               => $canLogout,
            'is_restricted'            => !$canLogout,
            'mentor'                   => $mentor,
            'latest_request'           => $latestReq,
            'messages'                 => $messages,
            'active_pin_info'          => $activePinInfo,
            'policy'                   => $policy,
        ];
    }

    /**
     * Authoritative backend check when student attempts normal logout.
     */
    public static function attemptNormalLogout(int $studentId, ?int $sessionRowId = null, bool $isAdminForced = false, ?int $overrideNowTs = null): array
    {
        $db = getDBConnection();
        $state = self::getActiveSessionState($studentId, $sessionRowId, $overrideNowTs);
        $sessId = (int)$state['login_session_id'];
        $nowSql = date('Y-m-d H:i:s', $overrideNowTs ?? time());

        if ($isAdminForced || $state['can_logout']) {
            $exitMethod = $isAdminForced ? 'ADMIN_FORCED' : 'NORMAL_AFTER_15M';
            $db->prepare("
                UPDATE student_login_sessions
                SET logout_at = ?, duration_seconds = ?, actual_duration_seconds = ?,
                    session_status = ?, exit_method = ?
                WHERE id = ?
            ")->execute([
                $nowSql,
                (int)$state['elapsed_seconds'],
                (int)$state['elapsed_seconds'],
                $isAdminForced ? 'ADMIN_FORCED' : 'COMPLETED_NORMAL',
                $exitMethod,
                $sessId,
            ]);
            self::logAudit($studentId, $sessId, 'NORMAL_LOGOUT_ALLOWED', null, "Exited via {$exitMethod} after {$state['elapsed_seconds']}s.");
            return ['allowed' => true, 'exit_method' => $exitMethod];
        }

        self::logAudit($studentId, $sessId, 'EARLY_LOGOUT_BLOCKED', null, "Blocked normal logout at {$state['elapsed_seconds']}s (remaining {$state['remaining_seconds']}s).");

        return [
            'allowed'           => false,
            'remaining_seconds' => (int)$state['remaining_seconds'],
            'state'             => $state,
        ];
    }

    /**
     * Student requests a 4-digit early-logout authorization PIN from their assigned mentor.
     */
    public static function submitEarlyExitRequest(int $studentId, ?int $sessionRowId = null, ?string $customMessage = null): array
    {
        $db = getDBConnection();
        $state = self::getActiveSessionState($studentId, $sessionRowId);
        if ($state['can_logout']) {
            throw new Exception("You have already completed the required login duration. You may log out normally.");
        }

        $mentor = $state['mentor'];
        if (!$mentor) {
            throw new Exception("No active mentor is assigned to your account. Please contact your HOD / Administrator.");
        }

        $sessId = (int)$state['login_session_id'];
        $policy = $state['policy'];
        $lastReq = $state['latest_request'];

        if ($lastReq) {
            $openStatuses = ['REQUESTED', 'VIEWED', 'PIN_GENERATED', 'PIN_SENT'];
            if (in_array($lastReq['request_status'], $openStatuses, true)) {
                $pInfo = $state['active_pin_info'];
                $isExpiredPin = ($pInfo && ($pInfo['pin_status'] === 'EXPIRED' || $pInfo['pin_status'] === 'LOCKED_ATTEMPTS' || strtotime($pInfo['expires_at']) < time()));
                if (!$isExpiredPin) {
                    $elapsed = time() - strtotime($lastReq['requested_at']);
                    if ($elapsed < (int)$policy['request_cooldown_seconds']) {
                        $wait = (int)$policy['request_cooldown_seconds'] - $elapsed;
                        throw new Exception("Please wait {$wait}s before submitting another PIN request.");
                    }
                    throw new Exception("An early exit request (#{$lastReq['id']}) is already {$lastReq['request_status']}. Check your mentor messages.");
                } else {
                    $db->prepare("UPDATE student_early_exit_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$lastReq['id']]);
                }
            } elseif ($lastReq['request_status'] === 'REJECTED') {
                $elapsed = time() - strtotime($lastReq['rejected_at'] ?: $lastReq['requested_at']);
                if ($elapsed < (int)$policy['request_cooldown_seconds']) {
                    $wait = (int)$policy['request_cooldown_seconds'] - $elapsed;
                    throw new Exception("Please wait {$wait}s before submitting a new request.");
                }
            }
        }

        $msgText = trim((string)$customMessage) ?: self::DEFAULT_REQUEST_MESSAGE;
        $stuRow = $db->query("SELECT user_id, name, register_number FROM students WHERE id = {$studentId}")->fetch(PDO::FETCH_ASSOC);
        $stuUserId = (int)($stuRow['user_id'] ?? 0);

        $db->beginTransaction();
        try {
            $ins = $db->prepare("
                INSERT INTO student_early_exit_requests (student_id, login_session_id, mentor_id, request_message, request_status, requested_at)
                VALUES (?, ?, ?, ?, 'REQUESTED', NOW())
            ");
            $ins->execute([$studentId, $sessId, (int)$mentor['mentor_id'], $msgText]);
            $reqId = (int)$db->lastInsertId();

            $db->prepare("
                INSERT INTO student_early_exit_messages (request_id, student_id, mentor_id, sender_role, sender_user_id, message_text, is_pin_delivery)
                VALUES (?, ?, ?, 'Student', ?, ?, 0)
            ")->execute([$reqId, $studentId, (int)$mentor['mentor_id'], $stuUserId, $msgText]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        try {
            NotificationService::notifyUser(
                (int)$mentor['mentor_user_id'],
                'Early Logout PIN Request',
                "{$stuRow['name']} ({$stuRow['register_number']}) requested a 4-digit early logout authorization PIN.",
                'warning',
                'MENTOR_EARLY_EXIT_REQUEST',
                '/edu/faculty/mentor.php'
            );
        } catch (Throwable $e) {}

        self::logAudit($studentId, $sessId, 'EARLY_EXIT_REQUEST_SENT', $stuUserId, "Request #{$reqId} sent to mentor ID {$mentor['mentor_id']}.");

        return self::getActiveSessionState($studentId, $sessId);
    }

    public static function getMentorRequests(int $mentorFacultyId, array $user): array
    {
        $db = getDBConnection();
        $isAdmin = strcasecmp($user['role_name'] ?? '', 'Admin') === 0;
        $where = $isAdmin ? '' : 'WHERE r.mentor_id = ?';
        $params = $isAdmin ? [] : [$mentorFacultyId];

        $stmt = $db->prepare("
            SELECT r.*, s.name AS student_name, s.register_number,
                   d.name AS department_name, c.name AS program_name,
                   ay.year_name, sem.semester_name, sec.name AS section_name,
                   sls.login_at, sls.minimum_duration_seconds, sls.session_status,
                   f.name AS mentor_name
            FROM student_early_exit_requests r
            JOIN students s ON r.student_id = s.id
            JOIN student_login_sessions sls ON r.login_session_id = sls.id
            JOIN departments d ON s.department_id = d.id
            JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN semesters sem ON sec.semester_id = sem.id
            JOIN faculty f ON r.mentor_id = f.id
            {$where}
            ORDER BY r.id DESC
            LIMIT 100
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $pending = 0;
        $nowTs = time();
        foreach ($rows as &$r) {
            $elapsed = max(0, $nowTs - strtotime($r['login_at']));
            $r['current_duration_seconds'] = $elapsed;
            $r['remaining_required_seconds'] = max(0, (int)$r['minimum_duration_seconds'] - $elapsed);
            if (in_array($r['request_status'], ['REQUESTED', 'VIEWED'], true)) {
                $pending++;
            }
        }
        unset($r);

        return ['pending_count' => $pending, 'requests' => $rows];
    }

    private static function assertCanManageRequest(PDO $db, int $requestId, array $user): array
    {
        $stmt = $db->prepare("SELECT * FROM student_early_exit_requests WHERE id = ?");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$req) throw new Exception("Early exit request not found.");

        $role = $user['role_name'] ?? '';
        if (strcasecmp($role, 'Admin') === 0) return $req;
        if (strcasecmp($role, 'Faculty') !== 0) throw new Exception("Forbidden: Only assigned mentor or Admin can manage requests.");

        $facultyId = (int)($user['faculty_id'] ?? 0);
        $assigned = self::getAssignedMentor((int)$req['student_id']);
        $ok = $facultyId > 0 && ((int)$req['mentor_id'] === $facultyId || ($assigned && (int)$assigned['mentor_id'] === $facultyId));
        if (!$ok) throw new Exception("Forbidden: You are not the assigned mentor for this student.");
        return $req;
    }

    public static function viewRequest(int $requestId, array $user): array
    {
        $db = getDBConnection();
        $req = self::assertCanManageRequest($db, $requestId, $user);

        if ($req['request_status'] === 'REQUESTED') {
            $db->prepare("UPDATE student_early_exit_requests SET request_status = 'VIEWED', viewed_at = NOW() WHERE id = ?")->execute([$requestId]);
            self::logAudit((int)$req['student_id'], (int)$req['login_session_id'], 'EARLY_EXIT_REQUEST_VIEWED', (int)$user['id'], "Request #{$requestId} viewed.");
        }

        $stuStmt = $db->prepare("
            SELECT s.id, s.name, s.register_number, d.name AS department_name, c.name AS program_name,
                   ay.year_name, sem.semester_name, sec.name AS section_name
            FROM students s
            JOIN departments d ON s.department_id = d.id
            JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN semesters sem ON sec.semester_id = sem.id
            WHERE s.id = ?
        ");
        $stuStmt->execute([(int)$req['student_id']]);
        $student = $stuStmt->fetch(PDO::FETCH_ASSOC);

        $sess = $db->query("SELECT * FROM student_login_sessions WHERE id = " . (int)$req['login_session_id'])->fetch(PDO::FETCH_ASSOC);
        $elapsed = $sess ? max(0, time() - strtotime($sess['login_at'])) : 0;
        $rem = $sess ? max(0, (int)$sess['minimum_duration_seconds'] - $elapsed) : 0;

        $msgs = $db->prepare("SELECT id, sender_role, message_text, is_pin_delivery, created_at FROM student_early_exit_messages WHERE request_id = ? ORDER BY id ASC");
        $msgs->execute([$requestId]);

        $reqFresh = $db->query("SELECT * FROM student_early_exit_requests WHERE id = {$requestId}")->fetch(PDO::FETCH_ASSOC);

        return [
            'request'                    => $reqFresh,
            'student'                    => $student,
            'session'                    => $sess,
            'current_duration_seconds'   => $elapsed,
            'remaining_required_seconds' => $rem,
            'messages'                   => $msgs->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    public static function generateAndSendPin(int $requestId, array $user): array
    {
        $db = getDBConnection();
        $req = self::assertCanManageRequest($db, $requestId, $user);

        if (in_array($req['request_status'], ['COMPLETED', 'REJECTED'], true)) {
            throw new Exception("This request is already {$req['request_status']}.");
        }

        $policy = self::getPolicy();
        $expiryMins = (int)$policy['pin_expiry_minutes'];
        $maxAttempts = (int)$policy['max_pin_attempts'];

        $plainPin = (string)random_int(1000, 9999);
        $pinHash = password_hash($plainPin, PASSWORD_DEFAULT);
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiryMins * 60));
        $mentorId = (int)($user['faculty_id'] ?: $req['mentor_id']);
        $studentId = (int)$req['student_id'];
        $loginSessId = (int)$req['login_session_id'];

        $privateMsg = "Your early logout authorization PIN is: {$plainPin}.\n\nThis PIN is valid for {$expiryMins} minutes and can be used once. Enter it in the Early Logout popup to log out before completing 15 minutes.";

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE student_early_exit_pins SET pin_status = 'REVOKED' WHERE request_id = ? AND pin_status = 'ACTIVE'")
               ->execute([$requestId]);

            $db->prepare("
                INSERT INTO student_early_exit_pins
                (request_id, student_id, login_session_id, mentor_id, pin_hash, expires_at, attempts, max_attempts, pin_status)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, 'ACTIVE')
            ")->execute([$requestId, $studentId, $loginSessId, $mentorId, $pinHash, $expiresAt, $maxAttempts]);

            $db->prepare("
                INSERT INTO student_early_exit_messages
                (request_id, student_id, mentor_id, sender_role, sender_user_id, message_text, is_pin_delivery)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ")->execute([$requestId, $studentId, $mentorId, $user['role_name'] ?? 'Faculty', (int)$user['id'], $privateMsg]);

            $db->prepare("
                UPDATE student_early_exit_requests
                SET request_status = 'PIN_SENT', viewed_at = COALESCE(viewed_at, NOW()), pin_sent_at = NOW()
                WHERE id = ?
            ")->execute([$requestId]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        try {
            $stuUserId = (int)$db->query("SELECT user_id FROM students WHERE id = {$studentId}")->fetchColumn();
            if ($stuUserId) {
                NotificationService::notifyUser(
                    $stuUserId,
                    'Early Logout PIN Sent',
                    'Your mentor sent a 4-digit early logout authorization PIN in your private messages.',
                    'info',
                    'EARLY_EXIT_PIN_SENT',
                    '/edu/student/dashboard.php'
                );
            }
        } catch (Throwable $e) {}

        self::logAudit($studentId, $loginSessId, 'EARLY_EXIT_PIN_GENERATED', (int)$user['id'], "4-digit PIN generated for request #{$requestId} (expires {$expiresAt}).");

        return [
            'request_id'     => $requestId,
            'pin'            => $plainPin,
            'expires_at'     => $expiresAt,
            'expiry_minutes' => $expiryMins,
            'request_status' => 'PIN_SENT',
        ];
    }

    public static function rejectRequest(int $requestId, array $user, string $reason = ''): array
    {
        $db = getDBConnection();
        $req = self::assertCanManageRequest($db, $requestId, $user);

        if ($req['request_status'] === 'COMPLETED') {
            throw new Exception("Cannot reject a completed request.");
        }

        $reason = trim($reason) ?: 'Rejected by assigned mentor.';
        $studentId = (int)$req['student_id'];
        $mentorId = (int)($user['faculty_id'] ?: $req['mentor_id']);

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE student_early_exit_pins SET pin_status = 'REVOKED' WHERE request_id = ? AND pin_status = 'ACTIVE'")
               ->execute([$requestId]);
            $db->prepare("UPDATE student_early_exit_requests SET request_status = 'REJECTED', rejection_reason = ?, rejected_at = NOW() WHERE id = ?")
               ->execute([$reason, $requestId]);
            $db->prepare("
                INSERT INTO student_early_exit_messages
                (request_id, student_id, mentor_id, sender_role, sender_user_id, message_text, is_pin_delivery)
                VALUES (?, ?, ?, ?, ?, ?, 0)
            ")->execute([$requestId, $studentId, $mentorId, $user['role_name'] ?? 'Faculty', (int)$user['id'], "Early logout request rejected: {$reason}"]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        self::logAudit($studentId, (int)$req['login_session_id'], 'EARLY_EXIT_REJECTED', (int)$user['id'], "Request #{$requestId} rejected: {$reason}");
        return ['request_id' => $requestId, 'request_status' => 'REJECTED', 'reason' => $reason];
    }

    public static function verifyPinAndAuthorizeLogout(int $studentId, string $providedPin, ?int $sessionRowId = null): array
    {
        $providedPin = trim($providedPin);
        if (!preg_match('/^\d{4}$/', $providedPin)) {
            throw new Exception("Please enter a valid 4-digit numeric authorization PIN.");
        }

        $db = getDBConnection();
        $sess = self::resolveActiveSession($db, $studentId, $sessionRowId);
        if (!$sess) {
            throw new Exception("No active login session found.");
        }
        $sessId = (int)$sess['id'];

        $reqStmt = $db->prepare("
            SELECT * FROM student_early_exit_requests
            WHERE student_id = ? AND login_session_id = ? AND request_status IN ('PIN_GENERATED', 'PIN_SENT')
            ORDER BY id DESC LIMIT 1
        ");
        $reqStmt->execute([$studentId, $sessId]);
        $req = $reqStmt->fetch(PDO::FETCH_ASSOC);
        if (!$req) {
            throw new Exception("No active early logout PIN request found for this login session.");
        }

        $pinStmt = $db->prepare("
            SELECT * FROM student_early_exit_pins
            WHERE request_id = ? AND student_id = ? AND login_session_id = ? AND pin_status = 'ACTIVE'
            ORDER BY id DESC LIMIT 1
        ");
        $pinStmt->execute([(int)$req['id'], $studentId, $sessId]);
        $pinRow = $pinStmt->fetch(PDO::FETCH_ASSOC);

        if (!$pinRow) {
            throw new Exception("No active PIN found or PIN has already been used.");
        }
        if ($pinRow['used_at'] !== null) {
            throw new Exception("This authorization PIN has already been used.");
        }
        if (strtotime($pinRow['expires_at']) < time()) {
            $db->prepare("UPDATE student_early_exit_pins SET pin_status = 'EXPIRED' WHERE id = ?")->execute([(int)$pinRow['id']]);
            $db->prepare("UPDATE student_early_exit_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$req['id']]);
            self::logAudit($studentId, $sessId, 'EARLY_EXIT_PIN_EXPIRED', null, "PIN expired for request #{$req['id']}.");
            throw new Exception("This PIN has expired. Please request a new PIN from your mentor.");
        }
        if ((int)$pinRow['attempts'] >= (int)$pinRow['max_attempts']) {
            $db->prepare("UPDATE student_early_exit_pins SET pin_status = 'LOCKED_ATTEMPTS' WHERE id = ?")->execute([(int)$pinRow['id']]);
            $db->prepare("UPDATE student_early_exit_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$req['id']]);
            throw new Exception("Maximum failed PIN attempts reached. Please request a new PIN.");
        }

        if (!password_verify($providedPin, $pinRow['pin_hash'])) {
            $newAttempts = (int)$pinRow['attempts'] + 1;
            $newStatus = ($newAttempts >= (int)$pinRow['max_attempts']) ? 'LOCKED_ATTEMPTS' : 'ACTIVE';
            $db->prepare("UPDATE student_early_exit_pins SET attempts = ?, pin_status = ? WHERE id = ?")
               ->execute([$newAttempts, $newStatus, (int)$pinRow['id']]);
            if ($newStatus === 'LOCKED_ATTEMPTS') {
                $db->prepare("UPDATE student_early_exit_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$req['id']]);
            }
            self::logAudit($studentId, $sessId, 'EARLY_EXIT_PIN_FAILED', null, "Incorrect PIN attempt {$newAttempts}/{$pinRow['max_attempts']}.");
            $rem = max(0, (int)$pinRow['max_attempts'] - $newAttempts);
            throw new Exception($rem > 0 ? "Incorrect PIN. {$rem} attempt(s) remaining." : "Maximum failed attempts reached. Please request a new PIN.");
        }

        $elapsed = max(0, time() - strtotime($sess['login_at']));

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE student_early_exit_pins SET pin_status = 'USED', used_at = NOW() WHERE id = ?")
               ->execute([(int)$pinRow['id']]);

            $db->prepare("UPDATE student_early_exit_requests SET request_status = 'COMPLETED', completed_at = NOW() WHERE id = ?")
               ->execute([(int)$req['id']]);

            $db->prepare("
                UPDATE student_login_sessions
                SET logout_at = NOW(), duration_seconds = ?, actual_duration_seconds = ?,
                    session_status = 'COMPLETED_NORMAL', exit_method = 'MENTOR_PIN_APPROVED'
                WHERE id = ?
            ")->execute([$elapsed, $elapsed, $sessId]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        self::logAudit($studentId, $sessId, 'EARLY_EXIT_APPROVED_BY_PIN', (int)$pinRow['mentor_id'], "Early logout authorized via mentor PIN for request #{$req['id']}.");

        return [
            'authorized'  => true,
            'exit_method' => 'MENTOR_PIN_APPROVED',
            'request_id'  => (int)$req['id'],
        ];
    }

    public static function getHodMonitoringData(array $user): array
    {
        if (strcasecmp($user['role_name'] ?? '', 'Admin') !== 0) {
            throw new Exception("Forbidden: Only HOD / Admin can view exit restriction monitoring.");
        }
        $db = getDBConnection();

        $requests = $db->query("
            SELECT r.*, s.name AS student_name, s.register_number, f.name AS mentor_name,
                   sls.login_at, sls.logout_at, sls.exit_method, sls.actual_duration_seconds
            FROM student_early_exit_requests r
            JOIN students s ON r.student_id = s.id
            JOIN faculty f ON r.mentor_id = f.id
            JOIN student_login_sessions sls ON r.login_session_id = sls.id
            ORDER BY r.id DESC
            LIMIT 100
        ")->fetchAll(PDO::FETCH_ASSOC);

        $audits = $db->query("
            SELECT a.*, s.name AS student_name, s.register_number
            FROM student_early_exit_audit a
            JOIN students s ON a.student_id = s.id
            ORDER BY a.id DESC
            LIMIT 100
        ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'policy'   => self::getPolicy(),
            'requests' => $requests,
            'audits'   => $audits,
        ];
    }
}
