<?php
/**
 * EduSync Smart Classroom Booking Authority, Availability & Concurrency Service
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ClassroomBookingService.php';

class ClassroomBookingAuthorityService {
    public static function isDesignatedApprover(int $facultyId): bool {
        if ($facultyId <= 0) return false;
        $db = getDBConnection();
        $stmt = $db->prepare("
            SELECT cba.id
            FROM classroom_booking_authority cba
            JOIN faculty f ON cba.staff_id = f.id
            WHERE cba.staff_id = ? AND cba.authority_status = 'active' AND f.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$facultyId]);
        return (bool)$stmt->fetchColumn();
    }

    public static function getActiveAuthority(): ?array {
        $db = getDBConnection();
        $stmt = $db->query("
            SELECT cba.*, f.name AS staff_name, f.employee_id, f.designation, f.email, f.status AS staff_status,
                   d.name AS department_name
            FROM classroom_booking_authority cba
            JOIN faculty f ON cba.staff_id = f.id
            LEFT JOIN departments d ON COALESCE(cba.department_id, f.department_id) = d.id
            WHERE cba.authority_status = 'active'
            ORDER BY cba.id DESC
            LIMIT 1
        ");
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function getAuthorityHistory(): array {
        $db = getDBConnection();
        return $db->query("
            SELECT cba.*, f.name AS staff_name, f.employee_id, f.designation, f.email, f.status AS staff_status,
                   d.name AS department_name, u.username AS assigned_by_user
            FROM classroom_booking_authority cba
            JOIN faculty f ON cba.staff_id = f.id
            LEFT JOIN departments d ON COALESCE(cba.department_id, f.department_id) = d.id
            LEFT JOIN users u ON cba.assigned_by = u.id
            ORDER BY cba.id DESC
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function designateApprover(int $staffId, ?int $departmentId, int $assignedByUserId): array {
        $db = getDBConnection();
        $db->beginTransaction();
        try {
            $fStmt = $db->prepare("SELECT id, user_id, name, department_id, status FROM faculty WHERE id = ? FOR UPDATE");
            $fStmt->execute([$staffId]);
            $staff = $fStmt->fetch(PDO::FETCH_ASSOC);
            if (!$staff || $staff['status'] !== 'active') {
                throw new RuntimeException('Selected staff member must be an active faculty member.');
            }

            $prev = self::getActiveAuthority();
            $db->exec("UPDATE classroom_booking_authority SET authority_status = 'inactive', effective_to = CURDATE() WHERE authority_status = 'active'");

            $deptToSave = $departmentId ?: ($staff['department_id'] ? (int)$staff['department_id'] : null);
            $ins = $db->prepare("
                INSERT INTO classroom_booking_authority (staff_id, department_id, assigned_by, effective_from, authority_status)
                VALUES (?, ?, ?, CURDATE(), 'active')
            ");
            $ins->execute([$staffId, $deptToSave, $assignedByUserId]);
            $newId = (int)$db->lastInsertId();

            self::notifyUser((int)$staff['user_id'], 'Classroom Booking Approval Authority Assigned', 'You have been designated by HOD as the Classroom Booking Approval Authority.');
            if ($prev && !empty($prev['staff_id']) && (int)$prev['staff_id'] !== $staffId) {
                $oldU = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
                $oldU->execute([(int)$prev['staff_id']]);
                if ($oldUid = (int)$oldU->fetchColumn()) {
                    self::notifyUser($oldUid, 'Classroom Approval Authority Changed', 'Your Classroom Booking Approval Authority role has been reassigned by HOD.');
                }
            }

            logAudit($assignedByUserId, 'BOOKING_AUTHORITY_CHANGED', 'classroom_booking_authority', $newId, "Staff #{$staffId} ({$staff['name']})");
            $db->commit();
            return ['authority_id' => $newId, 'staff_name' => $staff['name']];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function searchClassroomsAvailability(array $filters): array {
        $db = getDBConnection();
        $date = trim((string)($filters['date'] ?? ''));
        $startTime = ClassroomBookingService::normalizeTime((string)($filters['start_time'] ?? ''));
        $endTime   = ClassroomBookingService::normalizeTime((string)($filters['end_time'] ?? ''));
        $minCap    = (int)($filters['min_capacity'] ?? 0);
        $roomType  = trim((string)($filters['classroom_type'] ?? ''));
        $deptId    = !empty($filters['department_id']) ? (int)$filters['department_id'] : null;
        $reqFacs   = is_array($filters['facilities'] ?? null) ? $filters['facilities'] : [];

        if ($date === '' || !$startTime || !$endTime || strtotime($startTime) >= strtotime($endTime)) {
            throw new InvalidArgumentException('Valid booking date, start time, and end time are required.');
        }

        $sql = "SELECT c.*, d.name AS department_name FROM classrooms c LEFT JOIN departments d ON c.department_id = d.id WHERE 1=1";
        $params = [];
        if ($deptId) {
            $sql .= " AND (c.department_id = ? OR c.department_id IS NULL)";
            $params[] = $deptId;
        }
        if ($roomType !== '') {
            $sql .= " AND c.classroom_type = ?";
            $params[] = $roomType;
        }
        $sql .= " ORDER BY c.classroom_name ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $reqStartDt = "{$date} {$startTime}";
        $reqEndDt   = "{$date} {$endTime}";

        $results = [];
        foreach ($rooms as $room) {
            $avail = ClassroomBookingService::checkAvailability((int)$room['id'], $date, $startTime, $endTime, $minCap);
            $reasons = $avail['reasons'];
            $statusLabel = $avail['available'] ? 'Available' : 'Occupied';

            // Facility checks
            $facilityMap = [
                'projector'   => ['col' => 'has_projector', 'label' => 'Projector'],
                'smart_board' => ['col' => 'has_smart_board', 'label' => 'Smart Board'],
                'computer'    => ['col' => 'has_computer', 'label' => 'Computer'],
                'wifi'        => ['col' => 'has_wifi', 'label' => 'Wi-Fi'],
                'ac'          => ['col' => 'has_ac', 'label' => 'AC'],
            ];
            foreach ($reqFacs as $fKey) {
                if (isset($facilityMap[$fKey]) && empty($room[$facilityMap[$fKey]['col']])) {
                    $reasons[] = 'Missing required facility: ' . $facilityMap[$fKey]['label'];
                    $statusLabel = 'Occupied';
                }
            }

            // Maintenance check
            $mStmt = $db->prepare("
                SELECT maintenance_title, start_datetime, end_datetime
                FROM classroom_maintenance
                WHERE classroom_id = ? AND status = 'active'
                  AND (? < end_datetime AND ? > start_datetime)
                LIMIT 1
            ");
            $mStmt->execute([(int)$room['id'], $reqStartDt, $reqEndDt]);
            if ($maint = $mStmt->fetch(PDO::FETCH_ASSOC)) {
                $reasons[] = "Maintenance / blocked period: {$maint['maintenance_title']}";
                $statusLabel = 'Occupied';
            }

            // Pending conflict check (informational / conflict policy)
            $pStmt = $db->prepare("
                SELECT COUNT(*) FROM classroom_bookings
                WHERE classroom_id = ? AND booking_date = ? AND status = 'pending'
                  AND (? < end_time AND ? > start_time)
            ");
            $pStmt->execute([(int)$room['id'], $date, $startTime, $endTime]);
            $pendingCount = (int)$pStmt->fetchColumn();
            if ($pendingCount > 0 && empty($reasons)) {
                $reasons[] = "Pending booking conflict ({$pendingCount} pending request(s) in this slot)";
            }

            $eligible = empty($avail['conflicts']) && empty(array_filter($reasons, fn($r) => strpos($r, 'Pending booking conflict') === false)) && $room['status'] === 'active';
            if ($minCap > 0 && (int)$room['capacity'] < $minCap) $eligible = false;

            $results[] = [
                'id'            => (int)$room['id'],
                'classroom_name'=> $room['classroom_name'],
                'room_number'   => $room['room_number'],
                'building'      => $room['building_name'] ?: $room['building'],
                'floor'         => $room['floor'],
                'classroom_type'=> $room['classroom_type'] ?? 'Lecture Hall',
                'capacity'      => (int)$room['capacity'],
                'department_name'=> $room['department_name'] ?? 'General',
                'has_projector' => (int)$room['has_projector'],
                'has_smart_board'=> (int)$room['has_smart_board'],
                'has_computer'  => (int)($room['has_computer'] ?? 0),
                'has_wifi'      => (int)($room['has_wifi'] ?? 1),
                'has_ac'        => (int)$room['has_ac'],
                'available'     => $eligible,
                'status_label'  => $eligible ? ($pendingCount > 0 ? 'Available (Pending Conflict)' : 'Available') : $statusLabel,
                'pending_count' => $pendingCount,
                'reasons'       => $reasons,
            ];
        }

        return $results;
    }

    public static function createStaffBookingRequest(array $data, int $facultyId, int $userId): array {
        $db = getDBConnection();
        $date = trim((string)($data['booking_date'] ?? ''));
        $startTime = ClassroomBookingService::normalizeTime((string)($data['start_time'] ?? ''));
        $endTime   = ClassroomBookingService::normalizeTime((string)($data['end_time'] ?? ''));
        $classroomId = (int)($data['classroom_id'] ?? 0);
        $title = trim((string)($data['booking_title'] ?? ''));
        $purpose = trim((string)($data['booking_purpose'] ?? 'other'));
        $participants = max(1, (int)($data['expected_participants'] ?? 1));
        $desc = trim((string)($data['description'] ?? ''));

        if ($classroomId <= 0 || $title === '' || $date === '' || !$startTime || !$endTime) {
            throw new InvalidArgumentException('Classroom, title, date, start time, and end time are required.');
        }
        if (strtotime("{$date} {$startTime}") < time() - 300) {
            throw new InvalidArgumentException('Cannot create a classroom booking in the past.');
        }

        // Server-side availability validation
        $avail = ClassroomBookingService::checkAvailability($classroomId, $date, $startTime, $endTime, $participants);
        if (!$avail['available']) {
            throw new RuntimeException(implode(' ', $avail['reasons']));
        }
        $reqStartDt = "{$date} {$startTime}";
        $reqEndDt   = "{$date} {$endTime}";
        $mStmt = $db->prepare("SELECT maintenance_title FROM classroom_maintenance WHERE classroom_id = ? AND status = 'active' AND (? < end_datetime AND ? > start_datetime) LIMIT 1");
        $mStmt->execute([$classroomId, $reqStartDt, $reqEndDt]);
        if ($m = $mStmt->fetchColumn()) {
            throw new RuntimeException("Classroom is blocked for maintenance: {$m}");
        }

        $allowedTypes = ['lecture','extra_class','seminar','workshop','presentation','study_group','project_work','student_club','special_event','maintenance','other'];
        $bType = in_array($purpose, $allowedTypes, true) ? $purpose : 'other';
        $ref = 'BK-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $fStmt = $db->prepare("SELECT department_id, name FROM faculty WHERE id = ?");
        $fStmt->execute([$facultyId]);
        $fac = $fStmt->fetch(PDO::FETCH_ASSOC);

        $ins = $db->prepare("
            INSERT INTO classroom_bookings (
                booking_reference, booking_title, purpose, requester_type, requested_by, requester_user_id,
                classroom_id, department_id, booking_date, start_time, end_time,
                expected_participants, booking_type, notes, status
            ) VALUES (?, ?, ?, 'faculty', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $ins->execute([
            $ref, $title, $purpose, $facultyId, $userId,
            $classroomId, $fac['department_id'] ?? null, $date, $startTime, $endTime,
            $participants, $bType, $desc
        ]);
        $bookingId = (int)$db->lastInsertId();

        ClassroomBookingService::logAudit($bookingId, 'created', null, 'pending', $userId, 'Booking request submitted by staff', $ref);

        // Notify designated approver
        $auth = self::getActiveAuthority();
        if ($auth) {
            $uStmt = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
            $uStmt->execute([(int)$auth['staff_id']]);
            if ($appUid = (int)$uStmt->fetchColumn()) {
                self::notifyUser($appUid, 'New Classroom Booking Request', "{$fac['name']} requested {$avail['classroom']['classroom_name']} on {$date} ({$startTime}-{$endTime}).");
            }
        }

        return ['booking_id' => $bookingId, 'booking_reference' => $ref];
    }

    public static function approveByDesignatedStaff(int $bookingId, int $facultyId, int $userId, ?string $remarks = null): array {
        if (!self::isDesignatedApprover($facultyId)) {
            throw new RuntimeException('Forbidden: Only the HOD-designated approval staff member can approve bookings.');
        }

        $db = getDBConnection();
        $db->beginTransaction();
        try {
            $bStmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ? FOR UPDATE");
            $bStmt->execute([$bookingId]);
            $booking = $bStmt->fetch(PDO::FETCH_ASSOC);
            if (!$booking) throw new RuntimeException('Booking request not found.');
            if ($booking['status'] !== 'pending') throw new RuntimeException("Booking is already {$booking['status']}.");
            if ((int)$booking['requested_by'] === $facultyId && $booking['requester_type'] === 'faculty') {
                throw new RuntimeException('Staff cannot approve their own booking requests.');
            }

            // Lock the target classroom row to prevent concurrent approvals
            $cLock = $db->prepare("SELECT id, classroom_name FROM classrooms WHERE id = ? FOR UPDATE");
            $cLock->execute([(int)$booking['classroom_id']]);
            $room = $cLock->fetch(PDO::FETCH_ASSOC);
            if (!$room) throw new RuntimeException('Classroom not found.');

            // Recheck timetable + approved bookings + maintenance inside transaction
            $avail = ClassroomBookingService::checkAvailability(
                (int)$booking['classroom_id'],
                $booking['booking_date'],
                $booking['start_time'],
                $booking['end_time'],
                (int)$booking['expected_participants'],
                $bookingId
            );
            if (!$avail['available']) {
                throw new RuntimeException('Cannot approve due to conflict: ' . implode(' ', $avail['reasons']));
            }

            $reqStartDt = "{$booking['booking_date']} {$booking['start_time']}";
            $reqEndDt   = "{$booking['booking_date']} {$booking['end_time']}";
            $mStmt = $db->prepare("SELECT maintenance_title FROM classroom_maintenance WHERE classroom_id = ? AND status = 'active' AND (? < end_datetime AND ? > start_datetime) LIMIT 1");
            $mStmt->execute([(int)$booking['classroom_id'], $reqStartDt, $reqEndDt]);
            if ($m = $mStmt->fetchColumn()) {
                throw new RuntimeException("Cannot approve: Room has active maintenance ({$m}).");
            }

            $upd = $db->prepare("UPDATE classroom_bookings SET status = 'approved', reviewed_by = ?, reviewed_at = NOW(), admin_note = ? WHERE id = ?");
            $upd->execute([$userId, $remarks ?: 'Approved by designated authority', $bookingId]);

            ClassroomBookingService::logAudit($bookingId, 'approved', 'pending', 'approved', $userId, $remarks ?: 'Approved after live timetable & conflict recheck');
            self::notifyUser((int)$booking['requester_user_id'], 'Classroom Booking Approved', "Your booking '{$booking['booking_title']}' for {$room['classroom_name']} on {$booking['booking_date']} has been approved.");

            $db->commit();
            return ['message' => 'Booking approved successfully.'];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function rejectByDesignatedStaff(int $bookingId, int $facultyId, int $userId, string $reason): array {
        if (!self::isDesignatedApprover($facultyId)) {
            throw new RuntimeException('Forbidden: Only the HOD-designated approval staff member can reject bookings.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        $db = getDBConnection();
        $db->beginTransaction();
        try {
            $bStmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ? FOR UPDATE");
            $bStmt->execute([$bookingId]);
            $booking = $bStmt->fetch(PDO::FETCH_ASSOC);
            if (!$booking) throw new RuntimeException('Booking not found.');
            if ($booking['status'] !== 'pending') throw new RuntimeException("Booking is already {$booking['status']}.");

            $db->prepare("UPDATE classroom_bookings SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), rejection_reason = ? WHERE id = ?")
               ->execute([$userId, trim($reason), $bookingId]);

            ClassroomBookingService::logAudit($bookingId, 'rejected', 'pending', 'rejected', $userId, trim($reason));
            self::notifyUser((int)$booking['requester_user_id'], 'Classroom Booking Rejected', "Your booking '{$booking['booking_title']}' was rejected: {$reason}");
            $db->commit();
            return ['message' => 'Booking rejected.'];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function requestMoreInfo(int $bookingId, int $facultyId, int $userId, string $note): array {
        if (!self::isDesignatedApprover($facultyId)) {
            throw new RuntimeException('Forbidden: Only the designated approval staff member can request changes.');
        }
        if (trim($note) === '') throw new InvalidArgumentException('Please enter a message for the requesting staff member.');

        $db = getDBConnection();
        $bStmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ?");
        $bStmt->execute([$bookingId]);
        $booking = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking) throw new RuntimeException('Booking not found.');

        $db->prepare("UPDATE classroom_bookings SET info_request_note = ? WHERE id = ?")->execute([trim($note), $bookingId]);
        ClassroomBookingService::logAudit($bookingId, 'info_requested', $booking['status'], $booking['status'], $userId, trim($note));
        self::notifyUser((int)$booking['requester_user_id'], 'Booking Information Requested', "Approver requested more info on '{$booking['booking_title']}': {$note}");
        return ['message' => 'Information request sent to staff member.'];
    }

    public static function markCompleted(int $bookingId, int $facultyId, int $userId, string $role, string $remarks = ''): array {
        $db = getDBConnection();
        $bStmt = $db->prepare("SELECT * FROM classroom_bookings WHERE id = ?");
        $bStmt->execute([$bookingId]);
        $booking = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking) throw new RuntimeException('Booking not found.');
        if ($booking['status'] !== 'approved') throw new RuntimeException('Only approved bookings can be marked completed.');
        if ($role !== 'Admin' && (int)$booking['requested_by'] !== $facultyId) {
            throw new RuntimeException('Only the requesting staff member or administrator can complete this booking.');
        }
        if ($booking['booking_date'] > date('Y-m-d')) {
            throw new RuntimeException('Cannot mark a future booking as completed.');
        }

        $db->prepare("UPDATE classroom_bookings SET status = 'completed', completed_by = ?, completed_at = NOW(), completion_remarks = ? WHERE id = ?")
           ->execute([$userId, trim($remarks) ?: null, $bookingId]);
        ClassroomBookingService::logAudit($bookingId, 'completed', 'approved', 'completed', $userId, trim($remarks) ?: 'Marked completed');
        return ['message' => 'Booking marked as completed.'];
    }

    private static function notifyUser(int $userId, string $title, string $message): void {
        if ($userId <= 0) return;
        try {
            $db = getDBConnection();
            $stmt = $db->prepare("INSERT INTO notifications (user_id, title, message, type, is_read) VALUES (?, ?, ?, 'booking', 0)");
            $stmt->execute([$userId, $title, $message]);
        } catch (Throwable $e) {
            // Non-fatal if notifications schema differs
        }
    }
}
