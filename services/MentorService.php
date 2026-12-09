<?php
/**
 * EduSync Mentor & Mentee Management Service
 * Enforces capacity rules (5–20 mentees per mentor), transactional assignment history,
 * RBAC-scoped queries, and integration with attendance, marks, and assignment modules.
 */
require_once __DIR__ . '/../config/database.php';

class MentorService {
    public const MIN_MENTEES = 5;
    public const MAX_MENTEES = 20;

    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDBConnection();
    }

    /**
     * Get active mentor profile and mentoring details for a student.
     */
    public function getStudentMentorOverview(int $studentId): array {
        $stuStmt = $this->db->prepare("
            SELECT s.id, s.user_id, s.register_number, s.name, s.email, s.mobile, s.status,
                   d.name AS department_name, d.code AS department_code,
                   COALESCE(c.name, d.name) AS program_name,
                   ay.year_name AS academic_year,
                   COALESCE(sem.semester_name, sem.name, CONCAT('Semester ', sem.semester_number)) AS semester_name,
                   sec.name AS section_name
            FROM students s
            LEFT JOIN departments d ON s.department_id = d.id
            LEFT JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
            LEFT JOIN semesters sem ON s.semester_id = sem.id
            WHERE s.id = ?
        ");
        $stuStmt->execute([$studentId]);
        $student = $stuStmt->fetch() ?: [];

        $mStmt = $this->db->prepare("
            SELECT ma.id AS assignment_id, ma.assigned_at, ma.effective_from, ma.assignment_status,
                   f.id AS mentor_id, f.user_id AS mentor_user_id, f.employee_id, f.name AS mentor_name,
                   f.email AS mentor_email, f.mobile AS mentor_mobile, f.designation, f.status AS mentor_status,
                   d.name AS department_name,
                   (SELECT COUNT(*) FROM mentor_assignments ma2 WHERE ma2.mentor_id = f.id AND ma2.assignment_status = 'active') AS active_mentee_count
            FROM mentor_assignments ma
            JOIN faculty f ON ma.mentor_id = f.id
            LEFT JOIN departments d ON f.department_id = d.id
            WHERE ma.student_id = ? AND ma.assignment_status = 'active'
            ORDER BY ma.id DESC LIMIT 1
        ");
        $mStmt->execute([$studentId]);
        $mentor = $mStmt->fetch() ?: null;

        $histStmt = $this->db->prepare("
            SELECT m.id, m.mentor_id, m.student_id, m.meeting_title, m.meeting_description,
                   m.meeting_date, m.actual_meeting_date, m.start_time, m.end_time,
                   m.meeting_type, m.meeting_location, m.meeting_status, m.completion_status,
                   m.meeting_summary, m.guidance_provided, m.mentor_remarks, m.rejection_reason,
                   m.follow_up_required, m.follow_up_date, m.share_photos_with_student, m.completed_at,
                   f.name AS mentor_name
            FROM mentor_meetings m
            JOIN faculty f ON m.mentor_id = f.id
            WHERE m.student_id = ?
            ORDER BY m.meeting_date DESC, m.start_time DESC
            LIMIT 50
        ");
        $histStmt->execute([$studentId]);
        $meetings = $histStmt->fetchAll();

        $photoStmt = $this->db->prepare("SELECT id, original_filename, location_label, uploaded_at FROM mentor_meeting_photos WHERE meeting_id = ? ORDER BY uploaded_at ASC, id ASC");
        foreach ($meetings as &$mtg) {
            if ($mtg['completion_status'] === 'COMPLETED' && (int)$mtg['share_photos_with_student'] === 1) {
                $photoStmt->execute([(int)$mtg['id']]);
                $mtg['photos'] = $photoStmt->fetchAll();
            } else {
                $mtg['photos'] = [];
            }
        }
        unset($mtg);

        $reqStmt = $this->db->prepare("
            SELECT r.*, f.name AS mentor_name
            FROM mentor_meeting_requests r
            JOIN faculty f ON r.mentor_id = f.id
            WHERE r.student_id = ?
            ORDER BY r.created_at DESC
            LIMIT 50
        ");
        $reqStmt->execute([$studentId]);
        $requests = $reqStmt->fetchAll();

        return [
            'student'  => $student,
            'mentor'   => $mentor,
            'meetings' => $meetings,
            'requests' => $requests,
        ];
    }

    /**
     * Student submits a meeting request to their currently assigned active mentor.
     */
    public function createMeetingRequest(int $studentId, array $input): int {
        $subject = trim((string)($input['subject'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $preferredDate = trim((string)($input['preferred_date'] ?? ''));
        $preferredTime = trim((string)($input['preferred_time'] ?? ''));
        $meetingType = ($input['meeting_type'] ?? 'In-person') === 'Online' ? 'Online' : 'In-person';

        if ($subject === '' || $preferredDate === '' || $preferredTime === '') {
            throw new InvalidArgumentException('Subject, preferred date, and preferred time are required.');
        }

        $aStmt = $this->db->prepare("SELECT mentor_id FROM mentor_assignments WHERE student_id = ? AND assignment_status = 'active' LIMIT 1");
        $aStmt->execute([$studentId]);
        $mentorId = (int)$aStmt->fetchColumn();
        if ($mentorId <= 0) {
            throw new RuntimeException('No active mentor is currently assigned to your profile.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO mentor_meeting_requests (student_id, mentor_id, subject, description, preferred_date, preferred_time, meeting_type, request_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')
        ");
        $stmt->execute([$studentId, $mentorId, $subject, $description, $preferredDate, $preferredTime, $meetingType]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Mentor Overview summary metrics calculated dynamically from MySQL.
     */
    public function getMentorDashboardStats(int $mentorId): array {
        $cStmt = $this->db->prepare("SELECT COUNT(*) FROM mentor_assignments WHERE mentor_id = ? AND assignment_status = 'active'");
        $cStmt->execute([$mentorId]);
        $totalMentees = (int)$cStmt->fetchColumn();

        $rStmt = $this->db->prepare("SELECT COUNT(*) FROM mentor_meeting_requests WHERE mentor_id = ? AND request_status = 'Pending'");
        $rStmt->execute([$mentorId]);
        $pendingRequests = (int)$rStmt->fetchColumn();

        $compStmt = $this->db->prepare("SELECT COUNT(*) FROM mentor_meetings WHERE mentor_id = ? AND meeting_status = 'Completed'");
        $compStmt->execute([$mentorId]);
        $completedMeetings = (int)$compStmt->fetchColumn();

        $upStmt = $this->db->prepare("SELECT COUNT(*) FROM mentor_meetings WHERE mentor_id = ? AND meeting_status IN ('Scheduled','Approved','Rescheduled') AND meeting_date >= CURDATE()");
        $upStmt->execute([$mentorId]);
        $upcomingMeetings = (int)$upStmt->fetchColumn();

        return [
            'total_mentees'       => $totalMentees,
            'max_capacity'        => self::MAX_MENTEES,
            'min_recommended'     => self::MIN_MENTEES,
            'available_capacity'  => max(0, self::MAX_MENTEES - $totalMentees),
            'pending_requests'    => $pendingRequests,
            'completed_meetings'  => $completedMeetings,
            'upcoming_meetings'   => $upcomingMeetings,
        ];
    }

    /**
     * List assigned mentees for a mentor with search, filters, sorting, and pagination.
     */
    public function getMentorMentees(int $mentorId, array $filters = []): array {
        $where = ["ma.mentor_id = ?", "ma.assignment_status = 'active'"];
        $params = [$mentorId];

        if (!empty($filters['search'])) {
            $term = '%' . trim((string)$filters['search']) . '%';
            $where[] = "(s.name LIKE ? OR s.register_number LIKE ? OR s.email LIKE ?)";
            array_push($params, $term, $term, $term);
        }
        if (!empty($filters['department_id'])) {
            $where[] = "s.department_id = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['semester_id'])) {
            $where[] = "s.semester_id = ?";
            $params[] = (int)$filters['semester_id'];
        }
        if (!empty($filters['section_id'])) {
            $where[] = "s.section_id = ?";
            $params[] = (int)$filters['section_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = "s.status = ?";
            $params[] = $filters['status'];
        }

        $sortMap = [
            'name_asc'  => 's.name ASC',
            'name_desc' => 's.name DESC',
            'reg_asc'   => 's.register_number ASC',
            'assigned'  => 'ma.assigned_at DESC',
        ];
        $orderBy = $sortMap[$filters['sort'] ?? 'name_asc'] ?? 's.name ASC';

        $page = max(1, (int)($filters['page'] ?? 1));
        $perPage = min(50, max(5, (int)($filters['per_page'] ?? 10)));
        $offset = ($page - 1) * $perPage;

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM mentor_assignments ma JOIN students s ON ma.student_id = s.id WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT s.id, s.register_number, s.name, s.email, s.mobile, s.status,
                   d.name AS department_name, COALESCE(c.name, 'B.E') AS program_name,
                   ay.year_name, COALESCE(sem.semester_name, sem.name, CONCAT('Sem ', sem.semester_number)) AS semester_name,
                   sec.name AS section_name, ma.assigned_at, ma.effective_from,
                   (SELECT ROUND(
                        100.0 * SUM(CASE WHEN ar.attendance_status IN ('Present','Late') OR ar.status IN ('present','late') THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0),
                    1) FROM attendance_records ar WHERE ar.student_id = s.id) AS attendance_pct
            FROM mentor_assignments ma
            JOIN students s ON ma.student_id = s.id
            LEFT JOIN departments d ON s.department_id = d.id
            LEFT JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
            LEFT JOIN semesters sem ON s.semester_id = sem.id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return [
            'items'       => $stmt->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * Full Mentee Profile & Progress Tracking (strictly authorized to assigned mentor or Admin/HOD).
     */
    public function getMenteeProfile(int $studentId, int $mentorId, bool $isHod = false): array {
        if (!$isHod) {
            $chk = $this->db->prepare("SELECT id FROM mentor_assignments WHERE student_id = ? AND mentor_id = ? AND assignment_status = 'active' LIMIT 1");
            $chk->execute([$studentId, $mentorId]);
            if (!$chk->fetch()) {
                throw new RuntimeException('Access denied: This student is not currently assigned to you.');
            }
        }

        $stuStmt = $this->db->prepare("
            SELECT s.*, d.name AS department_name, COALESCE(c.name, d.name) AS program_name,
                   ay.year_name, COALESCE(sem.semester_name, sem.name, CONCAT('Semester ', sem.semester_number)) AS semester_name,
                   sec.name AS section_name
            FROM students s
            LEFT JOIN departments d ON s.department_id = d.id
            LEFT JOIN sections sec ON s.section_id = sec.id
            LEFT JOIN classes c ON sec.class_id = c.id
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
            LEFT JOIN semesters sem ON s.semester_id = sem.id
            WHERE s.id = ?
        ");
        $stuStmt->execute([$studentId]);
        $student = $stuStmt->fetch();
        if (!$student) {
            throw new RuntimeException('Student record not found.');
        }

        // Real attendance percentage
        $attStmt = $this->db->prepare("
            SELECT COUNT(*) AS total_classes,
                   SUM(CASE WHEN attendance_status IN ('Present','Late') OR status IN ('present','late') THEN 1 ELSE 0 END) AS attended_classes
            FROM attendance_records WHERE student_id = ?
        ");
        $attStmt->execute([$studentId]);
        $att = $attStmt->fetch() ?: ['total_classes' => 0, 'attended_classes' => 0];
        $attPct = ((int)$att['total_classes'] > 0) ? round(((int)$att['attended_classes'] / (int)$att['total_classes']) * 100, 1) : null;

        // Real internal marks if available
        $mkStmt = $this->db->prepare("
            SELECT sub.subject_code, sub.subject_name, im.internal_test_1, im.internal_test_2, im.assignment_marks, im.total_marks
            FROM internal_marks im
            JOIN subjects sub ON im.subject_id = sub.id
            WHERE im.student_id = ?
            ORDER BY sub.subject_code ASC
        ");
        $mkStmt->execute([$studentId]);
        $marks = $mkStmt->fetchAll();

        // Assignment submissions count if available
        $asgStmt = $this->db->prepare("SELECT COUNT(*) AS submitted FROM assignment_submissions WHERE student_id = ?");
        $asgStmt->execute([$studentId]);
        $submittedAssignments = (int)$asgStmt->fetchColumn();

        // Meetings & private notes
        $mStmt = $this->db->prepare("SELECT * FROM mentor_meetings WHERE student_id = ? AND mentor_id = ? ORDER BY meeting_date DESC, start_time DESC");
        $mStmt->execute([$studentId, $mentorId]);
        $meetings = $mStmt->fetchAll();

        $nStmt = $this->db->prepare("SELECT * FROM mentor_notes WHERE student_id = ? AND mentor_id = ? ORDER BY note_date DESC, id DESC");
        $nStmt->execute([$studentId, $mentorId]);
        $notes = $nStmt->fetchAll();

        $pendingFollowups = 0;
        foreach ($notes as $n) {
            if (!empty($n['follow_up_date']) && empty($n['is_follow_up_done'])) {
                $pendingFollowups++;
            }
        }

        return [
            'student'  => $student,
            'progress' => [
                'attendance_pct'       => $attPct,
                'attended_classes'     => (int)$att['attended_classes'],
                'total_classes'        => (int)$att['total_classes'],
                'marks'                => $marks,
                'submitted_assignments'=> $submittedAssignments,
                'meeting_count'        => count($meetings),
                'pending_followups'    => $pendingFollowups,
            ],
            'meetings' => $meetings,
            'notes'    => $notes,
        ];
    }

    /**
     * Mentor creates a meeting or updates/responds to a student meeting request.
     */
    public function respondToRequest(int $mentorId, int $requestId, string $action, array $payload = []): void {
        $reqStmt = $this->db->prepare("SELECT * FROM mentor_meeting_requests WHERE id = ? AND mentor_id = ?");
        $reqStmt->execute([$requestId, $mentorId]);
        $req = $reqStmt->fetch();
        if (!$req) {
            throw new RuntimeException('Meeting request not found or unauthorized.');
        }

        $this->db->beginTransaction();
        try {
            $statusMap = [
                'approve'    => 'Approved',
                'reject'     => 'Rejected',
                'reschedule' => 'Rescheduled',
                'complete'   => 'Completed',
            ];
            if (!isset($statusMap[$action])) {
                throw new InvalidArgumentException('Invalid request action.');
            }
            $newStatus = $statusMap[$action];
            $response = trim((string)($payload['mentor_response'] ?? ''));
            $date = trim((string)($payload['meeting_date'] ?? $req['preferred_date']));
            $time = trim((string)($payload['start_time'] ?? $req['preferred_time']));

            $uStmt = $this->db->prepare("UPDATE mentor_meeting_requests SET request_status = ?, mentor_response = ? WHERE id = ?");
            $uStmt->execute([$newStatus, $response, $requestId]);

            if (in_array($action, ['approve', 'reschedule'], true)) {
                $mStmt = $this->db->prepare("
                    INSERT INTO mentor_meetings (mentor_id, student_id, request_id, meeting_title, meeting_description, meeting_date, start_time, meeting_type, meeting_status, mentor_remarks)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $mStmt->execute([
                    $mentorId,
                    (int)$req['student_id'],
                    $requestId,
                    $req['subject'],
                    $req['description'],
                    $date,
                    $time,
                    $req['meeting_type'],
                    $newStatus,
                    $response ?: null
                ]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function createMeeting(int $mentorId, array $input): int {
        $studentId = (int)($input['student_id'] ?? 0);
        $title = trim((string)($input['meeting_title'] ?? ''));
        $desc = trim((string)($input['meeting_description'] ?? ''));
        $date = trim((string)($input['meeting_date'] ?? ''));
        $start = trim((string)($input['start_time'] ?? ''));
        $end = trim((string)($input['end_time'] ?? '')) ?: null;
        $type = ($input['meeting_type'] ?? 'In-person') === 'Online' ? 'Online' : 'In-person';

        if ($studentId <= 0 || $title === '' || $date === '' || $start === '') {
            throw new InvalidArgumentException('Student, meeting title, date, and start time are required.');
        }

        $chk = $this->db->prepare("SELECT id FROM mentor_assignments WHERE student_id = ? AND mentor_id = ? AND assignment_status = 'active' LIMIT 1");
        $chk->execute([$studentId, $mentorId]);
        if (!$chk->fetch()) {
            throw new RuntimeException('You can only schedule meetings for your assigned mentees.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO mentor_meetings (mentor_id, student_id, meeting_title, meeting_description, meeting_date, start_time, end_time, meeting_type, meeting_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled')
        ");
        $stmt->execute([$mentorId, $studentId, $title, $desc, $date, $start, $end, $type]);
        return (int)$this->db->lastInsertId();
    }

    public function updateMeetingStatus(int $mentorId, int $meetingId, string $status, string $remarks = '', ?string $followUpDate = null): void {
        $allowed = ['Scheduled', 'Approved', 'Rejected', 'Completed', 'Rescheduled', 'Cancelled'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid meeting status.');
        }
        $stmt = $this->db->prepare("
            UPDATE mentor_meetings
            SET meeting_status = ?, mentor_remarks = COALESCE(NULLIF(?, ''), mentor_remarks), follow_up_date = COALESCE(?, follow_up_date)
            WHERE id = ? AND mentor_id = ?
        ");
        $stmt->execute([$status, trim($remarks), $followUpDate ?: null, $meetingId, $mentorId]);
    }

    public function saveMentoringNote(int $mentorId, array $input): int {
        $studentId = (int)($input['student_id'] ?? 0);
        $topic = trim((string)($input['discussion_topic'] ?? ''));
        $noteDate = trim((string)($input['note_date'] ?? date('Y-m-d')));
        if ($studentId <= 0 || $topic === '') {
            throw new InvalidArgumentException('Student and discussion topic are required.');
        }

        $chk = $this->db->prepare("SELECT id FROM mentor_assignments WHERE student_id = ? AND mentor_id = ? AND assignment_status = 'active' LIMIT 1");
        $chk->execute([$studentId, $mentorId]);
        if (!$chk->fetch()) {
            throw new RuntimeException('Access denied: Student is not assigned to you.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO mentor_notes (mentor_id, student_id, meeting_id, note_date, discussion_topic, student_concerns, academic_guidance, development_guidance, action_items, mentor_remarks, follow_up_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $mentorId,
            $studentId,
            !empty($input['meeting_id']) ? (int)$input['meeting_id'] : null,
            $noteDate,
            $topic,
            trim((string)($input['student_concerns'] ?? '')),
            trim((string)($input['academic_guidance'] ?? '')),
            trim((string)($input['development_guidance'] ?? '')),
            trim((string)($input['action_items'] ?? '')),
            trim((string)($input['mentor_remarks'] ?? '')),
            !empty($input['follow_up_date']) ? trim((string)$input['follow_up_date']) : null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * HOD Overview metrics.
     */
    public function getHodOverview(): array {
        $totalStaff = (int)$this->db->query("SELECT COUNT(*) FROM faculty WHERE status = 'active'")->fetchColumn();
        $activeMentors = (int)$this->db->query("SELECT COUNT(DISTINCT mentor_id) FROM mentor_assignments WHERE assignment_status = 'active'")->fetchColumn();
        $assignedStudents = (int)$this->db->query("SELECT COUNT(DISTINCT student_id) FROM mentor_assignments WHERE assignment_status = 'active'")->fetchColumn();
        $totalStudents = (int)$this->db->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();

        $capRows = $this->db->query("
            SELECT f.id, COALESCE(cnt.c, 0) AS mentee_count
            FROM faculty f
            LEFT JOIN (
                SELECT mentor_id, COUNT(*) AS c FROM mentor_assignments WHERE assignment_status = 'active' GROUP BY mentor_id
            ) cnt ON f.id = cnt.mentor_id
            WHERE f.status = 'active'
        ")->fetchAll();

        $withCapacity = 0;
        $atMax = 0;
        foreach ($capRows as $r) {
            if ((int)$r['mentee_count'] >= self::MAX_MENTEES) $atMax++;
            else $withCapacity++;
        }

        return [
            'total_staff'             => $totalStaff,
            'active_mentors'          => $activeMentors,
            'assigned_students'       => $assignedStudents,
            'unassigned_students'     => max(0, $totalStudents - $assignedStudents),
            'mentors_with_capacity'   => $withCapacity,
            'mentors_at_max_capacity' => $atMax,
            'max_capacity'            => self::MAX_MENTEES,
            'min_recommended'         => self::MIN_MENTEES,
        ];
    }

    /**
     * Transactional single or reassignment of a student to a mentor (enforces <= 20 capacity and logs history).
     */
    public function assignStudentToMentor(int $studentId, int $newMentorId, int $changedByUserId, string $reason = '', string $actionType = 'assigned'): void {
        if ($studentId <= 0 || $newMentorId <= 0) {
            throw new InvalidArgumentException('Valid student and mentor are required.');
        }

        $this->db->beginTransaction();
        try {
            // Verify mentor exists and is active
            $fStmt = $this->db->prepare("SELECT id, name, status FROM faculty WHERE id = ? FOR UPDATE");
            $fStmt->execute([$newMentorId]);
            $mentor = $fStmt->fetch();
            if (!$mentor || $mentor['status'] !== 'active') {
                throw new RuntimeException('Selected mentor is not an active staff member.');
            }

            // Lock active assignments for this mentor to check capacity
            $cntStmt = $this->db->prepare("SELECT COUNT(*) FROM mentor_assignments WHERE mentor_id = ? AND assignment_status = 'active' FOR UPDATE");
            $cntStmt->execute([$newMentorId]);
            $currentCount = (int)$cntStmt->fetchColumn();

            // Check existing active assignment for student
            $curStmt = $this->db->prepare("SELECT id, mentor_id FROM mentor_assignments WHERE student_id = ? AND assignment_status = 'active' FOR UPDATE");
            $curStmt->execute([$studentId]);
            $currentAssign = $curStmt->fetch();

            if ($currentAssign && (int)$currentAssign['mentor_id'] === $newMentorId) {
                throw new RuntimeException('This student is already actively assigned to this mentor.');
            }

            if ($currentCount >= self::MAX_MENTEES) {
                throw new RuntimeException("{$mentor['name']} has reached the maximum capacity of " . self::MAX_MENTEES . " active mentees.");
            }

            $prevMentorId = null;
            if ($currentAssign) {
                $prevMentorId = (int)$currentAssign['mentor_id'];
                $closeStmt = $this->db->prepare("
                    UPDATE mentor_assignments
                    SET assignment_status = 'reassigned', effective_to = CURDATE(), reassignment_reason = ?
                    WHERE id = ?
                ");
                $closeStmt->execute([$reason ?: 'Reassigned by HOD', (int)$currentAssign['id']]);
                if ($actionType === 'assigned') $actionType = 'reassigned';
            }

            $insStmt = $this->db->prepare("
                INSERT INTO mentor_assignments (student_id, mentor_id, assigned_by, effective_from, assignment_status, reassignment_reason)
                VALUES (?, ?, ?, CURDATE(), 'active', ?)
            ");
            $insStmt->execute([$studentId, $newMentorId, $changedByUserId, $reason ?: null]);

            $histStmt = $this->db->prepare("
                INSERT INTO mentor_assignment_history (student_id, previous_mentor_id, new_mentor_id, changed_by, action_type, change_reason)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $histStmt->execute([$studentId, $prevMentorId, $newMentorId, $changedByUserId, $actionType, $reason ?: null]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Remove an active mentor assignment with a recorded reason and history entry.
     */
    public function removeStudentAssignment(int $studentId, int $changedByUserId, string $reason): void {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A removal reason is required.');
        }

        $this->db->beginTransaction();
        try {
            $curStmt = $this->db->prepare("SELECT id, mentor_id FROM mentor_assignments WHERE student_id = ? AND assignment_status = 'active' FOR UPDATE");
            $curStmt->execute([$studentId]);
            $current = $curStmt->fetch();
            if (!$current) {
                throw new RuntimeException('No active mentor assignment found for this student.');
            }

            $upd = $this->db->prepare("UPDATE mentor_assignments SET assignment_status = 'removed', effective_to = CURDATE(), reassignment_reason = ? WHERE id = ?");
            $upd->execute([trim($reason), (int)$current['id']]);

            $hist = $this->db->prepare("
                INSERT INTO mentor_assignment_history (student_id, previous_mentor_id, new_mentor_id, changed_by, action_type, change_reason)
                VALUES (?, ?, NULL, ?, 'removed', ?)
            ");
            $hist->execute([$studentId, (int)$current['mentor_id'], $changedByUserId, trim($reason)]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Balanced Automatic Mentor Assignment Preview (does not write to DB until confirmed).
     */
    public function previewAutoAssign(array $studentIds, ?int $departmentId = null): array {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));
        if (empty($studentIds)) {
            return ['plan' => [], 'mentor_summary' => [], 'unassigned_count' => 0, 'unassigned_students' => []];
        }

        // Filter to students who do NOT already have an active mentor
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $sStmt = $this->db->prepare("
            SELECT s.id, s.name, s.register_number
            FROM students s
            LEFT JOIN mentor_assignments ma ON ma.student_id = s.id AND ma.assignment_status = 'active'
            WHERE s.id IN ({$placeholders}) AND s.status = 'active' AND ma.id IS NULL
            ORDER BY s.register_number ASC
        ");
        $sStmt->execute($studentIds);
        $eligibleStudents = $sStmt->fetchAll();

        $mSql = "
            SELECT f.id, f.name, f.employee_id,
                   COALESCE((SELECT COUNT(*) FROM mentor_assignments ma WHERE ma.mentor_id = f.id AND ma.assignment_status = 'active'), 0) AS current_count
            FROM faculty f
            WHERE f.status = 'active'
        ";
        $mParams = [];
        if ($departmentId) {
            $mSql .= " AND f.department_id = ?";
            $mParams[] = $departmentId;
        }
        $mSql .= " ORDER BY current_count ASC, f.name ASC";
        $mStmt = $this->db->prepare($mSql);
        $mStmt->execute($mParams);
        $mentors = $mStmt->fetchAll();

        $summary = [];
        foreach ($mentors as $m) {
            $summary[(int)$m['id']] = [
                'mentor_id'       => (int)$m['id'],
                'mentor_name'     => $m['name'],
                'employee_id'     => $m['employee_id'],
                'current_count'   => (int)$m['current_count'],
                'new_assignments' => 0,
                'final_count'     => (int)$m['current_count'],
            ];
        }

        $plan = [];
        $unassigned = [];

        foreach ($eligibleStudents as $stu) {
            // Pick mentor with lowest final_count < MAX_MENTEES (balanced distribution)
            $bestId = null;
            $bestLoad = self::MAX_MENTEES;
            foreach ($summary as $mId => $info) {
                if ($info['final_count'] < $bestLoad) {
                    $bestLoad = $info['final_count'];
                    $bestId = $mId;
                }
            }
            if ($bestId === null) {
                $unassigned[] = $stu;
                continue;
            }
            $summary[$bestId]['new_assignments']++;
            $summary[$bestId]['final_count']++;
            $plan[] = [
                'student_id'      => (int)$stu['id'],
                'student_name'    => $stu['name'],
                'register_number' => $stu['register_number'],
                'mentor_id'       => $bestId,
                'mentor_name'     => $summary[$bestId]['mentor_name'],
            ];
        }

        return [
            'plan'                => $plan,
            'mentor_summary'      => array_values(array_filter($summary, fn($s) => $s['new_assignments'] > 0 || $s['current_count'] > 0)),
            'unassigned_count'    => count($unassigned),
            'unassigned_students' => $unassigned,
        ];
    }

    /**
     * HOD Mentor Performance Monitoring (department-level, without exposing private notes content).
     */
    public function getHodMentorMonitoring(?int $departmentId = null): array {
        $sql = "
            SELECT f.id AS mentor_id, f.employee_id, f.name AS mentor_name, f.designation, f.status AS mentor_status,
                   d.name AS department_name,
                   COALESCE((SELECT COUNT(*) FROM mentor_assignments ma WHERE ma.mentor_id = f.id AND ma.assignment_status = 'active'), 0) AS total_mentees,
                   COALESCE((SELECT COUNT(*) FROM mentor_meetings mm WHERE mm.mentor_id = f.id AND mm.meeting_status = 'Completed'), 0) AS completed_meetings,
                   COALESCE((SELECT COUNT(*) FROM mentor_meetings mm WHERE mm.mentor_id = f.id AND mm.meeting_status IN ('Scheduled','Approved','Rescheduled')), 0) AS pending_meetings,
                   COALESCE((SELECT COUNT(*) FROM mentor_notes mn WHERE mn.mentor_id = f.id AND mn.follow_up_date IS NOT NULL AND mn.follow_up_date < CURDATE() AND mn.is_follow_up_done = 0), 0) AS overdue_followups,
                   NULLIF(GREATEST(
                       COALESCE((SELECT MAX(updated_at) FROM mentor_meetings mm2 WHERE mm2.mentor_id = f.id), '1970-01-01 00:00:00'),
                       COALESCE((SELECT MAX(updated_at) FROM mentor_notes mn2 WHERE mn2.mentor_id = f.id), '1970-01-01 00:00:00')
                   ), '1970-01-01 00:00:00') AS last_activity
            FROM faculty f
            LEFT JOIN departments d ON f.department_id = d.id
            WHERE 1=1
        ";
        $params = [];
        if ($departmentId) {
            $sql .= " AND f.department_id = ?";
            $params[] = $departmentId;
        }
        $sql .= " ORDER BY total_mentees DESC, f.name ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
