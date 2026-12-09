<?php
/**
 * EduSync Classroom Booking & Reservation Service
 * Handles classroom availability checks, conflict detection, approval workflow,
 * concurrency-safe transactions, calendar aggregation, and audit logging.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class ClassroomBookingService {

    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    public const BOOKING_TYPES = [
        'lecture'       => 'Lecture / Class',
        'extra_class'   => 'Extra / Remedial Class',
        'seminar'       => 'Academic Seminar',
        'workshop'      => 'Technical Workshop',
        'presentation'  => 'Project / Presentation',
        'study_group'   => 'Study Group / Peer Revision',
        'project_work'  => 'Group Project Work',
        'student_club'  => 'Student Club / Society Event',
        'special_event' => 'Special Institutional Event',
        'maintenance'   => 'Maintenance / Blocked Slot',
        'other'         => 'Other Academic Activity'
    ];

    /**
     * Check classroom availability for a requested slot
     * Validates room status, time validity, capacity, approved bookings overlap,
     * and published timetable classes.
     */
    public static function checkAvailability(
        int $classroomId,
        string $date,
        string $startTime,
        string $endTime,
        int $expectedParticipants = 0,
        ?int $ignoreBookingId = null
    ): array {
        $db = getDBConnection();
        $reasons = [];
        $conflicts = [];

        // Normalize time formats to HH:MM:SS
        $startTime = self::normalizeTime($startTime);
        $endTime   = self::normalizeTime($endTime);

        if (!$startTime || !$endTime) {
            return [
                'available' => false,
                'reasons'   => ['Invalid time format provided.'],
                'conflicts' => []
            ];
        }

        if (strtotime($startTime) >= strtotime($endTime)) {
            return [
                'available' => false,
                'reasons'   => ['Booking start time must be earlier than end time.'],
                'conflicts' => []
            ];
        }

        // Duration checks: minimum 15 minutes, maximum 8 hours
        $durationSeconds = strtotime($endTime) - strtotime($startTime);
        if ($durationSeconds < 900) {
            return [
                'available' => false,
                'reasons'   => ['Booking duration must be at least 15 minutes.'],
                'conflicts' => []
            ];
        }
        if ($durationSeconds > 28800) {
            return [
                'available' => false,
                'reasons'   => ['Booking duration cannot exceed 8 hours per session.'],
                'conflicts' => []
            ];
        }

        // 1. Verify classroom exists and is active
        $crStmt = $db->prepare("SELECT * FROM classrooms WHERE id = ?");
        $crStmt->execute([$classroomId]);
        $classroom = $crStmt->fetch(PDO::FETCH_ASSOC);

        if (!$classroom) {
            return [
                'available' => false,
                'reasons'   => ['Classroom does not exist.'],
                'conflicts' => []
            ];
        }

        if ($classroom['status'] !== 'active') {
            return [
                'available' => false,
                'reasons'   => ["Classroom '{$classroom['classroom_name']}' is currently inactive or under maintenance."],
                'conflicts' => []
            ];
        }

        // 2. Capacity check
        if ($expectedParticipants > 0 && $expectedParticipants > (int)$classroom['capacity']) {
            $reasons[] = "Expected attendees ({$expectedParticipants}) exceed classroom capacity ({$classroom['capacity']}).";
        }

        // 3. Conflict Check: Approved Bookings
        // Overlap rule: requested_start < existing_end AND requested_end > existing_start
        $bSql = "
            SELECT b.*, f.name as requester_name, f.email as requester_email
            FROM classroom_bookings b
            JOIN faculty f ON b.requested_by = f.id
            WHERE b.classroom_id = ?
              AND b.booking_date = ?
              AND b.status = 'approved'
              AND (? < b.end_time AND ? > b.start_time)
        ";
        $bParams = [$classroomId, $date, $startTime, $endTime];

        if ($ignoreBookingId && $ignoreBookingId > 0) {
            $bSql .= " AND b.id != ?";
            $bParams[] = $ignoreBookingId;
        }

        $bStmt = $db->prepare($bSql);
        $bStmt->execute($bParams);
        $bookingConflicts = $bStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($bookingConflicts as $bc) {
            $conflicts[] = [
                'type'        => 'approved_booking',
                'id'          => (int)$bc['id'],
                'title'       => $bc['booking_title'],
                'booking_type'=> $bc['booking_type'],
                'start_time'  => $bc['start_time'],
                'end_time'    => $bc['end_time'],
                'requester'   => $bc['requester_name'],
                'description' => "Approved Booking: '{$bc['booking_title']}' by {$bc['requester_name']} (" . substr($bc['start_time'], 0, 5) . " - " . substr($bc['end_time'], 0, 5) . ")"
            ];
            $reasons[] = "Overlaps with approved reservation: '{$bc['booking_title']}' (" . substr($bc['start_time'], 0, 5) . " - " . substr($bc['end_time'], 0, 5) . ").";
        }

        // 4. Conflict Check: Published Timetable Classes
        $dayOfWeek = date('l', strtotime($date));
        $tStmt = $db->prepare("
            SELECT t.*, sub.subject_name, sub.subject_code, f.name as faculty_name, sec.name as section_name
            FROM timetables t
            JOIN subjects sub ON t.subject_id = sub.id
            JOIN faculty f ON t.faculty_id = f.id
            JOIN sections sec ON t.section_id = sec.id
            WHERE t.classroom_id = ?
              AND t.day_of_week = ?
              AND t.status = 'scheduled'
              AND t.is_published = 1
              AND (? < t.end_time AND ? > t.start_time)
        ");
        $tStmt->execute([$classroomId, $dayOfWeek, $startTime, $endTime]);
        $timetableConflicts = $tStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($timetableConflicts as $tc) {
            $conflicts[] = [
                'type'        => 'timetable_class',
                'id'          => (int)$tc['id'],
                'title'       => "{$tc['subject_code']} - {$tc['subject_name']}",
                'section'     => $tc['section_name'],
                'faculty'     => $tc['faculty_name'],
                'start_time'  => $tc['start_time'],
                'end_time'    => $tc['end_time'],
                'description' => "Timetable Class: {$tc['subject_code']} ({$tc['section_name']}) by {$tc['faculty_name']} (" . substr($tc['start_time'], 0, 5) . " - " . substr($tc['end_time'], 0, 5) . ")"
            ];
            $reasons[] = "Overlaps with published timetable class: {$tc['subject_code']} (" . substr($tc['start_time'], 0, 5) . " - " . substr($tc['end_time'], 0, 5) . ").";
        }

        $isAvailable = empty($conflicts) && empty($reasons);

        return [
            'available'        => $isAvailable,
            'classroom'        => $classroom,
            'day_of_week'      => $dayOfWeek,
            'conflicts'        => $conflicts,
            'reasons'          => $reasons
        ];
    }

    /**
     * Find all classrooms and annotate their availability for the requested time
     */
    public static function findAvailableClassrooms(
        string $date,
        string $startTime,
        string $endTime,
        int $minCapacity = 0,
        array $requiredFacilities = [],
        ?int $ignoreBookingId = null
    ): array {
        $db = getDBConnection();
        $startTime = self::normalizeTime($startTime);
        $endTime   = self::normalizeTime($endTime);

        $sql = "SELECT * FROM classrooms WHERE status = 'active'";
        $params = [];

        if ($minCapacity > 0) {
            $sql .= " AND capacity >= ?";
            $params[] = $minCapacity;
        }

        if (!empty($requiredFacilities['projector'])) {
            $sql .= " AND has_projector = 1";
        }
        if (!empty($requiredFacilities['smart_board'])) {
            $sql .= " AND has_smart_board = 1";
        }
        if (!empty($requiredFacilities['ac'])) {
            $sql .= " AND has_ac = 1";
        }
        if (!empty($requiredFacilities['audio_system'])) {
            $sql .= " AND has_audio_system = 1";
        }

        $sql .= " ORDER BY capacity ASC, classroom_name ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rooms as $room) {
            $avail = self::checkAvailability(
                (int)$room['id'],
                $date,
                $startTime,
                $endTime,
                $minCapacity,
                $ignoreBookingId
            );

            $room['is_available'] = $avail['available'];
            $room['conflicts']    = $avail['conflicts'];
            $room['reasons']      = $avail['reasons'];
            $results[] = $room;
        }

        return $results;
    }

    /**
     * Submit a new classroom booking request (Staff / Faculty / Student)
     */
    public static function createBooking(
        array $data,
        int $userId,
        int $requesterId,
        string $requesterType = 'faculty'
    ): array {
        $db = getDBConnection();

        $title          = trim($data['booking_title'] ?? '');
        $purpose        = trim($data['purpose'] ?? '');
        $classroomId    = (int)($data['classroom_id'] ?? 0);
        $bookingDate    = trim($data['booking_date'] ?? '');
        $startTime      = self::normalizeTime($data['start_time'] ?? '');
        $endTime        = self::normalizeTime($data['end_time'] ?? '');
        $participants   = max(1, (int)($data['expected_participants'] ?? 30));
        $requesterType  = in_array($requesterType, ['faculty', 'student']) ? $requesterType : 'faculty';
        $defaultType    = $requesterType === 'student' ? 'study_group' : 'lecture';
        $bookingType    = strtolower(trim($data['booking_type'] ?? $defaultType));
        $departmentId   = !empty($data['department_id']) ? (int)$data['department_id'] : null;
        $classId        = !empty($data['class_id']) ? (int)$data['class_id'] : null;
        $sectionId      = !empty($data['section_id']) ? (int)$data['section_id'] : null;
        $notes          = !empty($data['notes']) ? trim($data['notes']) : null;

        // Validation
        if (empty($title)) {
            throw new InvalidArgumentException("Booking title is required.");
        }
        if (empty($purpose)) {
            throw new InvalidArgumentException("Booking purpose details are required.");
        }
        if ($classroomId <= 0) {
            throw new InvalidArgumentException("Please select a classroom.");
        }
        if (empty($bookingDate) || !strtotime($bookingDate)) {
            throw new InvalidArgumentException("A valid booking date is required.");
        }
        if (strtotime($bookingDate) < strtotime(date('Y-m-d'))) {
            throw new InvalidArgumentException("Cannot book classrooms for dates in the past.");
        }
        if (!array_key_exists($bookingType, self::BOOKING_TYPES)) {
            $bookingType = $defaultType;
        }

        // Check availability
        $avail = self::checkAvailability($classroomId, $bookingDate, $startTime, $endTime, $participants);
        if (!$avail['available']) {
            throw new RuntimeException("Classroom conflict: " . implode(" ", $avail['reasons']));
        }

        $requesterName = 'Member';
        if ($requesterType === 'student') {
            $stuStmt = $db->prepare("SELECT name, register_number, department_id, section_id FROM students WHERE id = ?");
            $stuStmt->execute([$requesterId]);
            $stu = $stuStmt->fetch(PDO::FETCH_ASSOC);
            if ($stu) {
                if (!$departmentId) $departmentId = (int)$stu['department_id'] ?: null;
                if (!$sectionId) $sectionId = (int)$stu['section_id'] ?: null;
                $requesterName = "Student {$stu['name']} ({$stu['register_number']})";
            } else {
                $requesterName = "Student";
            }
        } else {
            // Faculty
            if (!$departmentId) {
                $deptStmt = $db->prepare("SELECT department_id FROM faculty WHERE id = ?");
                $deptStmt->execute([$requesterId]);
                $departmentId = (int)$deptStmt->fetchColumn() ?: null;
            }
            $facStmt = $db->prepare("SELECT name FROM faculty WHERE id = ?");
            $facStmt->execute([$requesterId]);
            $requesterName = $facStmt->fetchColumn() ?: 'Staff Member';
        }

        $stmt = $db->prepare("
            INSERT INTO classroom_bookings (
                booking_title, purpose, requester_type, requested_by, requester_user_id, classroom_id,
                department_id, class_id, section_id, booking_date,
                start_time, end_time, expected_participants, booking_type,
                notes, status, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW(), NOW())
        ");
        $stmt->execute([
            $title,
            $purpose,
            $requesterType,
            $requesterId,
            $userId,
            $classroomId,
            $departmentId,
            $classId,
            $sectionId,
            $bookingDate,
            $startTime,
            $endTime,
            $participants,
            $bookingType,
            $notes
        ]);

        $bookingId = (int)$db->lastInsertId();

        // Audit log
        self::logAudit($bookingId, 'CREATED', null, 'pending', $userId, "Booking request submitted by {$requesterName} for admin approval");

        // Fetch classroom name for notification
        $crName = $avail['classroom']['classroom_name'] ?? 'Classroom';

        // Notify Administrators of pending request
        $roleLabel = $requesterType === 'student' ? 'Student' : 'Faculty';
        $notifTitle = "New {$roleLabel} Classroom Booking Request: {$title}";
        $notifMsg = "{$requesterName} requested {$crName} on {$bookingDate} (" . substr($startTime, 0, 5) . " - " . substr($endTime, 0, 5) . "). Review and take action.";
        $notifUrl = "/edu/admin/classroom-bookings.php?id={$bookingId}";
        
        NotificationService::broadcast('admin', $notifTitle, $notifMsg, 'classes', 'normal', $notifUrl, null, $userId);

        return [
            'booking_id' => $bookingId,
            'status'     => 'pending',
            'message'    => 'Booking request submitted successfully and is pending administrator approval.'
        ];
    }

    /**
     * Edit a pending booking request before administrator approval (Staff)
     */
    public static function updateBooking(int $bookingId, array $data, int $facultyUserId, int $facultyId): array {
        $db = getDBConnection();

        $stmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ?");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            throw new RuntimeException("Booking not found.");
        }
        if ((int)$booking['requested_by'] !== $facultyId) {
            throw new RuntimeException("Unauthorized: You can only edit your own booking requests.");
        }
        if ($booking['status'] !== self::STATUS_PENDING) {
            throw new RuntimeException("Only pending booking requests can be edited. This booking is already {$booking['status']}.");
        }

        $title          = trim($data['booking_title'] ?? $booking['booking_title']);
        $purpose        = trim($data['purpose'] ?? $booking['purpose']);
        $classroomId    = (int)($data['classroom_id'] ?? $booking['classroom_id']);
        $bookingDate    = trim($data['booking_date'] ?? $booking['booking_date']);
        $startTime      = self::normalizeTime($data['start_time'] ?? $booking['start_time']);
        $endTime        = self::normalizeTime($data['end_time'] ?? $booking['end_time']);
        $participants   = max(1, (int)($data['expected_participants'] ?? $booking['expected_participants']));
        $bookingType    = strtolower(trim($data['booking_type'] ?? $booking['booking_type']));
        $notes          = isset($data['notes']) ? trim($data['notes']) : $booking['notes'];

        // Availability check ignoring current booking
        $avail = self::checkAvailability($classroomId, $bookingDate, $startTime, $endTime, $participants, $bookingId);
        if (!$avail['available']) {
            throw new RuntimeException("Classroom conflict: " . implode(" ", $avail['reasons']));
        }

        $upStmt = $db->prepare("
            UPDATE classroom_bookings SET
                booking_title = ?, purpose = ?, classroom_id = ?,
                booking_date = ?, start_time = ?, end_time = ?,
                expected_participants = ?, booking_type = ?, notes = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $upStmt->execute([
            $title, $purpose, $classroomId, $bookingDate,
            $startTime, $endTime, $participants, $bookingType,
            $notes, $bookingId
        ]);

        self::logAudit($bookingId, 'EDITED', 'pending', 'pending', $facultyUserId, 'Requester updated booking details prior to approval');

        return [
            'booking_id' => $bookingId,
            'message'    => 'Booking request updated successfully.'
        ];
    }

    /**
     * Helper to get requester user details and classroom info for notifications
     */
    private static function getRequesterNotificationInfo(int $bookingId): ?array {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT b.id, b.requester_type, b.requester_user_id, b.booking_title, b.booking_date, b.start_time, b.end_time,
                   c.classroom_name,
                   COALESCE(f.user_id, s.user_id, b.requester_user_id) as user_id,
                   COALESCE(f.name, s.name, 'Requester') as requester_name
            FROM classroom_bookings b
            JOIN classrooms c ON b.classroom_id = c.id
            LEFT JOIN faculty f ON (b.requester_type = 'faculty' AND b.requested_by = f.id)
            LEFT JOIN students s ON (b.requester_type = 'student' AND b.requested_by = s.id)
            WHERE b.id = ?
        ");
        $stmt->execute([$bookingId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Approve a booking request (Administrator)
     * Concurrency-Safe: Uses InnoDB row-level locking (SELECT ... FOR UPDATE) and transaction.
     */
    public static function approveBooking(int $bookingId, int $adminUserId, ?string $adminNote = null): array {
        $db = getDBConnection();

        try {
            $db->beginTransaction();

            // Lock row for concurrency safety
            $stmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ? FOR UPDATE");
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                $db->rollBack();
                throw new RuntimeException("Booking #{$bookingId} does not exist.");
            }

            if ($booking['status'] === self::STATUS_APPROVED) {
                $db->rollBack();
                throw new RuntimeException("Booking #{$bookingId} is already approved.");
            }

            if ($booking['status'] !== self::STATUS_PENDING) {
                $db->rollBack();
                throw new RuntimeException("Cannot approve booking with status '{$booking['status']}'.");
            }

            // Perform strict conflict check inside transaction
            $avail = self::checkAvailability(
                (int)$booking['classroom_id'],
                $booking['booking_date'],
                $booking['start_time'],
                $booking['end_time'],
                (int)$booking['expected_participants'],
                $bookingId
            );

            if (!$avail['available']) {
                $db->rollBack();
                throw new RuntimeException("Cannot approve: Overlap conflict detected. " . implode(" ", $avail['reasons']));
            }

            // Update booking to approved
            $upStmt = $db->prepare("
                UPDATE classroom_bookings SET
                    status = 'approved',
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    admin_note = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $upStmt->execute([$adminUserId, $adminNote, $bookingId]);

            // Audit log
            self::logAudit($bookingId, 'APPROVED', 'pending', 'approved', $adminUserId, $adminNote ?: 'Booking approved by administrator');

            $db->commit();

            // Notify Requester (Faculty or Student)
            $info = self::getRequesterNotificationInfo($bookingId);
            if ($info && !empty($info['user_id'])) {
                $isStudent = ($info['requester_type'] === 'student');
                $notifTitle = "Classroom Booking Approved: {$info['classroom_name']}";
                $notifMsg = "Your booking '{$booking['booking_title']}' for {$info['classroom_name']} on {$booking['booking_date']} (" . substr($booking['start_time'], 0, 5) . " - " . substr($booking['end_time'], 0, 5) . ") has been approved." . ($adminNote ? " Note: {$adminNote}" : "");
                $notifUrl = $isStudent ? "/edu/student/bookings.php?id={$bookingId}" : "/edu/faculty/bookings.php?id={$bookingId}";
                NotificationService::send((int)$info['user_id'], $notifTitle, $notifMsg, 'classes', 'high', $notifUrl);
            }

            return [
                'booking_id' => $bookingId,
                'status'     => 'approved',
                'message'    => "Classroom booking #{$bookingId} approved successfully."
            ];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reject a booking request (Administrator)
     */
    public static function rejectBooking(int $bookingId, int $adminUserId, string $reason): array {
        $db = getDBConnection();
        $reason = trim($reason);

        if (empty($reason)) {
            throw new InvalidArgumentException("A reason is strictly required when rejecting a classroom booking.");
        }

        $stmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ?");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            throw new RuntimeException("Booking not found.");
        }
        if ($booking['status'] !== self::STATUS_PENDING) {
            throw new RuntimeException("Cannot reject booking with status '{$booking['status']}'.");
        }

        $upStmt = $db->prepare("
            UPDATE classroom_bookings SET
                status = 'rejected',
                reviewed_by = ?,
                reviewed_at = NOW(),
                rejection_reason = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $upStmt->execute([$adminUserId, $reason, $bookingId]);

        self::logAudit($bookingId, 'REJECTED', 'pending', 'rejected', $adminUserId, $reason);

        // Notify Requester
        $info = self::getRequesterNotificationInfo($bookingId);
        if ($info && !empty($info['user_id'])) {
            $isStudent = ($info['requester_type'] === 'student');
            $notifTitle = "Classroom Booking Rejected: {$booking['booking_title']}";
            $notifMsg = "Your booking request for {$info['classroom_name']} on {$booking['booking_date']} was declined. Reason: {$reason}";
            $notifUrl = $isStudent ? "/edu/student/bookings.php?id={$bookingId}" : "/edu/faculty/bookings.php?id={$bookingId}";
            NotificationService::send((int)$info['user_id'], $notifTitle, $notifMsg, 'classes', 'normal', $notifUrl);
        }

        return [
            'booking_id' => $bookingId,
            'status'     => 'rejected',
            'message'    => "Booking request rejected."
        ];
    }

    /**
     * Reschedule a booking request to a different room or time slot (Administrator)
     */
    public static function rescheduleBooking(
        int $bookingId,
        int $adminUserId,
        int $newClassroomId,
        string $newDate,
        string $newStartTime,
        string $newEndTime,
        ?string $adminReason = null
    ): array {
        $db = getDBConnection();
        $newStartTime = self::normalizeTime($newStartTime);
        $newEndTime   = self::normalizeTime($newEndTime);

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ? FOR UPDATE");
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                $db->rollBack();
                throw new RuntimeException("Booking not found.");
            }

            if (in_array($booking['status'], [self::STATUS_CANCELLED, self::STATUS_COMPLETED])) {
                $db->rollBack();
                throw new RuntimeException("Cannot reschedule a {$booking['status']} booking.");
            }

            // Verify new slot availability
            $avail = self::checkAvailability(
                $newClassroomId,
                $newDate,
                $newStartTime,
                $newEndTime,
                (int)$booking['expected_participants'],
                $bookingId
            );

            if (!$avail['available']) {
                $db->rollBack();
                throw new RuntimeException("New slot conflict: " . implode(" ", $avail['reasons']));
            }

            $oldStatus = $booking['status'];
            $rescheduleNote = "Rescheduled from {$booking['booking_date']} (" . substr($booking['start_time'], 0, 5) . "-" . substr($booking['end_time'], 0, 5) . ") to {$newDate} (" . substr($newStartTime, 0, 5) . "-" . substr($newEndTime, 0, 5) . ")." . ($adminReason ? " Reason: {$adminReason}" : "");

            $upStmt = $db->prepare("
                UPDATE classroom_bookings SET
                    classroom_id = ?,
                    booking_date = ?,
                    start_time = ?,
                    end_time = ?,
                    status = 'approved',
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    admin_note = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $upStmt->execute([$newClassroomId, $newDate, $newStartTime, $newEndTime, $adminUserId, $rescheduleNote, $bookingId]);

            self::logAudit($bookingId, 'RESCHEDULED', $oldStatus, 'approved', $adminUserId, $rescheduleNote);

            $db->commit();

            // Notify Requester
            $info = self::getRequesterNotificationInfo($bookingId);
            if ($info && !empty($info['user_id'])) {
                $isStudent = ($info['requester_type'] === 'student');
                $notifTitle = "Booking Rescheduled & Approved: {$info['classroom_name']}";
                $notifMsg = "Your booking '{$booking['booking_title']}' has been rescheduled to {$info['classroom_name']} on {$newDate} (" . substr($newStartTime, 0, 5) . " - " . substr($newEndTime, 0, 5) . ")." . ($adminReason ? " Reason: {$adminReason}" : "");
                $notifUrl = $isStudent ? "/edu/student/bookings.php?id={$bookingId}" : "/edu/faculty/bookings.php?id={$bookingId}";
                NotificationService::send((int)$info['user_id'], $notifTitle, $notifMsg, 'classes', 'high', $notifUrl);
            }

            return [
                'booking_id' => $bookingId,
                'status'     => 'approved',
                'message'    => "Booking rescheduled and approved successfully."
            ];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel a booking (Staff for pending, Admin for any)
     */
    public static function cancelBooking(int $bookingId, int $userId, string $role, ?string $reason = null): array {
        $db = getDBConnection();
        $reason = trim($reason ?? '');

        $stmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ?");
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            throw new RuntimeException("Booking not found.");
        }

        if ($booking['status'] === self::STATUS_CANCELLED) {
            throw new RuntimeException("Booking is already cancelled.");
        }

        // Permission check
        if ($role === 'Faculty') {
            $facStmt = $db->prepare("SELECT id FROM faculty WHERE user_id = ?");
            $facStmt->execute([$userId]);
            $facultyId = (int)$facStmt->fetchColumn();

            if ($facultyId !== (int)$booking['requested_by'] || $booking['requester_type'] !== 'faculty') {
                throw new RuntimeException("Unauthorized: You can only cancel your own bookings.");
            }
            if ($booking['status'] === self::STATUS_APPROVED && empty($reason)) {
                throw new InvalidArgumentException("Please provide a reason for cancelling an approved booking.");
            }
        } elseif ($role === 'Student') {
            $stuStmt = $db->prepare("SELECT id FROM students WHERE user_id = ?");
            $stuStmt->execute([$userId]);
            $studentId = (int)$stuStmt->fetchColumn();

            if ($studentId !== (int)$booking['requested_by'] || $booking['requester_type'] !== 'student') {
                throw new RuntimeException("Unauthorized: You can only cancel your own bookings.");
            }
            if ($booking['status'] === self::STATUS_APPROVED && empty($reason)) {
                throw new InvalidArgumentException("Please provide a reason for cancelling an approved booking.");
            }
        } elseif ($role !== 'Admin') {
            throw new RuntimeException("Unauthorized to cancel this booking.");
        }

        if (empty($reason)) {
            $reason = ($role === 'Admin') ? "Cancelled by Administrator" : "Cancelled by requester";
        }

        $oldStatus = $booking['status'];
        $upStmt = $db->prepare("
            UPDATE classroom_bookings SET
                status = 'cancelled',
                cancelled_by = ?,
                cancelled_at = NOW(),
                cancellation_reason = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $upStmt->execute([$userId, $reason, $bookingId]);

        self::logAudit($bookingId, 'CANCELLED', $oldStatus, 'cancelled', $userId, $reason);

        // Notify affected parties
        $info = self::getRequesterNotificationInfo($bookingId);

        if ($role === 'Admin' && $info && !empty($info['user_id'])) {
            $isStudent = ($info['requester_type'] === 'student');
            $notifTitle = "Booking Cancelled by Admin: {$booking['booking_title']}";
            $notifMsg = "Your approved reservation for {$info['classroom_name']} on {$booking['booking_date']} was cancelled. Reason: {$reason}";
            $notifUrl = $isStudent ? "/edu/student/bookings.php?id={$bookingId}" : "/edu/faculty/bookings.php?id={$bookingId}";
            NotificationService::send((int)$info['user_id'], $notifTitle, $notifMsg, 'classes', 'high', $notifUrl);
        } elseif ($role === 'Faculty' || $role === 'Student') {
            // Notify admin of requester cancellation
            $actorLabel = $role === 'Student' ? 'Student' : 'Faculty';
            $notifTitle = "{$actorLabel} Cancelled Booking: {$booking['booking_title']}";
            $notifMsg = "{$info['requester_name']} cancelled their booking for {$info['classroom_name']} on {$booking['booking_date']}. Reason: {$reason}";
            $notifUrl = "/edu/admin/classroom-bookings.php?id={$bookingId}";
            NotificationService::broadcast('admin', $notifTitle, $notifMsg, 'classes', 'normal', $notifUrl);
        }

        return [
            'booking_id' => $bookingId,
            'status'     => 'cancelled',
            'message'    => "Booking cancelled successfully."
        ];
    }

    /**
     * Administrative Block of a Classroom (Maintenance / Institutional Event)
     */
    public static function blockClassroom(
        int $classroomId,
        string $date,
        string $startTime,
        string $endTime,
        string $title,
        string $reason,
        int $adminUserId
    ): array {
        $db = getDBConnection();
        $startTime = self::normalizeTime($startTime);
        $endTime   = self::normalizeTime($endTime);

        $avail = self::checkAvailability($classroomId, $date, $startTime, $endTime);
        if (!$avail['available']) {
            throw new RuntimeException("Cannot block classroom: Overlap conflict. " . implode(" ", $avail['reasons']));
        }

        // Get admin's faculty record or default to 1
        $adminFacId = 1;
        $stmt = $db->prepare("
            INSERT INTO classroom_bookings (
                booking_title, purpose, requested_by, classroom_id,
                booking_date, start_time, end_time, expected_participants,
                booking_type, notes, status, reviewed_by, reviewed_at,
                admin_note, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 'maintenance', ?, 'approved', ?, NOW(), ?, NOW(), NOW())
        ");
        $stmt->execute([
            $title,
            $reason,
            $adminFacId,
            $classroomId,
            $date,
            $startTime,
            $endTime,
            $reason,
            $adminUserId,
            "Classroom blocked for institutional maintenance / exclusive event."
        ]);

        $bookingId = (int)$db->lastInsertId();
        self::logAudit($bookingId, 'BLOCKED', null, 'approved', $adminUserId, "Classroom blocked for: {$title} ({$reason})");

        return [
            'booking_id' => $bookingId,
            'message'    => "Classroom successfully blocked."
        ];
    }

    /**
     * Get booking details along with requester, classroom specs, and audit trail
     */
    public static function getBookingDetails(int $bookingId): ?array {
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT b.*,
                   c.classroom_name, c.building_name, c.room_number, c.floor, c.capacity as room_capacity,
                   c.has_projector, c.has_smart_board, c.has_ac, c.has_audio_system, c.facilities,
                   COALESCE(f.name, s.name, u_req.username, 'Requester') as requester_name,
                   COALESCE(f.email, s.email, u_req.email, '') as requester_email,
                   COALESCE(f.mobile, s.mobile, '') as requester_mobile,
                   CASE 
                       WHEN b.requester_type = 'student' THEN CONCAT('Student (', COALESCE(s.register_number, 'N/A'), ')')
                       ELSE COALESCE(f.designation, 'Faculty Member')
                   END as requester_designation,
                   COALESCE(f.employee_id, s.register_number, '') as requester_emp_id,
                   s.register_number as student_register_number,
                   COALESCE(d.name, d_s.name) as department_name,
                   COALESCE(d.code, d_s.code) as department_code,
                   COALESCE(sec.name, sec_s.name) as section_name,
                   cls.name as class_name,
                   u_rev.username as reviewer_username,
                   u_can.username as canceller_username
            FROM classroom_bookings b
            JOIN classrooms c ON b.classroom_id = c.id
            LEFT JOIN faculty f ON (b.requester_type = 'faculty' AND b.requested_by = f.id)
            LEFT JOIN students s ON (b.requester_type = 'student' AND b.requested_by = s.id)
            LEFT JOIN users u_req ON b.requester_user_id = u_req.id
            LEFT JOIN departments d ON b.department_id = d.id
            LEFT JOIN departments d_s ON s.department_id = d_s.id
            LEFT JOIN sections sec ON b.section_id = sec.id
            LEFT JOIN sections sec_s ON s.section_id = sec_s.id
            LEFT JOIN classes cls ON b.class_id = cls.id
            LEFT JOIN users u_rev ON b.reviewed_by = u_rev.id
            LEFT JOIN users u_can ON b.cancelled_by = u_can.id
            WHERE b.id = ?
        ");
        $stmt->execute([$bookingId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) return null;

        $auditStmt = $db->prepare("
            SELECT a.*, u.username as performer_username, u.role_name as performer_role
            FROM classroom_booking_audit a
            JOIN users u ON a.performed_by = u.id
            WHERE a.booking_id = ?
            ORDER BY a.created_at ASC
        ");
        $auditStmt->execute([$bookingId]);
        $row['audit_trail'] = $auditStmt->fetchAll(PDO::FETCH_ASSOC);

        // Check if an interactive session exists for this booking
        $sessStmt = $db->prepare("SELECT id, session_code, status, started_at, ended_at FROM presentation_sessions WHERE booking_id = ? ORDER BY id DESC LIMIT 1");
        $sessStmt->execute([$bookingId]);
        $row['classroom_session'] = $sessStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        return $row;
    }

    /**
     * Get paginated staff bookings
     */
    public static function getStaffBookings(int $facultyId, array $filters = [], int $page = 1, int $limit = 15): array {
        $db = getDBConnection();
        $offset = ($page - 1) * $limit;

        $conditions = ["b.requester_type = 'faculty' AND b.requested_by = ?"];
        $params = [$facultyId];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $conditions[] = "b.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['date'])) {
            $conditions[] = "b.booking_date = ?";
            $params[] = $filters['date'];
        }
        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $conditions[] = "(b.booking_title LIKE ? OR b.purpose LIKE ? OR c.classroom_name LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $where = implode(" AND ", $conditions);

        $countSql = "SELECT COUNT(*) FROM classroom_bookings b JOIN classrooms c ON b.classroom_id = c.id WHERE $where";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $totalItems = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT b.*, c.classroom_name, c.building_name, c.room_number, c.capacity as room_capacity,
                   d.name as department_name, sec.name as section_name,
                   (SELECT COUNT(*) FROM presentation_sessions ps WHERE ps.booking_id = b.id) as has_session
            FROM classroom_bookings b
            JOIN classrooms c ON b.classroom_id = c.id
            LEFT JOIN departments d ON b.department_id = d.id
            LEFT JOIN sections sec ON b.section_id = sec.id
            WHERE $where
            ORDER BY b.booking_date DESC, b.start_time DESC
            LIMIT $limit OFFSET $offset
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Calculate status counts for staff filter tabs
        $countsStmt = $db->prepare("
            SELECT status, COUNT(*) as count 
            FROM classroom_bookings 
            WHERE requester_type = 'faculty' AND requested_by = ? 
            GROUP BY status
        ");
        $countsStmt->execute([$facultyId]);
        $statusCounts = [
            'all'       => $totalItems,
            'pending'   => 0,
            'approved'  => 0,
            'rejected'  => 0,
            'cancelled' => 0,
            'completed' => 0
        ];
        foreach ($countsStmt->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $statusCounts[$sc['status']] = (int)$sc['count'];
        }
        $statusCounts['all'] = array_sum(array_diff_key($statusCounts, ['all' => 0]));

        return [
            'bookings'      => $rows,
            'status_counts' => $statusCounts,
            'pagination'    => [
                'current_page' => $page,
                'per_page'     => $limit,
                'total_items'  => $totalItems,
                'total_pages'  => (int)ceil($totalItems / $limit)
            ]
        ];
    }

    /**
     * Get paginated student bookings
     */
    public static function getStudentBookings(int $studentId, array $filters = [], int $page = 1, int $limit = 15): array {
        $db = getDBConnection();
        $offset = ($page - 1) * $limit;

        $conditions = ["b.requester_type = 'student' AND b.requested_by = ?"];
        $params = [$studentId];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $conditions[] = "b.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['date'])) {
            $conditions[] = "b.booking_date = ?";
            $params[] = $filters['date'];
        }
        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $conditions[] = "(b.booking_title LIKE ? OR b.purpose LIKE ? OR c.classroom_name LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $where = implode(" AND ", $conditions);

        $countSql = "SELECT COUNT(*) FROM classroom_bookings b JOIN classrooms c ON b.classroom_id = c.id WHERE $where";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $totalItems = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT b.*, c.classroom_name, c.building_name, c.room_number, c.capacity as room_capacity,
                   c.floor, c.facilities, c.has_projector, c.has_smart_board, c.has_ac, c.has_audio_system,
                   s.name as requester_name, s.register_number as student_register_number,
                   COALESCE(d.name, '') as department_name, COALESCE(sec.name, '') as section_name,
                   (SELECT COUNT(*) FROM presentation_sessions ps WHERE ps.booking_id = b.id) as has_session
            FROM classroom_bookings b
            JOIN classrooms c ON b.classroom_id = c.id
            JOIN students s ON b.requested_by = s.id
            LEFT JOIN departments d ON (b.department_id = d.id OR s.department_id = d.id)
            LEFT JOIN sections sec ON (b.section_id = sec.id OR s.section_id = sec.id)
            WHERE $where
            ORDER BY b.booking_date DESC, b.start_time DESC
            LIMIT $limit OFFSET $offset
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Status counts for student filter tabs
        $countsStmt = $db->prepare("
            SELECT status, COUNT(*) as count 
            FROM classroom_bookings 
            WHERE requester_type = 'student' AND requested_by = ? 
            GROUP BY status
        ");
        $countsStmt->execute([$studentId]);
        $statusCounts = [
            'all'       => $totalItems,
            'pending'   => 0,
            'approved'  => 0,
            'rejected'  => 0,
            'cancelled' => 0,
            'completed' => 0
        ];
        foreach ($countsStmt->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $statusCounts[$sc['status']] = (int)$sc['count'];
        }
        $statusCounts['all'] = array_sum(array_diff_key($statusCounts, ['all' => 0]));

        return [
            'bookings'      => $rows,
            'status_counts' => $statusCounts,
            'pagination'    => [
                'current_page' => $page,
                'per_page'     => $limit,
                'total_items'  => $totalItems,
                'total_pages'  => (int)ceil($totalItems / $limit)
            ]
        ];
    }

    /**
     * Get paginated admin booking requests list with comprehensive filters
     */
    public static function getAdminBookings(array $filters = [], int $page = 1, int $limit = 20): array {
        $db = getDBConnection();
        $offset = ($page - 1) * $limit;

        $conditions = ["1=1"];
        $params = [];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $conditions[] = "b.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['date'])) {
            $conditions[] = "b.booking_date = ?";
            $params[] = $filters['date'];
        }
        if (!empty($filters['classroom_id'])) {
            $conditions[] = "b.classroom_id = ?";
            $params[] = (int)$filters['classroom_id'];
        }
        if (!empty($filters['department_id'])) {
            $conditions[] = "b.department_id = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['requested_by'])) {
            $conditions[] = "b.requested_by = ?";
            $params[] = (int)$filters['requested_by'];
        }
        if (!empty($filters['requester_type']) && in_array($filters['requester_type'], ['faculty', 'student'])) {
            $conditions[] = "b.requester_type = ?";
            $params[] = $filters['requester_type'];
        }
        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $conditions[] = "(b.booking_title LIKE ? OR b.purpose LIKE ? OR f.name LIKE ? OR s.name LIKE ? OR s.register_number LIKE ? OR c.classroom_name LIKE ?)";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $where = implode(" AND ", $conditions);

        $countSql = "
            SELECT COUNT(*) 
            FROM classroom_bookings b 
            JOIN classrooms c ON b.classroom_id = c.id 
            LEFT JOIN faculty f ON (b.requester_type = 'faculty' AND b.requested_by = f.id)
            LEFT JOIN students s ON (b.requester_type = 'student' AND b.requested_by = s.id)
            LEFT JOIN users u_req ON b.requester_user_id = u_req.id
            WHERE $where
        ";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $totalItems = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT b.*,
                   c.classroom_name, c.building_name, c.room_number, c.capacity as room_capacity,
                   COALESCE(f.name, s.name, u_req.username, 'Requester') as requester_name,
                   COALESCE(f.email, s.email, u_req.email, '') as requester_email,
                   CASE 
                       WHEN b.requester_type = 'student' THEN CONCAT('Student (', COALESCE(s.register_number, 'N/A'), ')')
                       ELSE COALESCE(f.designation, 'Faculty Member')
                   END as requester_designation,
                   s.register_number as student_register_number,
                   COALESCE(d.name, d_s.name) as department_name,
                   COALESCE(sec.name, sec_s.name) as section_name,
                   u_rev.username as reviewer_username
            FROM classroom_bookings b
            JOIN classrooms c ON b.classroom_id = c.id
            LEFT JOIN faculty f ON (b.requester_type = 'faculty' AND b.requested_by = f.id)
            LEFT JOIN students s ON (b.requester_type = 'student' AND b.requested_by = s.id)
            LEFT JOIN users u_req ON b.requester_user_id = u_req.id
            LEFT JOIN departments d ON b.department_id = d.id
            LEFT JOIN departments d_s ON s.department_id = d_s.id
            LEFT JOIN sections sec ON b.section_id = sec.id
            LEFT JOIN sections sec_s ON s.section_id = sec_s.id
            LEFT JOIN users u_rev ON b.reviewed_by = u_rev.id
            WHERE $where
            ORDER BY 
                CASE WHEN b.status = 'pending' THEN 0 ELSE 1 END ASC,
                b.booking_date ASC, b.start_time ASC
            LIMIT $limit OFFSET $offset
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Telemetry counts
        $countsStmt = $db->query("SELECT status, COUNT(*) as count FROM classroom_bookings GROUP BY status");
        $statusCounts = [
            'all'           => (int)$db->query("SELECT COUNT(*) FROM classroom_bookings")->fetchColumn(),
            'pending'       => 0,
            'approved'      => 0,
            'rejected'      => 0,
            'cancelled'     => 0,
            'completed'     => 0,
            'faculty_count' => (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE requester_type = 'faculty'")->fetchColumn(),
            'student_count' => (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE requester_type = 'student'")->fetchColumn()
        ];
        foreach ($countsStmt->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $statusCounts[$sc['status']] = (int)$sc['count'];
        }

        return [
            'bookings'      => $rows,
            'status_counts' => $statusCounts,
            'pagination'    => [
                'current_page' => $page,
                'per_page'     => $limit,
                'total_items'  => $totalItems,
                'total_pages'  => (int)ceil($totalItems / $limit)
            ]
        ];
    }

    /**
     * Get Combined Calendar Events (Approved Bookings + Pending Requests + Published Timetable)
     * For Daily, Weekly, and Monthly visual schedule calendars.
     */
    public static function getCalendarEvents(string $startDate, string $endDate, ?int $classroomId = null): array {
        $db = getDBConnection();
        $events = [];

        // 1. Fetch Bookings (Approved & Pending)
        $bSql = "
            SELECT b.*, c.classroom_name, c.room_number, c.building_name,
                   COALESCE(f.name, s.name, 'Requester') as requester_name,
                   COALESCE(d.name, '') as department_name
            FROM classroom_bookings b
            JOIN classrooms c ON b.classroom_id = c.id
            LEFT JOIN faculty f ON (b.requester_type = 'faculty' AND b.requested_by = f.id)
            LEFT JOIN students s ON (b.requester_type = 'student' AND b.requested_by = s.id)
            LEFT JOIN departments d ON b.department_id = d.id
            WHERE b.booking_date BETWEEN ? AND ?
              AND b.status IN ('approved', 'pending')
        ";
        $bParams = [$startDate, $endDate];

        if ($classroomId && $classroomId > 0) {
            $bSql .= " AND b.classroom_id = ?";
            $bParams[] = $classroomId;
        }

        $bStmt = $db->prepare($bSql);
        $bStmt->execute($bParams);
        $bookings = $bStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($bookings as $b) {
            $isApproved = ($b['status'] === 'approved');
            $events[] = [
                'id'          => 'booking_' . $b['id'],
                'booking_id'  => (int)$b['id'],
                'type'        => 'booking',
                'title'       => ($isApproved ? 'Confirmed: ' : 'Pending: ') . $b['booking_title'],
                'start'       => $b['booking_date'] . 'T' . $b['start_time'],
                'end'         => $b['booking_date'] . 'T' . $b['end_time'],
                'date'        => $b['booking_date'],
                'start_time'  => substr($b['start_time'], 0, 5),
                'end_time'    => substr($b['end_time'], 0, 5),
                'status'      => $b['status'],
                'classroom'   => $b['classroom_name'],
                'classroom_id'=> (int)$b['classroom_id'],
                'requester'   => $b['requester_name'],
                'booking_type'=> $b['booking_type'],
                'purpose'     => $b['purpose'],
                'color'       => $isApproved ? '#16a34a' : '#d97706', // Green for approved, Amber for pending
                'textColor'   => '#ffffff'
            ];
        }

        // 2. Fetch Published Timetable Classes within the date range
        $cur = strtotime($startDate);
        $end = strtotime($endDate);

        $tSql = "
            SELECT t.*, c.classroom_name, c.room_number,
                   sub.subject_name, sub.subject_code, f.name as faculty_name, sec.name as section_name
            FROM timetables t
            JOIN classrooms c ON t.classroom_id = c.id
            JOIN subjects sub ON t.subject_id = sub.id
            JOIN faculty f ON t.faculty_id = f.id
            JOIN sections sec ON t.section_id = sec.id
            WHERE t.status = 'scheduled'
              AND t.is_published = 1
        ";
        $tParams = [];
        if ($classroomId && $classroomId > 0) {
            $tSql .= " AND t.classroom_id = ?";
            $tParams[] = $classroomId;
        }
        $tStmt = $db->prepare($tSql);
        $tStmt->execute($tParams);
        $timetableClasses = $tStmt->fetchAll(PDO::FETCH_ASSOC);

        // Map timetable slots by day_of_week
        $slotsByDay = [];
        foreach ($timetableClasses as $tc) {
            $slotsByDay[$tc['day_of_week']][] = $tc;
        }

        // Iterate through each date in the range and instantiate timetable slots
        while ($cur <= $end) {
            $dateStr = date('Y-m-d', $cur);
            $dayName = date('l', $cur);

            if (!empty($slotsByDay[$dayName])) {
                foreach ($slotsByDay[$dayName] as $slot) {
                    $events[] = [
                        'id'          => 'timetable_' . $slot['id'] . '_' . $dateStr,
                        'timetable_id'=> (int)$slot['id'],
                        'type'        => 'timetable',
                        'title'       => "Class: {$slot['subject_code']} ({$slot['section_name']})",
                        'start'       => $dateStr . 'T' . $slot['start_time'],
                        'end'         => $dateStr . 'T' . $slot['end_time'],
                        'date'        => $dateStr,
                        'start_time'  => substr($slot['start_time'], 0, 5),
                        'end_time'    => substr($slot['end_time'], 0, 5),
                        'status'      => 'published_timetable',
                        'classroom'   => $slot['classroom_name'],
                        'classroom_id'=> (int)$slot['classroom_id'],
                        'faculty'     => $slot['faculty_name'],
                        'subject'     => $slot['subject_name'],
                        'section'     => $slot['section_name'],
                        'color'       => '#2563eb', // Blue for regular timetable
                        'textColor'   => '#ffffff'
                    ];
                }
            }
            $cur = strtotime('+1 day', $cur);
        }

        return $events;
    }

    /**
     * Get pending approval count for admin telemetry badge
     */
    public static function getPendingCount(): int {
        $db = getDBConnection();
        return (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'pending'")->fetchColumn();
    }

    /**
     * Log an action in classroom_booking_audit
     */
    public static function logAudit(
        int $bookingId,
        string $action,
        ?string $oldStatus,
        ?string $newStatus,
        int $performedBy,
        ?string $reason = null,
        ?array $details = null
    ): void {
        try {
            $db = getDBConnection();
            $stmt = $db->prepare("
                INSERT INTO classroom_booking_audit (
                    booking_id, action, old_status, new_status,
                    performed_by, reason, details, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $bookingId,
                $action,
                $oldStatus,
                $newStatus,
                $performedBy,
                $reason,
                $details ? json_encode($details) : null
            ]);
        } catch (Exception $e) {
            // Ignore audit insert failure to avoid failing main transaction
        }
    }

    /**
     * Helper to normalize time to HH:MM:00
     */
    public static function normalizeTime(string $time): ?string {
        $time = trim($time);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $matches)) {
            $h = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $m = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
            $s = isset($matches[3]) ? str_pad($matches[3], 2, '0', STR_PAD_LEFT) : '00';
            return "{$h}:{$m}:{$s}";
        }
        $ts = strtotime($time);
        return $ts ? date('H:i:s', $ts) : null;
    }
}
