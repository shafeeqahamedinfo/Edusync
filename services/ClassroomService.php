<?php
/**
 * ClassroomService
 * Comprehensive service for the Advanced Interactive Classroom system:
 * - Session lifecycle from timetable period or custom presentation
 * - Real-time slide synchronization & presentation controls
 * - Live Q&A with upvoting, answers, and pinning
 * - Interactive multi-format polls & quizzes with automatic scoring
 * - Shared digital whiteboard & slide annotation
 * - Student participation (Raise Hand, Reactions, Moderated Chat)
 * - Attendance session linking without duplicate attendance records
 * - WebRTC real-time signaling for audio/video/screen sharing
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class ClassroomService {

    /**
     * Start a new live classroom session
     */
    public static function startSession(
        int $facultyId,
        ?int $timetableId = null,
        ?int $presentationId = null,
        ?int $subjectId = null,
        ?int $sectionId = null,
        ?int $classroomId = null,
        ?int $bookingId = null
    ): array {
        $db = getDBConnection();

        // 1. If timetableId is provided, pull canonical period metadata
        if ($timetableId !== null && $timetableId > 0) {
            $ttStmt = $db->prepare("
                SELECT t.*, s.subject_name, s.subject_code, sec.name AS section_name, 
                       c.name AS class_name, cr.room_number, cr.classroom_name
                FROM timetables t
                JOIN subjects s ON t.subject_id = s.id
                JOIN sections sec ON t.section_id = sec.id
                JOIN classes c ON t.class_id = c.id
                JOIN classrooms cr ON t.classroom_id = cr.id
                WHERE t.id = ?
            ");
            $ttStmt->execute([$timetableId]);
            $tt = $ttStmt->fetch(PDO::FETCH_ASSOC);

            if (!$tt) {
                throw new Exception("Referenced timetable schedule was not found.");
            }
            if ((int)$tt['faculty_id'] !== $facultyId) {
                throw new Exception("Unauthorized: You are not assigned to instruct this timetable class.");
            }
            if ($tt['status'] === 'cancelled') {
                throw new Exception("Cannot launch classroom: Scheduled period is marked as cancelled.");
            }

            $subjectId   = (int)$tt['subject_id'];
            $sectionId   = (int)$tt['section_id'];
            $classroomId = (int)$tt['classroom_id'];
        }

        if ($presentationId && $presentationId > 0 && !$subjectId) {
            $pfStmt = $db->prepare("SELECT subject_id FROM presentation_files WHERE id = ?");
            $pfStmt->execute([$presentationId]);
            $pf = $pfStmt->fetch(PDO::FETCH_ASSOC);
            if ($pf) {
                $subjectId = (int)$pf['subject_id'];
            }
        }

        if (!$subjectId || !$sectionId) {
            throw new Exception("Subject and Section must be specified to start a classroom session.");
        }

        // Close any prior active/paused sessions for this faculty
        $db->prepare("UPDATE presentation_sessions SET status = 'ended', ended_at = NOW() WHERE faculty_id = ? AND status IN ('active', 'paused')")->execute([$facultyId]);

        // 2. Ensure presentation file exists or provision default slide deck
        if (!$presentationId || $presentationId <= 0) {
            $pStmt = $db->prepare("SELECT id FROM presentation_files WHERE faculty_id = ? AND subject_id = ? ORDER BY id DESC LIMIT 1");
            $pStmt->execute([$facultyId, $subjectId]);
            $existingPresId = $pStmt->fetchColumn();

            if ($existingPresId) {
                $presentationId = (int)$existingPresId;
            } else {
                // Provision initial presentation deck for this subject
                $subStmt = $db->prepare("SELECT subject_name, subject_code FROM subjects WHERE id = ?");
                $subStmt->execute([$subjectId]);
                $sub = $subStmt->fetch(PDO::FETCH_ASSOC);
                $title = ($sub['subject_name'] ?? 'Interactive Lecture') . " Lecture Notes";

                $insPres = $db->prepare("
                    INSERT INTO presentation_files (faculty_id, subject_id, title, file_name, file_path, file_type, total_slides, status)
                    VALUES (?, ?, ?, 'default_interactive_deck.edupres', 'uploads/presentations/default.edupres', 'application/edupres', 6, 'ready')
                ");
                $insPres->execute([$facultyId, $subjectId, $title]);
                $presentationId = (int)$db->lastInsertId();

                // Seed starter slides
                $slideStmt = $db->prepare("INSERT INTO presentation_slides (presentation_id, slide_number, title, content_text, notes) VALUES (?, ?, ?, ?, ?)");
                $slides = [
                    [1, "Welcome to " . ($sub['subject_name'] ?? 'Class'), "Welcome students!\n- Please keep your questions ready in the Doubt Clearing tab.\n- Live polls and whiteboard annotations will be activated throughout the session.\n- Synchronized automatically across desktop and mobile devices.", "Introduction & session agenda."],
                    [2, "Lecture Overview & Core Concepts", "Key Topics for Today:\n1. Architectural Fundamentals & System Design\n2. Real-Time Data Synchronization Strategies\n3. Practical Implementation Guidelines\n4. Q&A and Interactive Discussion", "Review prerequisites before moving forward."],
                    [3, "Deep-Dive: Technical Architecture", "Technical Highlights:\n- Real-time client-server event dispatch\n- In-memory canvas rendering and vector pen tracking\n- Strict role-based isolation per section\n- Resilient fallback for varying network conditions", "Highlight the security constraints."],
                    [4, "Interactive Exercise & Concept Check", "Prepare to respond on your device:\n- A live poll will appear on your screen.\n- Answer before the countdown finishes.\n- Results will be displayed immediately upon poll completion.", "Launch the live poll now."],
                    [5, "Summary & Key Takeaways", "Summary Points:\n- Fully synchronized slides and digital whiteboard\n- Integrated attendance tracking linked to timetable period\n- Downloadable notes available in the Resources tab.", "Open floor for doubts."],
                    [6, "Q&A and Doubt Clearance", "Instructor is now answering student questions live.\n- Upvote common questions to prioritize them.\n- Request to speak by clicking 'Raise Hand'.", "Wrap up and finalize attendance."]
                ];
                foreach ($slides as $sl) {
                    $slideStmt->execute([$presentationId, $sl[0], $sl[1], $sl[2], $sl[3]]);
                }
            }
        }

        // Get presentation metadata
        $presStmt = $db->prepare("SELECT * FROM presentation_files WHERE id = ?");
        $presStmt->execute([$presentationId]);
        $pres = $presStmt->fetch(PDO::FETCH_ASSOC);
        $totalSlides = (int)($pres['total_slides'] ?? 1);

        // Generate unique 6-digit classroom joining PIN
        do {
            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $chk = $db->prepare("SELECT id FROM presentation_sessions WHERE session_code = ? AND status IN ('active', 'paused')");
            $chk->execute([$code]);
        } while ($chk->fetch());

        $today = date('Y-m-d');
        $stmt = $db->prepare("
            INSERT INTO presentation_sessions 
            (session_code, timetable_id, booking_id, session_date, presentation_id, faculty_id, subject_id, section_id, classroom_id, current_slide, total_slides, whiteboard_active, chat_enabled, student_drawing_enabled, anonymous_questions_enabled, status, started_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 0, 1, 0, 1, 'active', NOW())
        ");
        $stmt->execute([
            $code,
            $timetableId,
            $bookingId,
            $today,
            $presentationId,
            $facultyId,
            $subjectId,
            $sectionId,
            $classroomId,
            $totalSlides
        ]);
        $sessionId = (int)$db->lastInsertId();

        // Broadcast initial session started event
        self::emitEvent($sessionId, $facultyId, 'session_started', [
            'session_id'    => $sessionId,
            'session_code'  => $code,
            'subject_id'    => $subjectId,
            'section_id'    => $sectionId,
            'total_slides'  => $totalSlides,
            'current_slide' => 1
        ]);

        // Notify enrolled students in section
        $studUids = $db->prepare("SELECT user_id FROM students WHERE section_id = ? AND status = 'active'");
        $studUids->execute([$sectionId]);
        $uids = $studUids->fetchAll(PDO::FETCH_COLUMN);

        $subCodeStmt = $db->prepare("SELECT subject_code, subject_name FROM subjects WHERE id = ?");
        $subCodeStmt->execute([$subjectId]);
        $subMeta = $subCodeStmt->fetch(PDO::FETCH_ASSOC);

        $notifTitle = "Live Class Started: " . ($subMeta['subject_code'] ?? 'Class');
        $notifMsg = "Instructor has launched live interactive classroom (Code: {$code}). Join now.";
        $notifUrl = "/edu/student/classroom.php?session_id={$sessionId}";

        foreach ($uids as $uid) {
            NotificationService::send((int)$uid, $notifTitle, $notifMsg, 'classes', 'urgent', $notifUrl);
        }

        logAudit($facultyId, 'START_INTERACTIVE_CLASSROOM', 'presentation_sessions', $sessionId, "Started live classroom #{$sessionId} with code {$code}");

        return [
            'session_id'    => $sessionId,
            'session_code'  => $code,
            'join_url'      => "/edu/student/classroom.php?session_id={$sessionId}",
            'qr_payload'    => "EDUSYNC:CLASSROOM:{$sessionId}:{$code}",
            'title'         => $pres['title'] ?? 'Lecture',
            'current_slide' => 1,
            'total_slides'  => $totalSlides,
            'status'        => 'active'
        ];
    }

    /**
     * Get detailed session state for real-time synchronization
     */
    public static function getSessionState(int $sessionId, ?int $userId = null, ?string $role = null): array {
        $db = getDBConnection();

        $stmt = $db->prepare("
            SELECT ps.*, pf.title AS presentation_title, pf.file_path, pf.file_name, pf.file_type,
                   sub.subject_name, sub.subject_code,
                   sec.name AS section_name,
                   fac.name AS faculty_name, fac.user_id AS faculty_user_id,
                   cr.room_number, cr.classroom_name,
                   att.session_code AS attendance_session_code, att.status AS attendance_session_status, att.attendance_method AS attendance_method
            FROM presentation_sessions ps
            JOIN presentation_files pf ON ps.presentation_id = pf.id
            JOIN subjects sub ON ps.subject_id = sub.id
            JOIN sections sec ON ps.section_id = sec.id
            JOIN faculty fac ON ps.faculty_id = fac.id
            LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
            LEFT JOIN attendance_sessions att ON ps.attendance_session_id = att.id
            WHERE ps.id = ?
        ");
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session) {
            throw new Exception("Classroom session was not found.");
        }

        // Student heartbeat & participation lock check
        $studentId = null;
        $studentPart = null;
        if ($role === 'Student' && $userId !== null) {
            $sStmt = $db->prepare("SELECT id FROM students WHERE user_id = ?");
            $sStmt->execute([$userId]);
            $studentId = (int)$sStmt->fetchColumn();

            if ($studentId > 0) {
                $lcpStmt = $db->prepare("SELECT * FROM live_class_participation WHERE live_class_id = ? AND student_id = ? ORDER BY period_number DESC, id DESC LIMIT 1");
                $lcpStmt->execute([$sessionId, $studentId]);
                $livePart = $lcpStmt->fetch(PDO::FETCH_ASSOC) ?: null;

                if ($livePart && $livePart['participation_status'] !== 'ACTIVE') {
                    throw new Exception("Access Blocked: Your live classroom participation requires attention (" . $livePart['participation_status'] . ").");
                }

                $existingPartStmt = $db->prepare("SELECT * FROM presentation_participants WHERE session_id = ? AND student_id = ?");
                $existingPartStmt->execute([$sessionId, $studentId]);
                $studentPart = $existingPartStmt->fetch(PDO::FETCH_ASSOC) ?: null;

                if ($studentPart && !$livePart && ($studentPart['participation_status'] ?? 'ACTIVE') === 'ENDED') {
                    throw new Exception("Access Blocked: Your live classroom participation has ended (" . ($studentPart['exit_reason'] ?: 'ENDED') . ").");
                }

                if ($livePart) {
                    $db->prepare("UPDATE live_class_participation SET last_activity_time = NOW(), connection_status = 'connected' WHERE id = ?")
                       ->execute([$livePart['id']]);
                    $studentPart = array_merge($studentPart ?: [], [
                        'id'                   => $livePart['id'],
                        'participation_uid'    => $livePart['participation_uid'],
                        'participation_status' => $livePart['participation_status'],
                        'violation_count'      => $livePart['violation_count'],
                        'max_violations_limit' => $livePart['max_violations_limit'],
                        'period_number'        => $livePart['period_number'],
                    ]);
                }

                if ($studentPart && isset($existingPartStmt)) {
                    $db->prepare("
                        UPDATE presentation_participants
                        SET last_ping = NOW(), status = 'active', connection_status = 'connected'
                        WHERE session_id = ? AND student_id = ?
                    ")->execute([$sessionId, $studentId]);
                }
            }
        }

        // Active participant count (pinged within last 30s)
        $cntStmt = $db->prepare("
            SELECT COUNT(*) FROM presentation_participants 
            WHERE session_id = ? AND status = 'active' AND last_ping >= DATE_SUB(NOW(), INTERVAL 30 SECOND)
        ");
        $cntStmt->execute([$sessionId]);
        $activeParticipants = (int)$cntStmt->fetchColumn();

        // Hands raised count
        $handStmt = $db->prepare("
            SELECT COUNT(*) FROM presentation_participants 
            WHERE session_id = ? AND status = 'active' AND hand_raised = 1
        ");
        $handStmt->execute([$sessionId]);
        $handsRaisedCount = (int)$handStmt->fetchColumn();

        // Current slide data
        $slideStmt = $db->prepare("SELECT * FROM presentation_slides WHERE presentation_id = ? AND slide_number = ?");
        $slideStmt->execute([$session['presentation_id'], $session['current_slide']]);
        $currentSlide = $slideStmt->fetch(PDO::FETCH_ASSOC) ?: [
            'slide_number' => (int)$session['current_slide'],
            'title'        => "Slide " . $session['current_slide'],
            'content_text' => "No text content for this slide.",
            'image_path'   => null,
            'notes'        => ""
        ];

        // Active poll
        $pollStmt = $db->prepare("SELECT * FROM polls WHERE session_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
        $pollStmt->execute([$sessionId]);
        $activePoll = $pollStmt->fetch(PDO::FETCH_ASSOC);
        $pollData = null;

        if ($activePoll) {
            $optStmt = $db->prepare("SELECT * FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
            $optStmt->execute([$activePoll['id']]);
            $options = $optStmt->fetchAll(PDO::FETCH_ASSOC);

            $hasVoted = false;
            $selectedOption = null;
            if ($studentId) {
                $vStmt = $db->prepare("SELECT option_id FROM poll_responses WHERE poll_id = ? AND student_id = ?");
                $vStmt->execute([$activePoll['id'], $studentId]);
                $vRow = $vStmt->fetch(PDO::FETCH_ASSOC);
                if ($vRow) {
                    $hasVoted = true;
                    $selectedOption = (int)$vRow['option_id'];
                }
            }

            // Total votes
            $totVotes = array_sum(array_column($options, 'votes_count'));

            $pollData = [
                'id'              => (int)$activePoll['id'],
                'question'        => $activePoll['question'],
                'poll_type'       => $activePoll['poll_type'] ?? 'single_choice',
                'timer_seconds'   => (int)($activePoll['timer_seconds'] ?? 60),
                'is_anonymous'    => (bool)($activePoll['is_anonymous'] ?? 0),
                'total_votes'     => $totVotes,
                'has_voted'       => $hasVoted,
                'selected_option' => $selectedOption,
                'options'         => array_map(function($o) use ($totVotes) {
                    $count = (int)$o['votes_count'];
                    $pct = $totVotes > 0 ? round(($count / $totVotes) * 100, 1) : 0;
                    return [
                        'id'          => (int)$o['id'],
                        'text'        => $o['option_text'],
                        'votes_count' => $count,
                        'percentage'  => $pct
                    ];
                }, $options)
            ];
        }

        // Check if student has raised hand or drawing permission
        $isHandRaised = false;
        $isDrawingPermitted = false;
        if ($studentId) {
            $myPartStmt = $db->prepare("SELECT hand_raised, drawing_permitted FROM presentation_participants WHERE session_id = ? AND student_id = ?");
            $myPartStmt->execute([$sessionId, $studentId]);
            $myPart = $myPartStmt->fetch(PDO::FETCH_ASSOC);
            if ($myPart) {
                $isHandRaised = (bool)$myPart['hand_raised'];
                $isDrawingPermitted = (bool)$myPart['drawing_permitted'];
            }
        }

        // Unanswered questions count
        $qCntStmt = $db->prepare("SELECT COUNT(*) FROM classroom_questions WHERE session_id = ? AND status != 'answered'");
        $qCntStmt->execute([$sessionId]);
        $unansweredQuestionsCount = (int)$qCntStmt->fetchColumn();

        // Calculate session duration in seconds
        $durationSeconds = max(0, time() - strtotime($session['started_at']));

        $evMaxStmt = $db->prepare("SELECT MAX(id) FROM classroom_events WHERE session_id = ?");
        $evMaxStmt->execute([$sessionId]);
        $maxEventId = (int)$evMaxStmt->fetchColumn();

        return [
            'session_id'                 => (int)$session['id'],
            'last_event_id'              => $maxEventId,
            'presentation_id'            => (int)$session['presentation_id'],
            'session_code'               => $session['session_code'],
            'status'                     => $session['status'],
            'title'                      => $session['presentation_title'],
            'file_path'                  => $session['file_path'],
            'file_name'                  => $session['file_name'] ?? basename($session['file_path']),
            'file_type'                  => $session['file_type'],
            'subject_name'               => $session['subject_name'],
            'subject_code'               => $session['subject_code'],
            'section_name'               => $session['section_name'],
            'faculty_name'               => $session['faculty_name'],
            'classroom_name'             => $session['classroom_name'] ?: ($session['room_number'] ?: 'Virtual Classroom'),
            'current_slide'              => (int)$session['current_slide'],
            'total_slides'               => (int)$session['total_slides'],
            'whiteboard_active'          => (bool)$session['whiteboard_active'],
            'chat_enabled'               => (bool)$session['chat_enabled'],
            'student_drawing_enabled'    => (bool)$session['student_drawing_enabled'],
            'anonymous_questions_enabled'=> (bool)$session['anonymous_questions_enabled'],
            'webrtc_active'              => (bool)$session['webrtc_active'],
            'active_screen_share'        => (bool)$session['active_screen_share'],
            'attendance_session_id'      => $session['attendance_session_id'] ? (int)$session['attendance_session_id'] : null,
            'attendance_code'            => $session['attendance_session_code'] ?? null,
            'manual_attendance_open'     => ($session['attendance_session_id'] && ($session['attendance_method'] ?? '') !== 'LIVE_GPS'),
            'participants_count'         => $activeParticipants,
            'hands_raised_count'         => $handsRaisedCount,
            'unanswered_questions_count' => $unansweredQuestionsCount,
            'duration_seconds'           => $durationSeconds,
            'current_slide_data'         => $currentSlide,
            'active_poll'                => $pollData,
            'is_hand_raised'             => $isHandRaised,
            'is_drawing_permitted'       => $isDrawingPermitted || (bool)$session['student_drawing_enabled'],
            'student_slide_control_enabled' => (bool)($session['student_slide_control_enabled'] ?? 0),
            'participation_id'           => $studentPart ? (int)$studentPart['id'] : null,
            'participation_uid'          => $studentPart ? ($studentPart['participation_uid'] ?? null) : null,
            'participation_status'       => $studentPart ? ($studentPart['participation_status'] ?? 'ACTIVE') : null,
            'violation_count'            => $studentPart ? (int)($studentPart['violation_count'] ?? 0) : 0,
            'max_violations'             => $studentPart ? (int)($studentPart['max_violations_limit'] ?? 3) : 3,
            'period_number'              => $studentPart ? (int)($studentPart['period_number'] ?? 1) : 1,
            'last_update'                => $session['last_update']
        ];
    }

    /**
     * Switch the presentation slide deck for an active session
     */
    public static function switchDeck(int $sessionId, int $facultyId, int $presentationId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT * FROM presentation_sessions WHERE id = ? AND faculty_id = ? AND status IN ('active', 'paused')");
        $stmt->execute([$sessionId, $facultyId]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session) {
            throw new Exception("Active classroom session not found.");
        }

        $pStmt = $db->prepare("SELECT * FROM presentation_files WHERE id = ? AND faculty_id = ?");
        $pStmt->execute([$presentationId, $facultyId]);
        $pres = $pStmt->fetch(PDO::FETCH_ASSOC);

        if (!$pres) {
            throw new Exception("Presentation slide deck not found.");
        }

        $totalSlides = max(1, (int)$pres['total_slides']);

        // Update presentation_sessions
        $upd = $db->prepare("
            UPDATE presentation_sessions 
            SET presentation_id = ?, current_slide = 1, total_slides = ?, whiteboard_active = 0, last_update = NOW() 
            WHERE id = ?
        ");
        $upd->execute([$presentationId, $totalSlides, $sessionId]);

        // Dispatch deck_switched event
        self::emitEvent($sessionId, $facultyId, 'deck_switched', [
            'presentation_id' => $presentationId,
            'title'           => $pres['title'],
            'file_path'       => $pres['file_path'],
            'file_name'       => $pres['file_name'] ?? basename($pres['file_path']),
            'file_type'       => $pres['file_type'],
            'total_slides'    => $totalSlides,
            'current_slide'   => 1
        ]);

        logAudit($facultyId, 'SWITCH_CLASSROOM_DECK', 'presentation_sessions', $sessionId, "Switched live deck to {$pres['title']}");

        return self::getSessionState($sessionId, $facultyId, 'Faculty');
    }

    /**
     * Slide Navigation Controls (Next, Prev, First, Last, Goto)
     */
    public static function changeSlide(int $sessionId, int $userId, string $action, ?int $targetSlide = null): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT * FROM presentation_sessions WHERE id = ?");
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session) {
            throw new Exception("Session not found.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("Classroom session has already ended.");
        }

        $current = (int)$session['current_slide'];
        $total = (int)$session['total_slides'];

        $next = match($action) {
            'next'  => min($total, $current + 1),
            'prev'  => max(1, $current - 1),
            'first' => 1,
            'last'  => $total,
            'goto'  => max(1, min($total, (int)$targetSlide)),
            default => $current
        };

        $db->prepare("UPDATE presentation_sessions SET current_slide = ?, whiteboard_active = 0, last_update = NOW() WHERE id = ?")
           ->execute([$next, $sessionId]);

        self::emitEvent($sessionId, $userId, 'slide_sync', [
            'current_slide' => $next,
            'action'        => $action
        ]);

        return self::getSessionState($sessionId, $userId);
    }

    /**
     * Pause / Resume session
     */
    public static function togglePause(int $sessionId, int $facultyId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT status FROM presentation_sessions WHERE id = ? AND faculty_id = ?");
        $stmt->execute([$sessionId, $facultyId]);
        $status = $stmt->fetchColumn();

        if (!$status || $status === 'ended') {
            throw new Exception("Cannot toggle pause on inactive session.");
        }

        $newStatus = ($status === 'paused') ? 'active' : 'paused';
        $db->prepare("UPDATE presentation_sessions SET status = ?, last_update = NOW() WHERE id = ?")->execute([$newStatus, $sessionId]);

        self::emitEvent($sessionId, $facultyId, 'status_change', ['status' => $newStatus]);
        return self::getSessionState($sessionId, $facultyId, 'Faculty');
    }

    /**
     * Resume / Reactivate an ended or paused session
     */
    public static function resumeSession(int $sessionId, int $facultyId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT id, status FROM presentation_sessions WHERE id = ? AND faculty_id = ?");
        $stmt->execute([$sessionId, $facultyId]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session) {
            throw new Exception("Session not found or unauthorized.");
        }

        // Close any other active sessions for this faculty
        $db->prepare("UPDATE presentation_sessions SET status = 'ended', ended_at = NOW() WHERE faculty_id = ? AND id != ? AND status IN ('active', 'paused')")->execute([$facultyId, $sessionId]);

        $db->prepare("UPDATE presentation_sessions SET status = 'active', ended_at = NULL, last_update = NOW() WHERE id = ?")->execute([$sessionId]);

        self::emitEvent($sessionId, $facultyId, 'status_change', ['status' => 'active']);
        return self::getSessionState($sessionId, $facultyId, 'Faculty');
    }

    /**
     * End live classroom session
     */
    public static function endSession(int $sessionId, int $facultyId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_sessions SET status = 'ended', ended_at = NOW(), last_update = NOW() WHERE id = ? AND faculty_id = ?");
        $res = $stmt->execute([$sessionId, $facultyId]);

        // End active polls
        $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE session_id = ?")->execute([$sessionId]);

        // Mark participants as left / ended
        $db->prepare("
            UPDATE presentation_participants
            SET left_at = NOW(),
                ended_at = COALESCE(ended_at, NOW()),
                status = 'left',
                participation_status = 'ENDED',
                exit_reason = COALESCE(exit_reason, 'SESSION_ENDED'),
                connection_status = 'disconnected',
                fullscreen_active = 0
            WHERE session_id = ? AND status = 'active'
        ")->execute([$sessionId]);

        self::emitEvent($sessionId, $facultyId, 'session_ended', [
            'session_id' => $sessionId,
            'ended_at'   => date('Y-m-d H:i:s')
        ]);

        logAudit($facultyId, 'END_INTERACTIVE_CLASSROOM', 'presentation_sessions', $sessionId, "Ended classroom session");
        return $res;
    }

    /**
     * Student join classroom session by 6-digit code or direct session ID
     */
    public static function joinSession(string $codeOrId, int $studentUserId): array {
        $db = getDBConnection();

        // Get student profile
        $studStmt = $db->prepare("SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
        $studStmt->execute([$studentUserId]);
        $student = $studStmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            throw new Exception("Student profile not found for this account.");
        }
        $studentId = (int)$student['id'];

        // Find session by code or ID
        if (is_numeric($codeOrId) && strlen((string)$codeOrId) < 6) {
            $sessStmt = $db->prepare("SELECT * FROM presentation_sessions WHERE id = ?");
            $sessStmt->execute([(int)$codeOrId]);
        } else {
            $sessStmt = $db->prepare("SELECT * FROM presentation_sessions WHERE session_code = ?");
            $sessStmt->execute([trim($codeOrId)]);
        }
        $session = $sessStmt->fetch(PDO::FETCH_ASSOC);

        if (!$session) {
            throw new Exception("Classroom session not found with code {$codeOrId}.");
        }
        if ($session['status'] === 'ended') {
            throw new Exception("This classroom session has already ended.");
        }

        // STRICT ACCESS CONTROL: Student MUST be enrolled in this section
        if ((int)$student['section_id'] !== (int)$session['section_id']) {
            $secName = $db->query("SELECT name FROM sections WHERE id = " . (int)$session['section_id'])->fetchColumn() ?: 'this class';
            throw new Exception("Access Denied: This classroom is exclusive to Section {$secName}. You are not authorized to join.");
        }

        $sessionId = (int)$session['id'];

        // Check existing participation record (never allow rejoining an ENDED session)
        $chkPart = $db->prepare("SELECT * FROM presentation_participants WHERE session_id = ? AND student_id = ?");
        $chkPart->execute([$sessionId, $studentId]);
        $existingPart = $chkPart->fetch(PDO::FETCH_ASSOC);

        if ($existingPart && ($existingPart['participation_status'] ?? 'ACTIVE') === 'ENDED') {
            $reason = $existingPart['exit_reason'] ?? 'ENDED';
            if ($reason === 'MAX_VIOLATIONS') {
                throw new Exception("Participation Terminated: Maximum monitoring violations (3/3) reached. You cannot rejoin this session.");
            }
            throw new Exception("Your participation in this live classroom session has already ended.");
        }

        if ($existingPart) {
            $pUid = $existingPart['participation_uid'] ?: sprintf('PART-%d-%d-%s', $sessionId, $studentId, bin2hex(random_bytes(4)));
            $db->prepare("
                UPDATE presentation_participants
                SET participation_uid = ?, last_ping = NOW(), status = 'active', connection_status = 'connected'
                WHERE id = ?
            ")->execute([$pUid, $existingPart['id']]);
        } else {
            $pUid = sprintf('PART-%d-%d-%s', $sessionId, $studentId, bin2hex(random_bytes(4)));
            $db->prepare("
                INSERT INTO presentation_participants (participation_uid, session_id, student_id, joined_at, last_ping, status, connection_status, participation_status, violation_count)
                VALUES (?, ?, ?, NOW(), NOW(), 'active', 'connected', 'ACTIVE', 0)
            ")->execute([$pUid, $sessionId, $studentId]);
        }

        self::emitEvent($sessionId, $studentUserId, 'participant_joined', [
            'student_id'   => $studentId,
            'name'         => $student['name'],
            'joined_at'    => date('H:i:s')
        ]);

        return self::getSessionState($sessionId, $studentUserId, 'Student');
    }

    /**
     * Participant leaves session
     */
    public static function leaveSession(int $sessionId, int $studentUserId): bool {
        $db = getDBConnection();
        $sStmt = $db->prepare("SELECT id FROM students WHERE user_id = ?");
        $sStmt->execute([$studentUserId]);
        $sId = $sStmt->fetchColumn();
        if ($sId) {
            $db->prepare("
                UPDATE presentation_participants
                SET status = 'left',
                    participation_status = 'ENDED',
                    exit_reason = COALESCE(exit_reason, 'USER_EXIT'),
                    ended_at = COALESCE(ended_at, NOW()),
                    left_at = COALESCE(left_at, NOW()),
                    connection_status = 'disconnected',
                    fullscreen_active = 0
                WHERE session_id = ? AND student_id = ?
            ")->execute([$sessionId, (int)$sId]);
            self::emitEvent($sessionId, $studentUserId, 'participant_left', ['student_id' => (int)$sId]);
            return true;
        }
        return false;
    }

    /**
     * Get active participants list
     */
    public static function getParticipantsList(int $sessionId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT pp.*, s.name, s.register_number, s.email,
                   CASE WHEN pp.last_ping >= DATE_SUB(NOW(), INTERVAL 30 SECOND) THEN 'online' ELSE 'offline' END AS connection_state
            FROM presentation_participants pp
            JOIN students s ON pp.student_id = s.id
            WHERE pp.session_id = ? AND pp.status = 'active'
            ORDER BY pp.hand_raised DESC, pp.joined_at ASC
        ");
        $stmt->execute([$sessionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function($r) {
            return [
                'student_id'        => (int)$r['student_id'],
                'name'              => $r['name'],
                'register_number'   => $r['register_number'],
                'joined_at'         => date('h:i A', strtotime($r['joined_at'])),
                'hand_raised'       => (bool)$r['hand_raised'],
                'drawing_permitted' => (bool)$r['drawing_permitted'],
                'connection_status' => $r['connection_state']
            ];
        }, $rows);
    }

    /**
     * Toggle Student Raise Hand
     */
    public static function toggleRaiseHand(int $sessionId, int $studentUserId, bool $raised): bool {
        $db = getDBConnection();
        $sId = (int)$db->query("SELECT id FROM students WHERE user_id = {$studentUserId}")->fetchColumn();
        if (!$sId) return false;

        $db->prepare("
            UPDATE presentation_participants 
            SET hand_raised = ?, hand_raised_at = IF(? = 1, NOW(), NULL)
            WHERE session_id = ? AND student_id = ?
        ")->execute([$raised ? 1 : 0, $raised ? 1 : 0, $sessionId, $sId]);

        self::emitEvent($sessionId, $studentUserId, $raised ? 'raise_hand' : 'lower_hand', [
            'student_id' => $sId,
            'raised'     => $raised
        ]);
        return true;
    }

    /**
     * Send Real-Time Emoji Reaction
     */
    public static function sendReaction(int $sessionId, int $userId, string $emoji): bool {
        $allowed = ['👍', '👏', '❤️', '💡', '🎉', '🙋'];
        if (!in_array($emoji, $allowed)) {
            $emoji = '👍';
        }
        self::emitEvent($sessionId, $userId, 'reaction', [
            'user_id' => $userId,
            'emoji'   => $emoji
        ]);
        return true;
    }

    /**
     * Send Chat Message
     */
    public static function sendChatMessage(int $sessionId, int $userId, string $name, string $role, string $message): array {
        $db = getDBConnection();

        // Check if chat is enabled
        $chatEnabled = (bool)$db->query("SELECT chat_enabled FROM presentation_sessions WHERE id = {$sessionId}")->fetchColumn();
        if (!$chatEnabled && $role !== 'Faculty') {
            throw new Exception("Chat is currently disabled by the instructor.");
        }

        $sanitized = htmlspecialchars(trim($message), ENT_QUOTES, 'UTF-8');
        if (empty($sanitized)) {
            throw new Exception("Message cannot be empty.");
        }

        $stmt = $db->prepare("
            INSERT INTO classroom_chat_messages (session_id, user_id, user_name, user_role, message, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$sessionId, $userId, $name, $role, $sanitized]);
        $msgId = (int)$db->lastInsertId();

        $payload = [
            'id'         => $msgId,
            'user_id'    => $userId,
            'user_name'  => $name,
            'user_role'  => $role,
            'message'    => $sanitized,
            'created_at' => date('H:i:s')
        ];

        self::emitEvent($sessionId, $userId, 'new_chat_message', $payload);
        return $payload;
    }

    /**
     * Get Chat Messages
     */
    public static function getChatMessages(int $sessionId, int $lastId = 0): array {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT * FROM classroom_chat_messages 
            WHERE session_id = ? AND id > ? AND is_moderated = 0
            ORDER BY id ASC LIMIT 50
        ");
        $stmt->execute([$sessionId, $lastId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Submit Question
     */
    public static function submitQuestion(int $sessionId, int $studentUserId, string $text, bool $isAnonymous = false): array {
        $db = getDBConnection();
        $sId = (int)$db->query("SELECT id FROM students WHERE user_id = {$studentUserId}")->fetchColumn();
        if (!$sId) throw new Exception("Student profile required.");

        $sanitized = htmlspecialchars(trim($text), ENT_QUOTES, 'UTF-8');
        if (empty($sanitized)) throw new Exception("Question text cannot be empty.");

        // Check anonymous mode setting
        $anonAllowed = (bool)$db->query("SELECT anonymous_questions_enabled FROM presentation_sessions WHERE id = {$sessionId}")->fetchColumn();
        if ($isAnonymous && !$anonAllowed) {
            $isAnonymous = false;
        }

        $stmt = $db->prepare("
            INSERT INTO classroom_questions (session_id, student_id, question_text, is_anonymous, is_pinned, upvotes, status, created_at)
            VALUES (?, ?, ?, ?, 0, 0, 'pending', NOW())
        ");
        $stmt->execute([$sessionId, $sId, $sanitized, $isAnonymous ? 1 : 0]);
        $qId = (int)$db->lastInsertId();

        $payload = [
            'id'            => $qId,
            'question_text' => $sanitized,
            'is_anonymous'  => $isAnonymous,
            'upvotes'       => 0,
            'status'        => 'pending',
            'created_at'    => date('H:i:s')
        ];

        self::emitEvent($sessionId, $studentUserId, 'new_question', $payload);
        return $payload;
    }

    /**
     * Answer Question
     */
    public static function answerQuestion(int $questionId, int $facultyUserId, string $answerText, bool $isPrivate = false): bool {
        $db = getDBConnection();
        $fId = (int)$db->query("SELECT id FROM faculty WHERE user_id = {$facultyUserId}")->fetchColumn();
        if (!$fId) throw new Exception("Faculty profile required.");

        $sanitized = htmlspecialchars(trim($answerText), ENT_QUOTES, 'UTF-8');
        if (empty($sanitized)) throw new Exception("Answer text cannot be empty.");

        $qStmt = $db->prepare("SELECT * FROM classroom_questions WHERE id = ?");
        $qStmt->execute([$questionId]);
        $q = $qStmt->fetch(PDO::FETCH_ASSOC);
        if (!$q) throw new Exception("Question not found.");

        // Insert into classroom_answers
        $db->prepare("
            INSERT INTO classroom_answers (question_id, faculty_id, answer_text, is_private, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ")->execute([$questionId, $fId, $sanitized, $isPrivate ? 1 : 0]);

        // Update question status
        $db->prepare("
            UPDATE classroom_questions 
            SET answer_text = ?, is_answered = 1, answered_by = ?, answered_at = NOW(), status = 'answered'
            WHERE id = ?
        ")->execute([$sanitized, $fId, $questionId]);

        // Send notification to question author if answered
        $studUserStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
        $studUserStmt->execute([$q['student_id']]);
        $studUid = $studUserStmt->fetchColumn();
        if ($studUid) {
            NotificationService::send(
                (int)$studUid, 
                "Question Answered by Faculty", 
                "Your doubt '{$q['question_text']}' was answered: '{$sanitized}'", 
                "classes", 
                "normal", 
                "/edu/student/classroom.php?session_id={$q['session_id']}"
            );
        }

        self::emitEvent((int)$q['session_id'], $facultyUserId, 'question_answered', [
            'question_id' => $questionId,
            'answer_text' => $sanitized,
            'is_private'  => $isPrivate
        ]);

        return true;
    }

    /**
     * Upvote Question
     */
    public static function upvoteQuestion(int $questionId, int $studentUserId): int {
        $db = getDBConnection();
        $sId = (int)$db->query("SELECT id FROM students WHERE user_id = {$studentUserId}")->fetchColumn();
        if (!$sId) throw new Exception("Student profile required.");

        $ins = $db->prepare("INSERT IGNORE INTO classroom_question_votes (question_id, student_id) VALUES (?, ?)");
        $ins->execute([$questionId, $sId]);

        if ($ins->rowCount() > 0) {
            $db->prepare("UPDATE classroom_questions SET upvotes = upvotes + 1 WHERE id = ?")->execute([$questionId]);
        }

        $cnt = (int)$db->query("SELECT upvotes FROM classroom_questions WHERE id = {$questionId}")->fetchColumn();
        return $cnt;
    }

    /**
     * Pin Question
     */
    public static function pinQuestion(int $questionId, int $facultyUserId, bool $pinned): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE classroom_questions SET is_pinned = ?, status = IF(? = 1, 'pinned', status) WHERE id = ?");
        return $stmt->execute([$pinned ? 1 : 0, $pinned ? 1 : 0, $questionId]);
    }

    /**
     * Get Questions List
     */
    public static function getQuestions(int $sessionId, ?int $studentUserId = null): array {
        $db = getDBConnection();
        $sId = 0;
        if ($studentUserId) {
            $sId = (int)$db->query("SELECT id FROM students WHERE user_id = {$studentUserId}")->fetchColumn();
        }

        $sql = "
            SELECT q.*, s.name AS author_name,
                   (SELECT COUNT(*) FROM classroom_question_votes WHERE question_id = q.id AND student_id = {$sId}) AS user_voted
            FROM classroom_questions q
            JOIN students s ON q.student_id = s.id
            WHERE q.session_id = ?
            ORDER BY q.is_pinned DESC, q.upvotes DESC, q.created_at DESC
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$sessionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function($r) {
            return [
                'id'            => (int)$r['id'],
                'question_text' => $r['question_text'],
                'answer_text'   => $r['answer_text'],
                'is_answered'   => (bool)$r['is_answered'],
                'is_anonymous'  => (bool)$r['is_anonymous'],
                'is_pinned'     => (bool)$r['is_pinned'],
                'upvotes'       => (int)$r['upvotes'],
                'user_voted'    => (bool)$r['user_voted'],
                'author_name'   => $r['is_anonymous'] ? 'Anonymous Student' : $r['author_name'],
                'created_at'    => date('h:i A', strtotime($r['created_at']))
            ];
        }, $rows);
    }

    /**
     * Whiteboard Broadcast Stroke
     */
    public static function broadcastStroke(int $sessionId, int $userId, array $strokeData): bool {
        self::emitEvent($sessionId, $userId, 'whiteboard_draw', $strokeData);
        return true;
    }

    /**
     * Whiteboard Clear Canvas
     */
    public static function clearWhiteboard(int $sessionId, int $userId): bool {
        self::emitEvent($sessionId, $userId, 'whiteboard_clear', ['cleared_by' => $userId]);
        return true;
    }

    /**
     * Save Whiteboard Snapshot
     */
    public static function saveWhiteboardSnapshot(int $sessionId, int $userId, string $base64Data, ?int $slideNum = null): string {
        $db = getDBConnection();
        $dir = __DIR__ . '/../uploads/whiteboard/';
        if (!is_dir($dir)) mkdir($dir, 0777, true);

        // Strip data:image/png;base64,
        if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $type)) {
            $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
            $type = strtolower($type[1]);
        } else {
            $type = 'png';
        }

        $decoded = base64_decode($base64Data);
        if (!$decoded) throw new Exception("Invalid image data");

        $fileName = 'wb_' . $sessionId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $type;
        file_put_contents($dir . $fileName, $decoded);
        $relPath = 'uploads/whiteboard/' . $fileName;

        $db->prepare("
            INSERT INTO classroom_whiteboard_snapshots (session_id, slide_number, created_by, image_path, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ")->execute([$sessionId, $slideNum, $userId, $relPath]);

        return '/' . $relPath;
    }

    /**
     * WebRTC Signal Dispatch & Polling
     */
    public static function sendWebRTCSignal(int $sessionId, int $senderId, ?int $receiverId, string $type, array $data): int {
        $db = getDBConnection();
        $stmt = $db->prepare("
            INSERT INTO classroom_webrtc_signals (session_id, sender_id, receiver_id, signal_type, data, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$sessionId, $senderId, $receiverId, $type, json_encode($data)]);
        return (int)$db->lastInsertId();
    }

    public static function getWebRTCSignals(int $sessionId, int $userId, int $lastSignalId = 0): array {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT * FROM classroom_webrtc_signals 
            WHERE session_id = ? 
              AND id > ? 
              AND sender_id != ? 
              AND (receiver_id = ? OR receiver_id IS NULL)
            ORDER BY id ASC LIMIT 25
        ");
        $stmt->execute([$sessionId, $lastSignalId, $userId, $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function($r) {
            return [
                'id'          => (int)$r['id'],
                'sender_id'   => (int)$r['sender_id'],
                'signal_type' => $r['signal_type'],
                'data'        => json_decode($r['data'], true)
            ];
        }, $rows);
    }

    /**
     * Link Active Attendance Session with Classroom Session
     */
    public static function linkAttendanceSession(int $sessionId, int $facultyUserId, int $attendanceSessionId): bool {
        $db = getDBConnection();
        $fId = (int)$db->query("SELECT id FROM faculty WHERE user_id = {$facultyUserId}")->fetchColumn();
        if (!$fId) throw new Exception("Faculty identity required.");

        $db->prepare("UPDATE presentation_sessions SET attendance_session_id = ?, last_update = NOW() WHERE id = ? AND faculty_id = ?")
           ->execute([$attendanceSessionId, $sessionId, $fId]);

        self::emitEvent($sessionId, $facultyUserId, 'attendance_opened', [
            'attendance_session_id' => $attendanceSessionId
        ]);
        return true;
    }

    /**
     * Real-time Classroom Events (SSE / AJAX fallback)
     */
    public static function emitEvent(int $sessionId, int $userId, string $eventType, ?array $payload = null): int {
        $db = getDBConnection();
        $stmt = $db->prepare("
            INSERT INTO classroom_events (session_id, user_id, event_type, payload, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$sessionId, $userId, $eventType, $payload ? json_encode($payload) : null]);
        return (int)$db->lastInsertId();
    }

    public static function getEvents(int $sessionId, int $lastEventId = 0): array {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT * FROM classroom_events 
            WHERE session_id = ? AND id > ? 
            ORDER BY id ASC LIMIT 50
        ");
        $stmt->execute([$sessionId, $lastEventId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function($r) {
            return [
                'id'         => (int)$r['id'],
                'user_id'    => (int)$r['user_id'],
                'event_type' => $r['event_type'],
                'payload'    => json_decode($r['payload'] ?? '{}', true),
                'created_at' => $r['created_at']
            ];
        }, $rows);
    }

    /**
     * Poll & Quiz Management
     */
    public static function createPoll(
        int $sessionId, 
        int $facultyUserId, 
        string $question, 
        array $options, 
        string $pollType = 'single_choice', 
        int $timerSeconds = 60, 
        bool $isAnonymous = false, 
        ?int $correctOptionIndex = null, 
        int $points = 1
    ): array {
        $db = getDBConnection();
        $fId = (int)$db->query("SELECT id FROM faculty WHERE user_id = {$facultyUserId}")->fetchColumn();
        if (!$fId) throw new Exception("Faculty identity required.");

        $cleanQ = htmlspecialchars(trim($question), ENT_QUOTES, 'UTF-8');
        if (empty($cleanQ)) throw new Exception("Question text cannot be empty.");
        if (empty($options) || count($options) < 2) throw new Exception("At least 2 options are required.");

        // Close any prior active poll in this session
        $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE session_id = ?")->execute([$sessionId]);

        $ins = $db->prepare("
            INSERT INTO polls (session_id, faculty_id, question, poll_type, is_anonymous, timer_seconds, points, show_results, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, NOW())
        ");
        $ins->execute([
            $sessionId, 
            $fId, 
            $cleanQ, 
            $pollType, 
            $isAnonymous ? 1 : 0, 
            max(10, min(600, $timerSeconds)), 
            max(1, $points)
        ]);
        $pollId = (int)$db->lastInsertId();

        $optStmt = $db->prepare("INSERT INTO poll_options (poll_id, option_text, option_order, votes_count) VALUES (?, ?, ?, 0)");
        $insertedOptions = [];
        $correctOptId = null;

        foreach ($options as $idx => $optText) {
            $optClean = htmlspecialchars(trim($optText), ENT_QUOTES, 'UTF-8');
            if (!empty($optClean)) {
                $optStmt->execute([$pollId, $optClean, $idx + 1]);
                $optId = (int)$db->lastInsertId();
                if ($correctOptionIndex !== null && $correctOptionIndex === $idx) {
                    $correctOptId = $optId;
                }
                $insertedOptions[] = [
                    'id'          => $optId,
                    'text'        => $optClean,
                    'votes_count' => 0,
                    'percentage'  => 0
                ];
            }
        }

        if ($correctOptId !== null) {
            $db->prepare("UPDATE polls SET correct_option_id = ? WHERE id = ?")->execute([$correctOptId, $pollId]);
        }

        $payload = [
            'id'                => $pollId,
            'question'          => $cleanQ,
            'poll_type'         => $pollType,
            'timer_seconds'     => $timerSeconds,
            'is_anonymous'      => $isAnonymous,
            'correct_option_id' => $correctOptId,
            'total_votes'       => 0,
            'options'           => $insertedOptions,
            'created_at'        => date('H:i:s')
        ];

        self::emitEvent($sessionId, $facultyUserId, 'new_poll', $payload);
        return $payload;
    }

    public static function votePoll(int $pollId, int $studentUserId, ?int $optionId, ?string $textAnswer = null): array {
        $db = getDBConnection();
        $sId = (int)$db->query("SELECT id FROM students WHERE user_id = {$studentUserId}")->fetchColumn();
        if (!$sId) throw new Exception("Student identity required.");

        $pStmt = $db->prepare("SELECT * FROM polls WHERE id = ?");
        $pStmt->execute([$pollId]);
        $poll = $pStmt->fetch(PDO::FETCH_ASSOC);

        if (!$poll || !(bool)$poll['is_active']) {
            throw new Exception("This poll is closed or inactive.");
        }

        // Prevent duplicate response
        $chk = $db->prepare("SELECT id FROM poll_responses WHERE poll_id = ? AND student_id = ?");
        $chk->execute([$pollId, $sId]);
        if ($chk->fetch()) {
            throw new Exception("You have already responded to this poll.");
        }

        if ($optionId) {
            $db->prepare("INSERT INTO poll_responses (poll_id, option_id, student_id, voted_at) VALUES (?, ?, ?, NOW())")
               ->execute([$pollId, $optionId, $sId]);
            $db->prepare("UPDATE poll_options SET votes_count = votes_count + 1 WHERE id = ?")->execute([$optionId]);
        }

        // Fetch updated options breakdown
        $optStmt = $db->prepare("SELECT * FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
        $optStmt->execute([$pollId]);
        $options = $optStmt->fetchAll(PDO::FETCH_ASSOC);
        $totVotes = array_sum(array_column($options, 'votes_count'));

        $breakdown = array_map(function($o) use ($totVotes) {
            $count = (int)$o['votes_count'];
            $pct = $totVotes > 0 ? round(($count / $totVotes) * 100, 1) : 0;
            return [
                'id'          => (int)$o['id'],
                'text'        => $o['option_text'],
                'votes_count' => $count,
                'percentage'  => $pct
            ];
        }, $options);

        self::emitEvent((int)$poll['session_id'], $studentUserId, 'poll_vote_update', [
            'poll_id'     => $pollId,
            'total_votes' => $totVotes,
            'options'     => $breakdown
        ]);

        return [
            'total_votes' => $totVotes,
            'options'     => $breakdown
        ];
    }

    public static function closePoll(int $pollId, int $facultyUserId): array {
        $db = getDBConnection();
        $pStmt = $db->prepare("SELECT * FROM polls WHERE id = ?");
        $pStmt->execute([$pollId]);
        $poll = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$poll) throw new Exception("Poll not found.");

        $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE id = ?")->execute([$pollId]);

        $optStmt = $db->prepare("SELECT * FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
        $optStmt->execute([$pollId]);
        $options = $optStmt->fetchAll(PDO::FETCH_ASSOC);
        $totVotes = array_sum(array_column($options, 'votes_count'));

        $breakdown = array_map(function($o) use ($totVotes) {
            $count = (int)$o['votes_count'];
            $pct = $totVotes > 0 ? round(($count / $totVotes) * 100, 1) : 0;
            return [
                'id'          => (int)$o['id'],
                'text'        => $o['option_text'],
                'votes_count' => $count,
                'percentage'  => $pct
            ];
        }, $options);

        $payload = [
            'poll_id'           => $pollId,
            'total_votes'       => $totVotes,
            'options'           => $breakdown,
            'correct_option_id' => $poll['correct_option_id'] ? (int)$poll['correct_option_id'] : null
        ];

        self::emitEvent((int)$poll['session_id'], $facultyUserId, 'poll_ended', $payload);
        return $payload;
    }

    public static function confirmQuizScores(int $pollId, int $facultyUserId): int {
        $db = getDBConnection();
        $pStmt = $db->prepare("SELECT * FROM polls WHERE id = ?");
        $pStmt->execute([$pollId]);
        $poll = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$poll || !$poll['correct_option_id']) {
            throw new Exception("Poll does not have a designated correct answer to score.");
        }

        $correctOptId = (int)$poll['correct_option_id'];
        $points = (int)($poll['points'] ?? 1);

        $correctRespStmt = $db->prepare("
            SELECT pr.student_id, s.user_id 
            FROM poll_responses pr
            JOIN students s ON pr.student_id = s.id
            WHERE pr.poll_id = ? AND pr.option_id = ?
        ");
        $correctRespStmt->execute([$pollId, $correctOptId]);
        $winners = $correctRespStmt->fetchAll(PDO::FETCH_ASSOC);

        $notifTitle = "Quiz Activity Scored!";
        $notifMsg = "Your answer was correct in today's classroom quiz activity (+{$points} pts).";

        foreach ($winners as $w) {
            NotificationService::send((int)$w['user_id'], $notifTitle, $notifMsg, 'classes', 'normal');
        }

        return count($winners);
    }

    /**
     * Presentation Slides & Resources
     */
    public static function getSlides(int $sessionId): array {
        $db = getDBConnection();
        $pId = $db->query("SELECT presentation_id FROM presentation_sessions WHERE id = {$sessionId}")->fetchColumn();
        if (!$pId) throw new Exception("Session not found.");

        $stmt = $db->prepare("SELECT * FROM presentation_slides WHERE presentation_id = ? ORDER BY slide_number ASC");
        $stmt->execute([(int)$pId]);
        $slides = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($slides)) {
            $pMeta = $db->query("SELECT title, total_slides, file_name FROM presentation_files WHERE id = " . (int)$pId)->fetch(PDO::FETCH_ASSOC);
            $total = max(1, (int)($pMeta['total_slides'] ?? 1));
            $deckTitle = $pMeta['title'] ?? 'Slide';
            $slides = [];
            for ($i = 1; $i <= $total; $i++) {
                $slides[] = [
                    'id'           => $i,
                    'slide_number' => $i,
                    'title'        => "{$deckTitle} - Page {$i} of {$total}",
                    'content_text' => "Document Page {$i} of {$total}",
                    'image_path'   => null,
                    'notes'        => "Slide / Page {$i}"
                ];
            }
        }
        return $slides;
    }

    public static function getResources(int $sessionId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT cr.*, u.name AS uploader_name FROM classroom_resources cr JOIN users u ON cr.uploaded_by = u.id WHERE cr.session_id = ? ORDER BY cr.id DESC");
        $stmt->execute([$sessionId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function addResource(int $sessionId, int $userId, string $title, string $type, ?string $filePath, ?string $url): array {
        $db = getDBConnection();
        $cleanTitle = htmlspecialchars(trim($title), ENT_QUOTES, 'UTF-8');
        if (empty($cleanTitle)) throw new Exception("Resource title is required.");

        $stmt = $db->prepare("INSERT INTO classroom_resources (session_id, title, resource_type, file_path, url, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$sessionId, $cleanTitle, $type, $filePath, $url, $userId]);
        $id = (int)$db->lastInsertId();

        $payload = [
            'id'            => $id,
            'title'         => $cleanTitle,
            'resource_type' => $type,
            'file_path'     => $filePath,
            'url'           => $url,
            'created_at'    => date('h:i A')
        ];

        self::emitEvent($sessionId, $userId, 'new_resource', $payload);
        return $payload;
    }

    public static function getWhiteboardSnapshots(int $sessionId): array {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT * FROM classroom_whiteboard_snapshots WHERE session_id = ? ORDER BY id DESC");
        $stmt->execute([$sessionId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Interactive Controls & Moderation
     */
    public static function toggleWhiteboard(int $sessionId, int $facultyUserId, bool $active): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_sessions SET whiteboard_active = ?, last_update = NOW() WHERE id = ?");
        $stmt->execute([$active ? 1 : 0, $sessionId]);
        self::emitEvent($sessionId, $facultyUserId, 'whiteboard_toggle', ['active' => $active]);
        return true;
    }

    public static function toggleChat(int $sessionId, int $facultyUserId, bool $enabled): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_sessions SET chat_enabled = ?, last_update = NOW() WHERE id = ?");
        $stmt->execute([$enabled ? 1 : 0, $sessionId]);
        self::emitEvent($sessionId, $facultyUserId, 'chat_toggle', ['enabled' => $enabled]);
        return true;
    }

    public static function toggleStudentDrawing(int $sessionId, int $facultyUserId, bool $enabled): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_sessions SET student_drawing_enabled = ?, last_update = NOW() WHERE id = ?");
        $stmt->execute([$enabled ? 1 : 0, $sessionId]);
        self::emitEvent($sessionId, $facultyUserId, 'student_drawing_toggle', ['enabled' => $enabled]);
        return true;
    }

    public static function setParticipantDrawingPermission(int $sessionId, int $facultyUserId, int $studentId, bool $permitted): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_participants SET drawing_permitted = ? WHERE session_id = ? AND student_id = ?");
        $stmt->execute([$permitted ? 1 : 0, $sessionId, $studentId]);
        self::emitEvent($sessionId, $facultyUserId, 'drawing_permission_change', [
            'student_id' => $studentId,
            'permitted'  => $permitted
        ]);
        return true;
    }

    public static function lowerAllHands(int $sessionId, int $facultyUserId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_participants SET hand_raised = 0, hand_raised_at = NULL WHERE session_id = ?");
        $stmt->execute([$sessionId]);
        self::emitEvent($sessionId, $facultyUserId, 'lower_all_hands', ['session_id' => $sessionId]);
        return true;
    }

    public static function moderateChatMessage(int $sessionId, int $facultyUserId, int $messageId): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE classroom_chat_messages SET is_moderated = 1 WHERE id = ? AND session_id = ?");
        $stmt->execute([$messageId, $sessionId]);
        self::emitEvent($sessionId, $facultyUserId, 'message_moderated', ['message_id' => $messageId]);
        return true;
    }

    public static function toggleScreenShare(int $sessionId, int $facultyUserId, bool $active): bool {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE presentation_sessions SET active_screen_share = ?, webrtc_active = ?, last_update = NOW() WHERE id = ?");
        $stmt->execute([$active ? 1 : 0, $active ? 1 : 0, $sessionId]);
        self::emitEvent($sessionId, $facultyUserId, 'screenshare_toggle', ['active' => $active]);
        return true;
    }

    /**
     * Period Attendance Linking
     */
    public static function openPeriodAttendanceSession(int $sessionId, int $facultyUserId, string $method = 'QR', int $radius = 50): array {
        $db = getDBConnection();
        $fId = (int)$db->query("SELECT id FROM faculty WHERE user_id = {$facultyUserId}")->fetchColumn();
        if (!$fId) throw new Exception("Faculty identity required.");

        $sStmt = $db->prepare("SELECT * FROM presentation_sessions WHERE id = ? AND faculty_id = ?");
        $sStmt->execute([$sessionId, $fId]);
        $session = $sStmt->fetch(PDO::FETCH_ASSOC);
        if (!$session) throw new Exception("Classroom session not found or unauthorized.");

        require_once __DIR__ . '/AttendanceService.php';

        // Check if active attendance session already exists for this timetable/section
        $existing = null;
        if (!empty($session['timetable_id'])) {
            $exStmt = $db->prepare("SELECT * FROM attendance_sessions WHERE timetable_id = ? AND session_date = CURDATE() AND status = 'active' ORDER BY id DESC LIMIT 1");
            $exStmt->execute([$session['timetable_id']]);
            $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($existing) {
            $attId = (int)$existing['id'];
            $attCode = $existing['session_code'];
            $attMethod = $existing['attendance_method'];
        } else {
            // Create new period attendance session
            $res = AttendanceService::createSession(
                $fId,
                (int)$session['subject_id'],
                (int)$session['section_id'],
                (int)($session['classroom_id'] ?: 1),
                60, // 60s QR expiration
                $radius,
                $method,
                45, // 45 min duration
                null,
                null,
                !empty($session['timetable_id']) ? (int)$session['timetable_id'] : null
            );
            $attId = (int)$res['session_id'];
            $attCode = $res['session_code'];
            $attMethod = $res['attendance_method'];
        }

        // Link with presentation_sessions
        $db->prepare("UPDATE presentation_sessions SET attendance_session_id = ?, last_update = NOW() WHERE id = ?")
           ->execute([$attId, $sessionId]);

        self::emitEvent($sessionId, $facultyUserId, 'attendance_opened', [
            'attendance_session_id' => $attId,
            'session_code'          => $attCode,
            'attendance_method'     => $attMethod
        ]);

        return [
            'attendance_session_id' => $attId,
            'session_code'          => $attCode,
            'attendance_method'     => $attMethod,
            'status'                => 'active'
        ];
    }
}

