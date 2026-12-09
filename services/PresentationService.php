<?php
/**
 * EduSync Presentation Service
 * Handles interactive classroom sessions, real-time slide synchronization, live Q&A, and interactive polling
 */

require_once __DIR__ . '/../config/database.php';

class PresentationService {

    /**
     * Start a new interactive classroom session
     */
    public static function startSession(int $facultyId, int $presentationId, int $sectionId, ?int $timetableId = null): array {
        $db = getDBConnection();

        // Close any prior active sessions for this faculty
        $db->prepare("UPDATE presentation_sessions SET status = 'ended', ended_at = NOW() WHERE faculty_id = ? AND status IN ('active', 'paused')")->execute([$facultyId]);

        // Get presentation metadata
        $pStmt = $db->prepare("SELECT * FROM presentation_files WHERE id = ?");
        $pStmt->execute([$presentationId]);
        $presentation = $pStmt->fetch();

        if (!$presentation) {
            throw new Exception("Presentation file not found.");
        }

        $classroomId = null;
        if ($timetableId !== null && $timetableId > 0) {
            $ttStmt = $db->prepare("SELECT * FROM timetables WHERE id = ?");
            $ttStmt->execute([$timetableId]);
            $tt = $ttStmt->fetch();
            if (!$tt) {
                throw new Exception("Referenced timetable entry not found.");
            }
            if ((int)$tt['faculty_id'] !== $facultyId) {
                throw new Exception("Unauthorized: You are not assigned to instruct this timetable class.");
            }
            $sectionId = (int)$tt['section_id'];
            $classroomId = (int)$tt['classroom_id'];
        }

        // Generate unique 6-digit classroom code
        $code = '';
        do {
            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $checkStmt = $db->prepare("SELECT id FROM presentation_sessions WHERE session_code = ? AND status IN ('active', 'paused')");
            $checkStmt->execute([$code]);
        } while ($checkStmt->fetch());

        $stmt = $db->prepare("INSERT INTO presentation_sessions 
            (session_code, timetable_id, session_date, presentation_id, faculty_id, subject_id, section_id, classroom_id, current_slide, total_slides, status, started_at)
            VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?, 1, ?, 'active', NOW())");
        $stmt->execute([
            $code,
            $timetableId,
            $presentationId,
            $facultyId,
            $presentation['subject_id'],
            $sectionId,
            $classroomId,
            $presentation['total_slides']
        ]);

        $sessionId = (int)$db->lastInsertId();

        logAudit($facultyId, 'START_CLASSROOM_PRESENTATION', 'presentation_sessions', $sessionId, "Started classroom code $code for {$presentation['title']}");

        return [
            'session_id'    => $sessionId,
            'session_code'  => $code,
            'title'         => $presentation['title'],
            'total_slides'  => (int)$presentation['total_slides'],
            'current_slide' => 1,
            'status'        => 'active'
        ];
    }

