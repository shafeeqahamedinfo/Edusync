<?php
/**
 * ReminderService
 * Generates and processes timetable-based alarms, attendance alerts, and academic reminders.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class ReminderService {

    /**
     * Generate class reminders for a given date (defaults to today)
     */
    public static function generateClassReminders(?string $date = null): int {
        $db = getDBConnection();
        $date = $date ?: date('Y-m-d');
        $dayOfWeek = date('l', strtotime($date));

        // Fetch published, scheduled timetable entries for the day
        $sql = "
            SELECT t.id, t.day_of_week, t.period_number, t.start_time, t.end_time,
                   t.faculty_id, t.section_id, t.classroom_id, t.subject_id,
                   s.subject_name AS subject_name, s.subject_code AS subject_code,
                   sec.name AS section_name, c.name AS class_name,
                   cr.room_number, cr.classroom_name, cr.building_name,
                   f.name AS faculty_name, f.user_id AS faculty_user_id
            FROM timetables t
            JOIN subjects s ON t.subject_id = s.id
            JOIN sections sec ON t.section_id = sec.id
            JOIN classes c ON t.class_id = c.id
            JOIN classrooms cr ON t.classroom_id = cr.id
            JOIN faculty f ON t.faculty_id = f.id
            WHERE t.day_of_week = ?
              AND t.status = 'scheduled'
              AND t.is_published = 1
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$dayOfWeek]);
        $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $createdCount = 0;
        $insReminder = $db->prepare("
            INSERT IGNORE INTO scheduled_reminders 
            (event_type, event_id, recipient_user_id, scheduled_at, status, created_at)
            VALUES (?, ?, ?, ?, 'pending', NOW())
        ");

        foreach ($slots as $slot) {
            $timetableId = (int)$slot['id'];
            $startTimeStr = $slot['start_time'];
            $slotStartTimestamp = strtotime("{$date} {$startTimeStr}");

            // 1. Staff Class Reminder
            if (!empty($slot['faculty_user_id'])) {
                $facUid = (int)$slot['faculty_user_id'];
                $mins = self::getUserReminderMinutes($facUid, 'classes');
                $remindAt = date('Y-m-d H:i:s', $slotStartTimestamp - ($mins * 60));

                $insReminder->execute(['timetable_class', $timetableId, $facUid, $remindAt]);
                if ($insReminder->rowCount() > 0) $createdCount++;

                // 2. Staff Attendance Start Reminder (At exact start time)
                $startAt = date('Y-m-d H:i:s', $slotStartTimestamp);
                $insReminder->execute(['attendance_due', $timetableId, $facUid, $startAt]);
                if ($insReminder->rowCount() > 0) $createdCount++;
            }

            // 3. Student Class Reminders (All enrolled students in section)
            $studStmt = $db->prepare("SELECT user_id FROM students WHERE section_id = ? AND status = 'active'");
            $studStmt->execute([(int)$slot['section_id']]);
            $studUserIds = $studStmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($studUserIds as $sUid) {
                $sUid = (int)$sUid;
                $mins = self::getUserReminderMinutes($sUid, 'classes');
                $remindAt = date('Y-m-d H:i:s', $slotStartTimestamp - ($mins * 60));

                $insReminder->execute(['timetable_class', $timetableId, $sUid, $remindAt]);
                if ($insReminder->rowCount() > 0) $createdCount++;
            }
        }

        return $createdCount;
    }

    /**
     * Generate attendance closing alerts for active sessions nearing end
     */
    public static function generateAttendanceClosingReminders(): int {
        $db = getDBConnection();
        $createdCount = 0;

        // Active sessions where end_time or closing is within 5 minutes
        $now = time();
        $today = date('Y-m-d');
        $sql = "
            SELECT s.id, s.session_code, s.faculty_id, s.end_time, s.session_date,
                   f.user_id AS faculty_user_id, sub.subject_code AS subject_code
            FROM attendance_sessions s
            JOIN faculty f ON s.faculty_id = f.id
            JOIN subjects sub ON s.subject_id = sub.id
            WHERE s.status = 'active'
              AND s.session_date = ?
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$today]);
        $activeSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $insReminder = $db->prepare("
            INSERT IGNORE INTO scheduled_reminders 
            (event_type, event_id, recipient_user_id, scheduled_at, status, created_at)
            VALUES (?, ?, ?, ?, 'pending', NOW())
        ");

        foreach ($activeSessions as $ses) {
            if (!empty($ses['end_time']) && !empty($ses['faculty_user_id'])) {
                $sessionEndTs = strtotime("{$today} {$ses['end_time']}");
                $remindAt = date('Y-m-d H:i:s', $sessionEndTs - (5 * 60)); // 5 mins before closing

                if ($now >= ($sessionEndTs - (6 * 60)) && $now < $sessionEndTs) {
                    $insReminder->execute(['attendance_closing', (int)$ses['id'], (int)$ses['faculty_user_id'], $remindAt]);
                    if ($insReminder->rowCount() > 0) $createdCount++;
                }
            }
        }

        return $createdCount;
    }

    /**
     * Generate assignment deadline reminders (due in next 24 hours)
     */
    public static function generateAssignmentReminders(): int {
        $db = getDBConnection();
        $createdCount = 0;

        $sql = "
            SELECT a.id, a.title, a.deadline, a.section_id, sub.subject_code AS subject_code
            FROM assignments a
            JOIN subjects sub ON a.subject_id = sub.id
            WHERE a.status = 'active'
              AND a.deadline BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)
        ";
        $assignments = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $insReminder = $db->prepare("
            INSERT IGNORE INTO scheduled_reminders 
            (event_type, event_id, recipient_user_id, scheduled_at, status, created_at)
            VALUES (?, ?, ?, ?, 'pending', NOW())
        ");

        foreach ($assignments as $asn) {
            $deadlineTs = strtotime($asn['deadline']);
            $remindAt = date('Y-m-d H:i:s', $deadlineTs - (120 * 60)); // 2 hours before deadline

            // Students in section who have NOT submitted yet
            $subStmt = $db->prepare("
                SELECT s.user_id 
                FROM students s
                WHERE s.section_id = ?
                  AND s.status = 'active'
                  AND s.id NOT IN (SELECT student_id FROM assignment_submissions WHERE assignment_id = ?)
            ");
            $subStmt->execute([(int)$asn['section_id'], (int)$asn['id']]);
            $unsubmitted = $subStmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($unsubmitted as $uid) {
                $insReminder->execute(['assignment_due', (int)$asn['id'], (int)$uid, $remindAt]);
                if ($insReminder->rowCount() > 0) $createdCount++;
            }
        }

        return $createdCount;
    }

    /**
     * Process due scheduled reminders and dispatch notifications
     */
    public static function processDueReminders(): array {
        $db = getDBConnection();

        // Ensure current reminders are generated first
        self::generateClassReminders();
        self::generateAttendanceClosingReminders();
        self::generateAssignmentReminders();

        // Fetch pending reminders whose scheduled_at has arrived
        $sql = "
            SELECT r.id, r.event_type, r.event_id, r.recipient_user_id, r.scheduled_at,
                   u.role_name
            FROM scheduled_reminders r
            JOIN users u ON r.recipient_user_id = u.id
            WHERE r.status = 'pending'
              AND r.scheduled_at <= NOW()
            ORDER BY r.scheduled_at ASC
            LIMIT 50
        ";
        $due = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $dispatched = 0;
        $failed = 0;

        foreach ($due as $item) {
            $remId   = (int)$item['id'];
            $type    = $item['event_type'];
            $eventId = (int)$item['event_id'];
            $userId  = (int)$item['recipient_user_id'];
            $role    = $item['role_name'];

            $success = false;

            try {
                if ($type === 'timetable_class') {
                    $success = self::dispatchClassReminder($eventId, $userId, $role);
                } elseif ($type === 'attendance_due') {
                    $success = self::dispatchAttendanceDueReminder($eventId, $userId);
                } elseif ($type === 'attendance_closing') {
                    $success = self::dispatchAttendanceClosingReminder($eventId, $userId);
                } elseif ($type === 'assignment_due') {
                    $success = self::dispatchAssignmentDueReminder($eventId, $userId);
                }

                if ($success) {
                    $upd = $db->prepare("UPDATE scheduled_reminders SET status = 'sent', sent_at = NOW() WHERE id = ?");
                    $upd->execute([$remId]);
                    $dispatched++;
                } else {
                    // Mark cancelled if event was cancelled or no longer applicable
                    $upd = $db->prepare("UPDATE scheduled_reminders SET status = 'cancelled' WHERE id = ?");
                    $upd->execute([$remId]);
                }
            } catch (Exception $e) {
                $upd = $db->prepare("UPDATE scheduled_reminders SET status = 'failed' WHERE id = ?");
                $upd->execute([$remId]);
                $failed++;
            }
        }

        return [
            'checked'    => count($due),
            'dispatched' => $dispatched,
            'failed'     => $failed
        ];
    }

    /**
     * Dispatch Upcoming Class Reminder
     */
    private static function dispatchClassReminder(int $timetableId, int $userId, string $role): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT t.*, s.subject_name AS subject_name, s.subject_code AS subject_code,
                   sec.name AS section_name, cr.room_number, cr.classroom_name, cr.building_name,
                   f.name AS faculty_name
            FROM timetables t
            JOIN subjects s ON t.subject_id = s.id
            JOIN sections sec ON t.section_id = sec.id
            JOIN classrooms cr ON t.classroom_id = cr.id
            JOIN faculty f ON t.faculty_id = f.id
            WHERE t.id = ? AND t.status = 'scheduled' AND t.is_published = 1
        ");
        $stmt->execute([$timetableId]);
        $tt = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$tt) return false;

        $room = $tt['classroom_name'] ?: $tt['room_number'];
        $time = date('h:i A', strtotime($tt['start_time']));

        if ($role === 'Student') {
            $title = "Upcoming Class: {$tt['subject_code']} - {$room}";
            $message = "Period {$tt['period_number']} ({$tt['subject_name']}) begins at {$time} in {$room}. Faculty: {$tt['faculty_name']}.";
            $targetUrl = "/edu/student/timetable.php";
        } else {
            $title = "Teaching Reminder: {$tt['subject_code']} ({$tt['section_name']})";
            $message = "Your lecture for {$tt['subject_name']} begins at {$time} in Room {$room}.";
            $targetUrl = "/edu/faculty/attendance.php";
        }

        $notifId = NotificationService::send($userId, $title, $message, 'classes', 'high', $targetUrl);
        return $notifId > 0;
    }

    /**
     * Dispatch Attendance Due Reminder for Staff
     */
    private static function dispatchAttendanceDueReminder(int $timetableId, int $userId): bool {
        $db = getDBConnection();
        $today = date('Y-m-d');

        // Check if attendance session has already been started or closed for this period today
        $chk = $db->prepare("
            SELECT id, status FROM attendance_sessions 
            WHERE timetable_id = ? AND session_date = ?
        ");
        $chk->execute([$timetableId, $today]);
        $session = $chk->fetch(PDO::FETCH_ASSOC);

        // If session already active or closed, no reminder needed
        if ($session && in_array($session['status'], ['active', 'closed', 'completed'])) {
            return false;
        }

        $stmt = $db->prepare("
            SELECT t.*, s.subject_name AS subject_name, s.subject_code AS subject_code,
                   sec.name AS section_name, cr.room_number, cr.classroom_name
            FROM timetables t
            JOIN subjects s ON t.subject_id = s.id
            JOIN sections sec ON t.section_id = sec.id
            JOIN classrooms cr ON t.classroom_id = cr.id
            WHERE t.id = ? AND t.status = 'scheduled'
        ");
        $stmt->execute([$timetableId]);
        $tt = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$tt) return false;

        $room = $tt['classroom_name'] ?: $tt['room_number'];
        $title = "Attendance Reminder: {$tt['subject_code']} ({$tt['section_name']})";
        $message = "Class period in Room {$room} has begun and attendance has not been initiated. Please launch attendance.";
        $targetUrl = "/edu/faculty/attendance.php";

        $notifId = NotificationService::send($userId, $title, $message, 'attendance', 'urgent', $targetUrl);
        return $notifId > 0;
    }

    /**
     * Dispatch Attendance Session Closing Alert
     */
    private static function dispatchAttendanceClosingReminder(int $sessionId, int $userId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT s.*, sub.subject_code AS subject_code, sub.subject_name AS subject_name
            FROM attendance_sessions s
            JOIN subjects sub ON s.subject_id = sub.id
            WHERE s.id = ? AND s.status = 'active'
        ");
        $stmt->execute([$sessionId]);
        $ses = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ses) return false;

        $title = "Attendance Closing Soon: {$ses['subject_code']}";
        $message = "Your live attendance session is approaching its scheduled close time. Please finalize marks.";
        $targetUrl = "/edu/faculty/attendance.php";

        $notifId = NotificationService::send($userId, $title, $message, 'attendance', 'high', $targetUrl);
        return $notifId > 0;
    }

    /**
     * Dispatch Assignment Due Reminder
     */
    private static function dispatchAssignmentDueReminder(int $assignmentId, int $userId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT title, deadline FROM assignments WHERE id = ? AND status = 'active'");
        $stmt->execute([$assignmentId]);
        $asn = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$asn) return false;

        $deadlineStr = date('M j, h:i A', strtotime($asn['deadline']));
        $title = "Assignment Due Reminder: {$asn['title']}";
        $message = "Submission deadline is {$deadlineStr}. Please submit your work before cutoff.";
        $targetUrl = "/edu/student/assignments.php";

        $notifId = NotificationService::send($userId, $title, $message, 'assignments', 'high', $targetUrl);
        return $notifId > 0;
    }

    /**
     * Helper: retrieve configured reminder minutes for a user and category
     */
    private static function getUserReminderMinutes(int $userId, string $category): int {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT reminder_minutes FROM notification_preferences WHERE user_id = ? AND category = ?");
        $stmt->execute([$userId, $category]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? max(1, min(60, (int)$val)) : 10;
    }
}
