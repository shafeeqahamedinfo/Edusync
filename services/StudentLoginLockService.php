<?php
/**
 * StudentLoginLockService
 * Implements Student 15-Minute Login Lock & Mentor-Generated 4-Digit Unlock PIN:
 * - Server-side login timer & explicit early-logout detection
 * - Persistent database lock across browsers/cookies
 * - Assigned mentor unlock request & private messaging delivery
 * - Cryptographically secure 4-digit PIN (random_int + password_hash, single-use, 10-min expiry, max 5 attempts)
 * - HOD policy configuration & institution-wide monitoring
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class StudentLoginLockService
{
    public const DEFAULT_REQUEST_MESSAGE = "Dear Mentor, I logged out of my EduSync account before completing the required 15-minute login period. Please generate a 4-digit unlock PIN to allow me to log in again.";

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
            throw new Exception("Forbidden: Only HOD / Admin can configure Student Login Lock settings.");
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

    public static function logAudit(int $studentId, string $action, ?int $performedBy, string $description): void
    {
        try {
            $db = getDBConnection();
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $db->prepare("
                INSERT INTO student_login_lock_audit (student_id, action, performed_by, description, ip_address)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([$studentId, $action, $performedBy, $description, $ip]);
        } catch (Throwable $e) {
            // Non-blocking audit
        }
    }

    public static function isStudentLocked(int $studentId): bool
    {
        $policy = self::getPolicy();
        if ((int)$policy['is_enabled'] !== 1) {
            return false;
        }
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT lock_status FROM student_login_locks WHERE student_id = ?");
        $stmt->execute([$studentId]);
        return $stmt->fetchColumn() === 'LOCKED_PENDING_MENTOR_PIN';
    }

    public static function getAssignedMentorForStudent(int $studentId): ?array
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

    public static function recordStudentLogin(int $studentId, ?string $phpSessionId = null): array
    {
        if (self::isStudentLocked($studentId)) {
            throw new Exception("Student account is temporarily locked pending mentor unlock PIN.");
        }

        $db = getDBConnection();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        // Close any stale ACTIVE sessions without locking (ordinary expiry/disconnection)
        $db->prepare("
            UPDATE student_login_sessions
            SET session_status = 'EXPIRED_OR_DISCONNECTED'
            WHERE student_id = ? AND session_status = 'ACTIVE'
        ")->execute([$studentId]);

        $ins = $db->prepare("
            INSERT INTO student_login_sessions (student_id, php_session_id, login_at, session_status, ip_address)
            VALUES (?, ?, NOW(), 'ACTIVE', ?)
        ");
        $ins->execute([$studentId, $phpSessionId, $ip]);
        $sessId = (int)$db->lastInsertId();

        $policy = self::getPolicy();
        self::logAudit($studentId, 'STUDENT_LOGIN_TIMER_STARTED', null, "Login session #{$sessId} started (required: {$policy['min_login_minutes']}m).");

        return [
            'login_session_id'  => $sessId,
            'min_login_minutes' => (int)$policy['min_login_minutes'],
        ];
    }

    /**
     * Handle EXPLICIT student logout (distinguished from network drop or session timeout).
     */
    public static function handleExplicitStudentLogout(int $studentId, ?string $phpSessionId = null, bool $isAdminForced = false, ?int $overrideNowTs = null): array
    {
        $db = getDBConnection();
        $policy = self::getPolicy();

        $stmt = $db->prepare("
            SELECT * FROM student_login_sessions
            WHERE student_id = ? AND session_status = 'ACTIVE'
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$studentId]);
        $activeSess = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$activeSess) {
            return ['locked' => false, 'reason' => 'No active login session found.'];
        }

        $nowTs = $overrideNowTs ?? time();
        $nowSql = date('Y-m-d H:i:s', $nowTs);
        $loginTs = strtotime($activeSess['login_at']);
        $durationSec = max(0, $nowTs - $loginTs);
        $requiredSec = ((int)$policy['min_login_minutes']) * 60;

        if ($isAdminForced) {
            $db->prepare("
                UPDATE student_login_sessions
                SET logout_at = ?, duration_seconds = ?, session_status = 'ADMIN_FORCED'
                WHERE id = ?
            ")->execute([$nowSql, $durationSec, (int)$activeSess['id']]);
            return ['locked' => false, 'reason' => 'Administrator-forced logout does not lock account.'];
        }

        if ((int)$policy['is_enabled'] !== 1 || $durationSec >= $requiredSec) {
            $db->prepare("
                UPDATE student_login_sessions
                SET logout_at = ?, duration_seconds = ?, session_status = 'COMPLETED_NORMAL'
                WHERE id = ?
            ")->execute([$nowSql, $durationSec, (int)$activeSess['id']]);
            self::logAudit($studentId, 'STUDENT_NORMAL_LOGOUT', null, "Logged out after {$durationSec}s (required {$requiredSec}s).");
            return ['locked' => false, 'duration_seconds' => $durationSec];
        }

        // Early logout (< required 15 minutes): Activate lock!
        $mins = round($durationSec / 60, 1);
        $reason = "Early logout after {$mins} min (required {$policy['min_login_minutes']} min).";

        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE student_login_sessions
                SET logout_at = ?, duration_seconds = ?, session_status = 'LOCKED_EARLY_LOGOUT'
                WHERE id = ?
            ")->execute([$nowSql, $durationSec, (int)$activeSess['id']]);

            $db->prepare("
                INSERT INTO student_login_locks
                (student_id, lock_status, lock_reason, last_login_at, early_logout_at, actual_duration_seconds, locked_at, unlocked_at)
                VALUES (?, 'LOCKED_PENDING_MENTOR_PIN', ?, ?, ?, ?, ?, NULL)
                ON DUPLICATE KEY UPDATE
                    lock_status = 'LOCKED_PENDING_MENTOR_PIN',
                    lock_reason = VALUES(lock_reason),
                    last_login_at = VALUES(last_login_at),
                    early_logout_at = VALUES(early_logout_at),
                    actual_duration_seconds = VALUES(actual_duration_seconds),
                    locked_at = VALUES(locked_at),
                    unlocked_at = NULL
            ")->execute([$studentId, $reason, $activeSess['login_at'], $nowSql, $durationSec, $nowSql]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        self::logAudit($studentId, 'EARLY_LOGOUT_LOCKED', null, $reason);

        return [
            'locked'           => true,
            'duration_seconds' => $durationSec,
            'required_seconds' => $requiredSec,
            'reason'           => $reason,
        ];
    }

    /**
     * Get locked student's full lock state, assigned mentor, latest request, and private messages.
     */
    public static function getStudentLockState(int $studentId): array
    {
        $db = getDBConnection();
        $policy = self::getPolicy();

        $stuStmt = $db->prepare("
            SELECT s.id, s.user_id, s.name, s.register_number, s.email,
                   d.name AS department_name, c.name AS program_name,
                   ay.year_name, sem.semester_name, sec.name AS section_name
            FROM students s
            JOIN departments d ON s.department_id = d.id
            JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN semesters sem ON sec.semester_id = sem.id
            WHERE s.id = ?
        ");
        $stuStmt->execute([$studentId]);
        $student = $stuStmt->fetch(PDO::FETCH_ASSOC);

        $lockStmt = $db->prepare("SELECT * FROM student_login_locks WHERE student_id = ?");
        $lockStmt->execute([$studentId]);
        $lock = $lockStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $mentor = self::getAssignedMentorForStudent($studentId);

        $reqStmt = $db->prepare("
            SELECT r.*, f.name AS mentor_name
            FROM student_unlock_requests r
            JOIN faculty f ON r.mentor_id = f.id
            WHERE r.student_id = ?
            ORDER BY r.id DESC LIMIT 1
        ");
        $reqStmt->execute([$studentId]);
        $latestReq = $reqStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $messages = [];
        $activePinInfo = null;
        if ($latestReq) {
            $msgStmt = $db->prepare("
                SELECT id, sender_role, message_text, is_pin_delivery, created_at
                FROM student_unlock_messages
                WHERE unlock_request_id = ?
                ORDER BY id ASC
            ");
            $msgStmt->execute([(int)$latestReq['id']]);
            $messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC);

            $pinStmt = $db->prepare("
                SELECT id, expires_at, attempts, max_attempts, pin_status, created_at
                FROM student_unlock_pins
                WHERE unlock_request_id = ?
                ORDER BY id DESC LIMIT 1
            ");
            $pinStmt->execute([(int)$latestReq['id']]);
            $activePinInfo = $pinStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        return [
            'is_locked'       => ($lock && $lock['lock_status'] === 'LOCKED_PENDING_MENTOR_PIN'),
            'student'         => $student,
            'lock'            => $lock,
            'mentor'          => $mentor,
            'latest_request'  => $latestReq,
            'messages'        => $messages,
            'active_pin_info' => $activePinInfo,
            'policy'          => $policy,
        ];
    }

    /**
     * Student submits an unlock PIN request to their assigned mentor.
     */
    public static function submitUnlockRequest(int $studentId, ?string $customMessage = null): array
    {
        $db = getDBConnection();
        $policy = self::getPolicy();

        if (!self::isStudentLocked($studentId)) {
            throw new Exception("Your account is not currently locked.");
        }

        $mentor = self::getAssignedMentorForStudent($studentId);
        if (!$mentor) {
            throw new Exception("No active mentor is assigned to your account. Please contact your HOD / Administrator for recovery.");
        }

        // Check cooldown & duplicate open requests
        $openStmt = $db->prepare("
            SELECT * FROM student_unlock_requests
            WHERE student_id = ?
            ORDER BY id DESC LIMIT 1
        ");
        $openStmt->execute([$studentId]);
        $lastReq = $openStmt->fetch(PDO::FETCH_ASSOC);

        if ($lastReq) {
            $openStatuses = ['REQUESTED', 'VIEWED_BY_MENTOR', 'PIN_GENERATED', 'PIN_SENT'];
            if (in_array($lastReq['request_status'], $openStatuses, true)) {
                // Check if an active PIN has expired
                $pinChk = $db->prepare("SELECT id, expires_at, pin_status FROM student_unlock_pins WHERE unlock_request_id = ? ORDER BY id DESC LIMIT 1");
                $pinChk->execute([(int)$lastReq['id']]);
                $pRow = $pinChk->fetch(PDO::FETCH_ASSOC);
                $isExpiredPin = ($pRow && ($pRow['pin_status'] === 'EXPIRED' || $pRow['pin_status'] === 'LOCKED_ATTEMPTS' || strtotime($pRow['expires_at']) < time()));

                if (!$isExpiredPin) {
                    $elapsed = time() - strtotime($lastReq['requested_at']);
                    if ($elapsed < (int)$policy['request_cooldown_seconds']) {
                        $wait = (int)$policy['request_cooldown_seconds'] - $elapsed;
                        throw new Exception("Please wait {$wait}s before submitting another PIN request.");
                    }
                    throw new Exception("An unlock request (#{$lastReq['id']}) is already {$lastReq['request_status']}. Check your request status or mentor messages.");
                } else {
                    // Mark stale request as EXPIRED so student can request a new one
                    $db->prepare("UPDATE student_unlock_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$lastReq['id']]);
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
        $stuUserStmt = $db->prepare("SELECT user_id, name, register_number FROM students WHERE id = ?");
        $stuUserStmt->execute([$studentId]);
        $stuRow = $stuUserStmt->fetch(PDO::FETCH_ASSOC);
        $stuUserId = (int)($stuRow['user_id'] ?? 0);

        $db->beginTransaction();
        try {
            $ins = $db->prepare("
                INSERT INTO student_unlock_requests (student_id, mentor_id, request_message, request_status, requested_at)
                VALUES (?, ?, ?, 'REQUESTED', NOW())
            ");
            $ins->execute([$studentId, (int)$mentor['mentor_id'], $msgText]);
            $reqId = (int)$db->lastInsertId();

            $db->prepare("UPDATE student_login_locks SET unlock_request_id = ? WHERE student_id = ?")
               ->execute([$reqId, $studentId]);

            $db->prepare("
                INSERT INTO student_unlock_messages (unlock_request_id, student_id, mentor_id, sender_role, sender_user_id, message_text, is_pin_delivery)
                VALUES (?, ?, ?, 'Student', ?, ?, 0)
            ")->execute([$reqId, $studentId, (int)$mentor['mentor_id'], $stuUserId, $msgText]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Notify assigned mentor (no PIN in notification)
        try {
            NotificationService::notifyUser(
                (int)$mentor['mentor_user_id'],
                'Student Login Unlock Request',
                "{$stuRow['name']} ({$stuRow['register_number']}) logged out before 15 minutes and requested a 4-digit unlock PIN.",
                'warning',
                'MENTOR_UNLOCK_REQUEST',
                '/edu/faculty/mentor.php'
            );
        } catch (Throwable $e) {}

        self::logAudit($studentId, 'UNLOCK_REQUEST_SUBMITTED', $stuUserId, "Unlock request #{$reqId} sent to mentor ID {$mentor['mentor_id']}.");

        return self::getStudentLockState($studentId);
    }

    /**
     * Mentor Dashboard: List unlock requests for assigned mentees (or all for Admin/HOD).
     */
    public static function getMentorUnlockRequests(int $mentorFacultyId, array $user): array
    {
        $db = getDBConnection();
        $isAdmin = strcasecmp($user['role_name'] ?? '', 'Admin') === 0;

        $where = $isAdmin ? '' : 'WHERE r.mentor_id = ?';
        $params = $isAdmin ? [] : [$mentorFacultyId];

        $stmt = $db->prepare("
            SELECT r.*, s.name AS student_name, s.register_number,
                   d.name AS department_name, c.name AS program_name,
                   ay.year_name, sem.semester_name, sec.name AS section_name,
                   l.lock_status, l.lock_reason, l.last_login_at, l.early_logout_at, l.actual_duration_seconds,
                   f.name AS mentor_name
            FROM student_unlock_requests r
            JOIN students s ON r.student_id = s.id
            JOIN departments d ON s.department_id = d.id
            JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON sec.academic_year_id = ay.id
            LEFT JOIN semesters sem ON sec.semester_id = sem.id
            LEFT JOIN student_login_locks l ON l.student_id = r.student_id
            JOIN faculty f ON r.mentor_id = f.id
            {$where}
            ORDER BY r.id DESC
            LIMIT 100
        ");
        $stmt->execute($params);
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $pendingCount = 0;
        foreach ($requests as $rq) {
            if (in_array($rq['request_status'], ['REQUESTED', 'VIEWED_BY_MENTOR'], true)) {
                $pendingCount++;
            }
        }

        return [
            'pending_count' => $pendingCount,
            'requests'      => $requests,
        ];
    }

    /**
     * Authorize mentor or Admin for a specific unlock request.
     */
    private static function assertCanManageRequest(PDO $db, int $requestId, array $user): array
    {
        $stmt = $db->prepare("SELECT * FROM student_unlock_requests WHERE id = ?");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$req) {
            throw new Exception("Unlock request not found.");
        }

        $role = $user['role_name'] ?? '';
        if (strcasecmp($role, 'Admin') === 0) {
            return $req;
        }
        if (strcasecmp($role, 'Faculty') !== 0) {
            throw new Exception("Forbidden: Only the assigned mentor or Admin can manage unlock requests.");
        }
        $facultyId = (int)($user['faculty_id'] ?? 0);
        // Verify both request mentor_id and active mentor_assignments
        $assigned = self::getAssignedMentorForStudent((int)$req['student_id']);
        $isAssigned = $facultyId > 0 && ((int)$req['mentor_id'] === $facultyId || ($assigned && (int)$assigned['mentor_id'] === $facultyId));
        if (!$isAssigned) {
            throw new Exception("Forbidden: You are not the assigned mentor for this student.");
        }
        return $req;
    }

    /**
     * Mentor views an unlock request (transitions REQUESTED -> VIEWED_BY_MENTOR).
     */
    public static function viewUnlockRequest(int $requestId, array $user): array
    {
        $db = getDBConnection();
        $req = self::assertCanManageRequest($db, $requestId, $user);

        if ($req['request_status'] === 'REQUESTED') {
            $db->prepare("UPDATE student_unlock_requests SET request_status = 'VIEWED_BY_MENTOR', viewed_at = NOW() WHERE id = ?")
               ->execute([$requestId]);
            self::logAudit((int)$req['student_id'], 'UNLOCK_REQUEST_VIEWED', (int)$user['id'], "Request #{$requestId} viewed by mentor.");
        }

        return self::getStudentLockState((int)$req['student_id']);
    }

    /**
     * Mentor generates a secure 4-digit PIN and sends it through the private EduSync message conversation.
     */
    public static function generateAndSendUnlockPin(int $requestId, array $user): array
    {
        $db = getDBConnection();
        $req = self::assertCanManageRequest($db, $requestId, $user);

        if (in_array($req['request_status'], ['COMPLETED', 'REJECTED'], true)) {
            throw new Exception("This unlock request is already {$req['request_status']}.");
        }

        $policy = self::getPolicy();
        $expiryMins = (int)$policy['pin_expiry_minutes'];
        $maxAttempts = (int)$policy['max_pin_attempts'];

        $plainPin = (string)random_int(1000, 9999);
        $pinHash = password_hash($plainPin, PASSWORD_DEFAULT);
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiryMins * 60));
        $mentorId = (int)($user['faculty_id'] ?: $req['mentor_id']);
        $studentId = (int)$req['student_id'];

        $privateMsg = "Your mentor has generated your EduSync account unlock PIN.\n\nUnlock PIN: {$plainPin}\n\nThis PIN expires in {$expiryMins} minutes and can only be used once. Enter it on the EduSync login screen to unlock your account.";

        $db->beginTransaction();
        try {
            // Only one active PIN per unlock request
            $db->prepare("UPDATE student_unlock_pins SET pin_status = 'REVOKED' WHERE unlock_request_id = ? AND pin_status = 'ACTIVE'")
               ->execute([$requestId]);

            $db->prepare("
                INSERT INTO student_unlock_pins
                (unlock_request_id, student_id, mentor_id, pin_hash, expires_at, attempts, max_attempts, pin_status)
                VALUES (?, ?, ?, ?, ?, 0, ?, 'ACTIVE')
            ")->execute([$requestId, $studentId, $mentorId, $pinHash, $expiresAt, $maxAttempts]);

            $db->prepare("
                INSERT INTO student_unlock_messages
                (unlock_request_id, student_id, mentor_id, sender_role, sender_user_id, message_text, is_pin_delivery)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ")->execute([$requestId, $studentId, $mentorId, $user['role_name'] ?? 'Faculty', (int)$user['id'], $privateMsg]);

            $db->prepare("
                UPDATE student_unlock_requests
                SET request_status = 'PIN_SENT',
                    viewed_at = COALESCE(viewed_at, NOW()),
                    pin_generated_at = NOW(),
                    pin_sent_at = NOW()
                WHERE id = ?
            ")->execute([$requestId]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Notify student privately without exposing PIN in notification text
        try {
            $stuUserId = (int)$db->query("SELECT user_id FROM students WHERE id = {$studentId}")->fetchColumn();
            if ($stuUserId) {
                NotificationService::notifyUser(
                    $stuUserId,
                    'Unlock PIN Sent by Mentor',
                    'Your mentor has sent a 4-digit unlock PIN to your private unlock message conversation.',
                    'info',
                    'MENTOR_UNLOCK_PIN_SENT',
                    '/edu/login.php?locked=1'
                );
            }
        } catch (Throwable $e) {}

        // Never log the plain PIN in audit logs
        self::logAudit($studentId, 'PIN_GENERATED_AND_SENT', (int)$user['id'], "4-digit unlock PIN generated & sent privately for request #{$requestId} (expires {$expiresAt}).");

        return [
            'request_id'     => $requestId,
            'student_id'     => $studentId,
            'pin'            => $plainPin, // Returned ONLY to the authorized mentor in this response
            'expires_at'     => $expiresAt,
            'expiry_minutes' => $expiryMins,
            'request_status' => 'PIN_SENT',
        ];
    }

    /**
     * Mentor rejects an unlock request. Account remains locked.
     */
    public static function rejectUnlockRequest(int $requestId, array $user, string $reason = ''): array
    {
        $db = getDBConnection();
        $req = self::assertCanManageRequest($db, $requestId, $user);

        if ($req['request_status'] === 'COMPLETED') {
            throw new Exception("Cannot reject an already completed request.");
        }

        $reason = trim($reason) ?: 'Rejected by assigned mentor.';
        $studentId = (int)$req['student_id'];
        $mentorId = (int)($user['faculty_id'] ?: $req['mentor_id']);

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE student_unlock_pins SET pin_status = 'REVOKED' WHERE unlock_request_id = ? AND pin_status = 'ACTIVE'")
               ->execute([$requestId]);

            $db->prepare("
                UPDATE student_unlock_requests
                SET request_status = 'REJECTED', rejection_reason = ?, rejected_at = NOW()
                WHERE id = ?
            ")->execute([$reason, $requestId]);

            $db->prepare("
                INSERT INTO student_unlock_messages
                (unlock_request_id, student_id, mentor_id, sender_role, sender_user_id, message_text, is_pin_delivery)
                VALUES (?, ?, ?, ?, ?, ?, 0)
            ")->execute([$requestId, $studentId, $mentorId, $user['role_name'] ?? 'Faculty', (int)$user['id'], "Unlock request rejected: {$reason}"]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        self::logAudit($studentId, 'UNLOCK_REQUEST_REJECTED', (int)$user['id'], "Request #{$requestId} rejected: {$reason}");

        return ['request_id' => $requestId, 'request_status' => 'REJECTED', 'reason' => $reason];
    }

    /**
     * Student verifies the 4-digit mentor unlock PIN on the locked login screen.
     */
    public static function verifyUnlockPin(int $studentId, string $providedPin): array
    {
        $providedPin = trim($providedPin);
        if (!preg_match('/^\d{4}$/', $providedPin)) {
            throw new Exception("Please enter a valid 4-digit numeric unlock PIN.");
        }

        $db = getDBConnection();
        if (!self::isStudentLocked($studentId)) {
            throw new Exception("Account is not locked.");
        }

        $reqStmt = $db->prepare("
            SELECT * FROM student_unlock_requests
            WHERE student_id = ? AND request_status IN ('PIN_GENERATED', 'PIN_SENT')
            ORDER BY id DESC LIMIT 1
        ");
        $reqStmt->execute([$studentId]);
        $req = $reqStmt->fetch(PDO::FETCH_ASSOC);
        if (!$req) {
            throw new Exception("No active unlock PIN request found. Please request an unlock PIN from your mentor.");
        }

        $pinStmt = $db->prepare("
            SELECT * FROM student_unlock_pins
            WHERE unlock_request_id = ? AND student_id = ? AND pin_status = 'ACTIVE'
            ORDER BY id DESC LIMIT 1
        ");
        $pinStmt->execute([(int)$req['id'], $studentId]);
        $pinRow = $pinStmt->fetch(PDO::FETCH_ASSOC);

        if (!$pinRow) {
            throw new Exception("No active PIN found or PIN was already used/revoked. Please request a new PIN.");
        }
        if ($pinRow['used_at'] !== null) {
            throw new Exception("This unlock PIN has already been used.");
        }
        if (strtotime($pinRow['expires_at']) < time()) {
            $db->prepare("UPDATE student_unlock_pins SET pin_status = 'EXPIRED' WHERE id = ?")->execute([(int)$pinRow['id']]);
            $db->prepare("UPDATE student_unlock_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$req['id']]);
            self::logAudit($studentId, 'PIN_EXPIRED', null, "Unlock PIN expired for request #{$req['id']}.");
            throw new Exception("This unlock PIN has expired. Please request a new PIN from your mentor.");
        }
        if ((int)$pinRow['attempts'] >= (int)$pinRow['max_attempts']) {
            $db->prepare("UPDATE student_unlock_pins SET pin_status = 'LOCKED_ATTEMPTS' WHERE id = ?")->execute([(int)$pinRow['id']]);
            $db->prepare("UPDATE student_unlock_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$req['id']]);
            throw new Exception("Maximum failed PIN attempts reached. Please request a new PIN from your mentor.");
        }

        if (!password_verify($providedPin, $pinRow['pin_hash'])) {
            $newAttempts = (int)$pinRow['attempts'] + 1;
            $newStatus = ($newAttempts >= (int)$pinRow['max_attempts']) ? 'LOCKED_ATTEMPTS' : 'ACTIVE';
            $db->prepare("UPDATE student_unlock_pins SET attempts = ?, pin_status = ? WHERE id = ?")
               ->execute([$newAttempts, $newStatus, (int)$pinRow['id']]);
            if ($newStatus === 'LOCKED_ATTEMPTS') {
                $db->prepare("UPDATE student_unlock_requests SET request_status = 'EXPIRED' WHERE id = ?")->execute([(int)$req['id']]);
            }
            self::logAudit($studentId, 'PIN_VERIFY_FAILED', null, "Incorrect PIN attempt {$newAttempts}/{$pinRow['max_attempts']} for request #{$req['id']}.");
            $remaining = max(0, (int)$pinRow['max_attempts'] - $newAttempts);
            throw new Exception($remaining > 0
                ? "Incorrect unlock PIN. {$remaining} attempt(s) remaining."
                : "Maximum failed PIN attempts reached. Please request a new PIN from your mentor.");
        }

        // Valid PIN: unlock account transactionally
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE student_unlock_pins SET pin_status = 'USED', used_at = NOW() WHERE id = ?")
               ->execute([(int)$pinRow['id']]);

            $db->prepare("UPDATE student_unlock_requests SET request_status = 'COMPLETED', completed_at = NOW() WHERE id = ?")
               ->execute([(int)$req['id']]);

            $db->prepare("UPDATE student_login_locks SET lock_status = 'UNLOCKED', unlocked_at = NOW() WHERE student_id = ?")
               ->execute([$studentId]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        self::logAudit($studentId, 'ACCOUNT_UNLOCKED', null, "Account unlocked via mentor PIN for request #{$req['id']}.");

        return [
            'unlocked'   => true,
            'student_id' => $studentId,
            'request_id' => (int)$req['id'],
            'message'    => 'Account unlocked successfully. Please sign in with your password.',
        ];
    }

    /**
     * HOD / Admin Institution-Wide Login Lock Monitoring.
     */
    public static function getHodMonitoringData(array $user): array
    {
        if (strcasecmp($user['role_name'] ?? '', 'Admin') !== 0) {
            throw new Exception("Forbidden: Only HOD / Admin can view login lock monitoring.");
        }
        $db = getDBConnection();

        $locked = $db->query("
            SELECT l.*, s.name AS student_name, s.register_number, d.code AS department_code, sec.name AS section_name
            FROM student_login_locks l
            JOIN students s ON l.student_id = s.id
            JOIN departments d ON s.department_id = d.id
            JOIN sections sec ON s.section_id = sec.id
            WHERE l.lock_status = 'LOCKED_PENDING_MENTOR_PIN'
            ORDER BY l.locked_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $requests = $db->query("
            SELECT r.*, s.name AS student_name, s.register_number, f.name AS mentor_name
            FROM student_unlock_requests r
            JOIN students s ON r.student_id = s.id
            JOIN faculty f ON r.mentor_id = f.id
            ORDER BY r.id DESC
            LIMIT 100
        ")->fetchAll(PDO::FETCH_ASSOC);

        $audits = $db->query("
            SELECT a.*, s.name AS student_name, s.register_number
            FROM student_login_lock_audit a
            JOIN students s ON a.student_id = s.id
            ORDER BY a.id DESC
            LIMIT 100
        ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'policy'          => self::getPolicy(),
            'locked_students' => $locked,
            'requests'        => $requests,
            'audits'          => $audits,
        ];
    }
}