    /**
     * Get real-time session state (used by both student and faculty polling)
     */
    public static function getSessionState(int $sessionId, ?int $studentId = null): array {
        $db = getDBConnection();

        $stmt = $db->prepare("SELECT ps.*, pf.title, pf.file_path, pf.file_name, pf.file_type, sub.subject_name, fac.name as faculty_name
                              FROM presentation_sessions ps
                              JOIN presentation_files pf ON ps.presentation_id = pf.id
                              JOIN subjects sub ON ps.subject_id = sub.id
                              JOIN faculty fac ON ps.faculty_id = fac.id
                              WHERE ps.id = ?");
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch();

        if (!$session) {
            throw new Exception("Classroom session not found.");
        }

        // If student pinging, update heartbeat
        if ($studentId !== null) {
            $db->prepare("INSERT INTO presentation_participants (session_id, student_id, joined_at, last_ping, status) 
                          VALUES (?, ?, NOW(), NOW(), 'active') 
                          ON DUPLICATE KEY UPDATE last_ping = NOW(), status = 'active'")
               ->execute([$sessionId, $studentId]);
        }

        // Count active participants (pinged in last 30 seconds)
        $cntStmt = $db->prepare("SELECT COUNT(*) FROM presentation_participants WHERE session_id = ? AND status = 'active' AND last_ping >= DATE_SUB(NOW(), INTERVAL 30 SECOND)");
        $cntStmt->execute([$sessionId]);
        $participantCount = (int)$cntStmt->fetchColumn();

        // Get current slide details
        $slideStmt = $db->prepare("SELECT * FROM presentation_slides WHERE presentation_id = ? AND slide_number = ?");
        $slideStmt->execute([$session['presentation_id'], $session['current_slide']]);
        $currentSlideData = $slideStmt->fetch() ?: [
            'slide_number' => $session['current_slide'],
            'title'        => "Slide " . $session['current_slide'],
            'content_text' => "Slide content",
            'image_path'   => $session['file_path'],
            'notes'        => ""
        ];

        // Check for active poll
        $pollStmt = $db->prepare("SELECT * FROM polls WHERE session_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
        $pollStmt->execute([$sessionId]);
        $activePoll = $pollStmt->fetch();
        $activePollData = null;

        if ($activePoll) {
            $optStmt = $db->prepare("SELECT * FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
            $optStmt->execute([$activePoll['id']]);
            $options = $optStmt->fetchAll();

            $hasVoted = false;
            if ($studentId !== null) {
                $votedStmt = $db->prepare("SELECT option_id FROM poll_responses WHERE poll_id = ? AND student_id = ?");
                $votedStmt->execute([$activePoll['id'], $studentId]);
                $hasVoted = (bool)$votedStmt->fetch();
            }

            $activePollData = [
                'id'        => (int)$activePoll['id'],
                'question'  => $activePoll['question'],
                'options'   => $options,
                'has_voted' => $hasVoted
            ];
        }

        // Get pending/recent questions count
        $qStmt = $db->prepare("SELECT COUNT(*) FROM classroom_questions WHERE session_id = ? AND is_answered = 0");
        $qStmt->execute([$sessionId]);
        $unansweredQuestionsCount = (int)$qStmt->fetchColumn();

        return [
            'session_id'                 => (int)$session['id'],
            'session_code'               => $session['session_code'],
            'title'                      => $session['title'],
            'file_path'                  => $session['file_path'],
            'file_name'                  => $session['file_name'],
            'file_type'                  => $session['file_type'],
            'faculty_name'               => $session['faculty_name'],
            'subject_name'               => $session['subject_name'],
            'current_slide'              => (int)$session['current_slide'],
            'total_slides'               => (int)$session['total_slides'],
            'status'                     => $session['status'],
            'participants_count'         => $participantCount,
            'unanswered_questions_count' => $unansweredQuestionsCount,
            'current_slide_data'         => $currentSlideData,
            'active_poll'                => $activePollData,
            'last_update'                => $session['last_update']
        ];
    }

    /**
     * Change active slide
     */
    public static function changeSlide(int $sessionId, int $facultyId, string $action, ?int $targetSlide = null): array {
        $db = getDBConnection();

        $stmt = $db->prepare("SELECT * FROM presentation_sessions WHERE id = ? AND faculty_id = ?");
        $stmt->execute([$sessionId, $facultyId]);
        $session = $stmt->fetch();

        if (!$session) {
            throw new Exception("Session not found or permission denied.");
        }

        $current = (int)$session['current_slide'];
        $total = (int)$session['total_slides'];

        switch ($action) {
            case 'next':
                $next = min($total, $current + 1);
                break;
            case 'prev':
                $next = max(1, $current - 1);
                break;
            case 'first':
                $next = 1;
                break;
            case 'last':
                $next = $total;
                break;
            case 'goto':
                $next = max(1, min($total, (int)$targetSlide));
                break;
            default:
                $next = $current;
        }

        $update = $db->prepare("UPDATE presentation_sessions SET current_slide = ?, last_update = NOW() WHERE id = ?");
        $update->execute([$next, $sessionId]);

        return self::getSessionState($sessionId);
    }

    /**
     * Pause / Resume presentation
     */
    public static function togglePause(int $sessionId, int $facultyId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT status FROM presentation_sessions WHERE id = ? AND faculty_id = ?");
        $stmt->execute([$sessionId, $facultyId]);
        $status = $stmt->fetchColumn();

        $newStatus = ($status === 'paused') ? 'active' : 'paused';
        $db->prepare("UPDATE presentation_sessions SET status = ?, last_update = NOW() WHERE id = ?")->execute([$newStatus, $sessionId]);

        return self::getSessionState($sessionId);
    }

    /**
     * End presentation session
     */
    public static function endSession(int $sessionId, int $facultyId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_sessions SET status = 'ended', ended_at = NOW(), last_update = NOW() WHERE id = ? AND faculty_id = ?");
        $res = $stmt->execute([$sessionId, $facultyId]);

        // Close any open polls
        $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE session_id = ?")->execute([$sessionId]);

        logAudit($facultyId, 'END_CLASSROOM_PRESENTATION', 'presentation_sessions', $sessionId, "Ended interactive classroom session");
        return $res;
    }

    /**
     * Student join classroom session via 6-digit code
     */
    public static function joinByCode(string $code, int $studentId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT ps.*, pf.title, sub.subject_name 
                              FROM presentation_sessions ps
                              JOIN presentation_files pf ON ps.presentation_id = pf.id
                              JOIN subjects sub ON ps.subject_id = sub.id
                              WHERE ps.session_code = ? AND ps.status IN ('active', 'paused')");
        $stmt->execute([trim($code)]);
        $session = $stmt->fetch();

        if (!$session) {
            throw new Exception("Invalid classroom code or session has already ended.");
        }

        // Verify student belongs to this section
        $sStmt = $db->prepare("SELECT section_id FROM students WHERE id = ?");
        $sStmt->execute([$studentId]);
        $studSecId = (int)$sStmt->fetchColumn();
        if ($studSecId !== (int)$session['section_id']) {
            $secNameStmt = $db->prepare("SELECT name FROM sections WHERE id = ?");
            $secNameStmt->execute([$session['section_id']]);
            $secName = $secNameStmt->fetchColumn() ?: 'another section';
            throw new Exception("Access Denied: This live classroom is exclusive to Section {$secName}. You are not authorized to join.");
        }

        // Register participant
        $db->prepare("INSERT INTO presentation_participants (session_id, student_id, joined_at, last_ping, status) 
                      VALUES (?, ?, NOW(), NOW(), 'active') 
                      ON DUPLICATE KEY UPDATE last_ping = NOW(), status = 'active'")
           ->execute([(int)$session['id'], $studentId]);

        return self::getSessionState((int)$session['id'], $studentId);
    }
}
