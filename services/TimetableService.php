<?php
/**
 * EduSync Timetable Service
 * Complete business logic for academic timetable management,
 * multi-tier conflict detection, schedule validation, notifications,
 * and integration with attendance & interactive classrooms.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class TimetableService {

    /**
     * Check for scheduling conflicts before saving/updating a timetable entry.
     * Enforces:
     * 1. Faculty conflict (cannot be in 2 classes at same time)
     * 2. Classroom conflict (cannot hold 2 classes at same time)
     * 3. Section conflict (cannot have 2 classes at same time)
     * 4. Start time earlier than end time
     * 5. Class must not overlap a configured break (lunch break, etc.)
     * 6. Faculty authorization (must belong to department or assigned in faculty_subjects)
     * 7. Subject department and semester match section
     *
     * @param array $data Timetable entry payload
     * @param int $excludeId Entry ID to exclude (when editing)
     * @return array ['conflict' => bool, 'message' => string, 'conflicts' => array]
     */
    public static function checkConflicts(array $data, int $excludeId = 0): array {
        $db = getDBConnection();
        $conflicts = [];

        $day         = trim($data['day_of_week'] ?? '');
        $startTime   = trim($data['start_time'] ?? '');
        $endTime     = trim($data['end_time'] ?? '');
        $subjectId   = (int)($data['subject_id'] ?? 0);
        $facultyId   = (int)($data['faculty_id'] ?? 0);
        $sectionId   = (int)($data['section_id'] ?? 0);
        $classroomId = (int)($data['classroom_id'] ?? 0);

        // 1. Time Order Validation
        if (empty($startTime) || empty($endTime)) {
            return [
                'conflict' => true,
                'message' => 'Start time and End time are required.',
                'conflicts' => ['Missing start or end time']
            ];
        }

        if (strtotime($startTime) >= strtotime($endTime)) {
            $msg = 'Timetable conflict: Start time (' . substr($startTime, 0, 5) . ') must be strictly earlier than end time (' . substr($endTime, 0, 5) . ').';
            return [
                'conflict' => true,
                'message' => $msg,
                'conflicts' => [$msg]
            ];
        }

        // 2. Break Overlap Validation
        // Fetch any configured breaks
        $breakStmt = $db->query("SELECT * FROM timetable_periods WHERE is_break = 1");
        $breaks = $breakStmt->fetchAll();
        foreach ($breaks as $brk) {
            $bStart = strtotime($brk['start_time']);
            $bEnd   = strtotime($brk['end_time']);
            $sTime  = strtotime($startTime);
            $eTime  = strtotime($endTime);

            // Overlap check: max(start1, start2) < min(end1, end2)
            if (max($sTime, $bStart) < min($eTime, $bEnd)) {
                $bStartStr = substr($brk['start_time'], 0, 5);
                $bEndStr   = substr($brk['end_time'], 0, 5);
                $msg = "Timetable conflict: Scheduled class ({$startTime} - {$endTime}) overlaps configured {$brk['period_name']} ({$bStartStr} - {$bEndStr}).";
                $conflicts[] = $msg;
            }
        }

        // 3. Faculty Conflict
        // A faculty member cannot be assigned to two classes at the same time
        $facQuery = "SELECT t.*, s.name as section_name, sub.subject_name, sub.subject_code, c.room_number
                     FROM timetables t
                     JOIN sections s ON t.section_id = s.id
                     JOIN subjects sub ON t.subject_id = sub.id
                     JOIN classrooms c ON t.classroom_id = c.id
                     WHERE t.faculty_id = ? 
                       AND t.day_of_week = ?
                       AND t.status != 'cancelled'
                       AND t.id != ?
                       AND (TIME(?) < TIME(t.end_time) AND TIME(?) > TIME(t.start_time))";
        $facStmt = $db->prepare($facQuery);
        $facStmt->execute([$facultyId, $day, $excludeId, $startTime, $endTime]);
        $facConflict = $facStmt->fetch();

        if ($facConflict) {
            $cStart = substr($facConflict['start_time'], 0, 5);
            $cEnd   = substr($facConflict['end_time'], 0, 5);
            $facNameStmt = $db->prepare("SELECT name FROM faculty WHERE id = ?");
            $facNameStmt->execute([$facultyId]);
            $facName = $facNameStmt->fetchColumn() ?: 'Faculty member';
            $msg = "Timetable conflict: This faculty member ({$facName}) already has a class scheduled during the selected period ({$facConflict['subject_code']} for {$facConflict['section_name']} in Room {$facConflict['room_number']} from {$cStart} to {$cEnd}).";
            $conflicts[] = $msg;
        }

        // 4. Classroom Conflict
        // A classroom cannot be assigned to two classes at the same time
        $roomQuery = "SELECT t.*, s.name as section_name, sub.subject_name, sub.subject_code, f.name as faculty_name, c.room_number
                      FROM timetables t
                      JOIN sections s ON t.section_id = s.id
                      JOIN subjects sub ON t.subject_id = sub.id
                      JOIN faculty f ON t.faculty_id = f.id
                      JOIN classrooms c ON t.classroom_id = c.id
                      WHERE t.classroom_id = ? 
                        AND t.day_of_week = ?
                        AND t.status != 'cancelled'
                        AND t.id != ?
                        AND (TIME(?) < TIME(t.end_time) AND TIME(?) > TIME(t.start_time))";
        $roomStmt = $db->prepare($roomQuery);
        $roomStmt->execute([$classroomId, $day, $excludeId, $startTime, $endTime]);
        $roomConflict = $roomStmt->fetch();

        if ($roomConflict) {
            $cStart = substr($roomConflict['start_time'], 0, 5);
            $cEnd   = substr($roomConflict['end_time'], 0, 5);
            $msg = "Timetable conflict: Classroom {$roomConflict['room_number']} is already occupied during this time ({$roomConflict['subject_code']} - {$roomConflict['section_name']} taught by {$roomConflict['faculty_name']} from {$cStart} to {$cEnd}).";
            $conflicts[] = $msg;
        }

        // 5. Section Conflict
        // A section cannot have two classes at the same time
        $secQuery = "SELECT t.*, s.name as section_name, sub.subject_name, sub.subject_code, f.name as faculty_name, c.room_number
                     FROM timetables t
                     JOIN sections s ON t.section_id = s.id
                     JOIN subjects sub ON t.subject_id = sub.id
                     JOIN faculty f ON t.faculty_id = f.id
                     JOIN classrooms c ON t.classroom_id = c.id
                     WHERE t.section_id = ? 
                       AND t.day_of_week = ?
                       AND t.status != 'cancelled'
                       AND t.id != ?
                       AND (TIME(?) < TIME(t.end_time) AND TIME(?) > TIME(t.start_time))";
        $secStmt = $db->prepare($secQuery);
        $secStmt->execute([$sectionId, $day, $excludeId, $startTime, $endTime]);
        $secConflict = $secStmt->fetch();

        if ($secConflict) {
            $cStart = substr($secConflict['start_time'], 0, 5);
            $cEnd   = substr($secConflict['end_time'], 0, 5);
            $msg = "Timetable conflict: Section {$secConflict['section_name']} already has another class scheduled at this time ({$secConflict['subject_code']} - {$secConflict['subject_name']} from {$cStart} to {$cEnd}).";
            $conflicts[] = $msg;
        }

        // 6. Faculty Authorization Validation
        // Faculty must belong to same department or be explicitly assigned in faculty_subjects
        $authStmt = $db->prepare("SELECT COUNT(*) FROM faculty_subjects WHERE faculty_id = ? AND subject_id = ?");
        $authStmt->execute([$facultyId, $subjectId]);
        $isExplicitlyAssigned = ((int)$authStmt->fetchColumn() > 0);

        if (!$isExplicitlyAssigned) {
            // Check department match
            $deptCheck = $db->prepare("SELECT f.department_id as fac_dept, sub.department_id as sub_dept, f.name as fac_name, sub.subject_name 
                                       FROM faculty f, subjects sub 
                                       WHERE f.id = ? AND sub.id = ?");
            $deptCheck->execute([$facultyId, $subjectId]);
            $dInfo = $deptCheck->fetch();
            if ($dInfo && $dInfo['fac_dept'] != $dInfo['sub_dept']) {
                $msg = "Faculty authorization warning: {$dInfo['fac_name']} is from a different department and has not been officially assigned to teach {$dInfo['subject_name']}.";
                $conflicts[] = $msg;
            }
        }

        // 7. Subject Department & Semester vs Section Validation
        $secDeptStmt = $db->prepare("SELECT s.department_id, s.semester_id, s.name as sec_name, sub.department_id as sub_dept, sub.semester_id as sub_sem, sub.subject_name
                                     FROM sections s, subjects sub
                                     WHERE s.id = ? AND sub.id = ?");
        $secDeptStmt->execute([$sectionId, $subjectId]);
        $match = $secDeptStmt->fetch();
        if ($match) {
            if ($match['department_id'] != $match['sub_dept']) {
                $msg = "Academic mismatch: Subject '{$match['subject_name']}' does not belong to the department of Section '{$match['sec_name']}'.";
                $conflicts[] = $msg;
            }
            if ($match['semester_id'] != $match['sub_sem']) {
                $msg = "Academic mismatch: Subject '{$match['subject_name']}' is configured for Semester {$match['sub_sem']}, but Section '{$match['sec_name']}' is in Semester {$match['semester_id']}.";
                $conflicts[] = $msg;
            }
        }

        return [
            'conflict'  => !empty($conflicts),
            'message'   => !empty($conflicts) ? $conflicts[0] : 'No conflicts detected. Time slot is valid.',
            'conflicts' => $conflicts
        ];
    }

    /**
     * Create a new timetable entry
     */
    public static function createEntry(array $data, ?int $userId = null): array {
        $db = getDBConnection();

        // 1. Conflict Detection
        $check = self::checkConflicts($data);
        if ($check['conflict']) {
            throw new Exception($check['message']);
        }

        // 2. Resolve section dependencies (academic year, semester, department)
        $sectionId = (int)$data['section_id'];
        $secStmt = $db->prepare("SELECT department_id, semester_id, academic_year_id, name FROM sections WHERE id = ?");
        $secStmt->execute([$sectionId]);
        $section = $secStmt->fetch();
        if (!$section) {
            throw new Exception("Selected Section not found.");
        }

        $academicYearId = !empty($data['academic_year_id']) ? (int)$data['academic_year_id'] : (int)$section['academic_year_id'];
        $semesterId     = !empty($data['semester_id']) ? (int)$data['semester_id'] : (int)$section['semester_id'];
        $departmentId   = !empty($data['department_id']) ? (int)$data['department_id'] : (int)$section['department_id'];
        $periodNumber   = !empty($data['period_number']) ? (int)$data['period_number'] : self::detectPeriodNumber($data['start_time']);
        $status         = !empty($data['status']) ? trim($data['status']) : 'scheduled';
        $day            = trim($data['day_of_week']);
        $startTime      = trim($data['start_time']);
        $endTime        = trim($data['end_time']);
        $subjectId      = (int)$data['subject_id'];
        $facultyId      = (int)$data['faculty_id'];
        $classroomId    = (int)$data['classroom_id'];

        $classId        = !empty($data['class_id']) ? (int)$data['class_id'] : (int)($section['class_id'] ?? $departmentId);
        $staffId        = !empty($data['staff_id']) ? (int)$data['staff_id'] : $facultyId;
        $isPublished    = isset($data['is_published']) ? (int)$data['is_published'] : 1;

        $sql = "INSERT INTO timetables 
                (academic_year_id, semester_id, department_id, class_id, section_id, subject_id, faculty_id, staff_id, classroom_id, day_of_week, period_number, start_time, end_time, status, is_published, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $academicYearId,
            $semesterId,
            $departmentId,
            $classId,
            $sectionId,
            $subjectId,
            $facultyId,
            $staffId,
            $classroomId,
            $day,
            $periodNumber,
            $startTime,
            $endTime,
            $status,
            $isPublished,
            $userId
        ]);

        $newId = (int)$db->lastInsertId();

        // 3. Log timetable change
        self::logChange($newId, 'created', "Class scheduled: {$day} {$startTime}-{$endTime}", null, $data, $userId);

        // 4. Send Notifications to Faculty and Students
        self::sendTimetableNotifications($newId, 'created');

        logAudit($userId, 'CREATE_TIMETABLE_ENTRY', 'timetables', $newId, "Created timetable entry for Section {$section['name']}");

        return self::getEntryById($newId);
    }

    /**
     * Update an existing timetable entry
     */
    public static function updateEntry(int $id, array $data, ?int $userId = null): array {
        $db = getDBConnection();

        $old = self::getEntryById($id);
        if (!$old) {
            throw new Exception("Timetable entry with ID {$id} not found.");
        }

        // 1. Conflict Detection
        $check = self::checkConflicts($data, $id);
        if ($check['conflict']) {
            throw new Exception($check['message']);
        }

        $sectionId = (int)($data['section_id'] ?? $old['section_id']);
        $secStmt = $db->prepare("SELECT department_id, semester_id, academic_year_id, name FROM sections WHERE id = ?");
        $secStmt->execute([$sectionId]);
        $section = $secStmt->fetch();

        $academicYearId = !empty($data['academic_year_id']) ? (int)$data['academic_year_id'] : ($section['academic_year_id'] ?? $old['academic_year_id']);
        $semesterId     = !empty($data['semester_id']) ? (int)$data['semester_id'] : ($section['semester_id'] ?? $old['semester_id']);
        $departmentId   = !empty($data['department_id']) ? (int)$data['department_id'] : ($section['department_id'] ?? $old['department_id']);
        $periodNumber   = !empty($data['period_number']) ? (int)$data['period_number'] : self::detectPeriodNumber($data['start_time'] ?? $old['start_time']);
        $status         = !empty($data['status']) ? trim($data['status']) : $old['status'];
        $day            = trim($data['day_of_week'] ?? $old['day_of_week']);
        $startTime      = trim($data['start_time'] ?? $old['start_time']);
        $endTime        = trim($data['end_time'] ?? $old['end_time']);
        $subjectId      = (int)($data['subject_id'] ?? $old['subject_id']);
        $facultyId      = (int)($data['faculty_id'] ?? $old['faculty_id']);
        $classroomId    = (int)($data['classroom_id'] ?? $old['classroom_id']);

        $classId     = !empty($data['class_id']) ? (int)$data['class_id'] : (int)($section['class_id'] ?? ($old['class_id'] ?? $departmentId));
        $staffId     = !empty($data['staff_id']) ? (int)$data['staff_id'] : $facultyId;
        $isPublished = isset($data['is_published']) ? (int)$data['is_published'] : (int)($old['is_published'] ?? 1);

        $stmt = $db->prepare("UPDATE timetables SET 
            academic_year_id = ?,
            semester_id = ?,
            department_id = ?,
            class_id = ?,
            section_id = ?,
            subject_id = ?,
            faculty_id = ?,
            staff_id = ?,
            classroom_id = ?,
            day_of_week = ?,
            period_number = ?,
            start_time = ?,
            end_time = ?,
            status = ?,
            is_published = ?
            WHERE id = ?");
        $stmt->execute([
            $academicYearId,
            $semesterId,
            $departmentId,
            $classId,
            $sectionId,
            $subjectId,
            $facultyId,
            $staffId,
            $classroomId,
            $day,
            $periodNumber,
            $startTime,
            $endTime,
            $status,
            $isPublished,
            $id
        ]);

        // Determine type of change for specific notification
        $changeType = 'updated';
        $desc = "Timetable entry updated.";

        if ($status === 'cancelled' && $old['status'] !== 'cancelled') {
            $changeType = 'cancelled';
            $desc = "Class has been cancelled for {$day}.";
        } elseif ($status === 'rescheduled' || $startTime != $old['start_time'] || $endTime != $old['end_time'] || $day != $old['day_of_week']) {
            $changeType = 'rescheduled';
            $desc = "Class rescheduled from {$old['day_of_week']} {$old['start_time']} to {$day} {$startTime}.";
        } elseif ($classroomId != $old['classroom_id']) {
            $changeType = 'classroom_changed';
            $desc = "Classroom changed to Room {$data['room_number']}.";
        } elseif ($facultyId != $old['faculty_id']) {
            $changeType = 'faculty_changed';
            $desc = "Faculty instructor reassigned.";
        }

        self::logChange($id, $changeType, $desc, $old, $data, $userId);
        self::sendTimetableNotifications($id, $changeType, $old);

        logAudit($userId, 'UPDATE_TIMETABLE_ENTRY', 'timetables', $id, "Updated timetable entry ($changeType)");

        return self::getEntryById($id);
    }

    /**
     * Delete an entry
     */
    public static function deleteEntry(int $id, ?int $userId = null): bool {
        $db = getDBConnection();
        $old = self::getEntryById($id);
        if (!$old) {
            throw new Exception("Timetable entry not found.");
        }

        // Notify stakeholders before deletion
        self::sendTimetableNotifications($id, 'cancelled', $old);

        $del = $db->prepare("DELETE FROM timetables WHERE id = ?");
        $del->execute([$id]);

        logAudit($userId, 'DELETE_TIMETABLE_ENTRY', 'timetables', $id, "Deleted schedule entry for {$old['subject_code']} ({$old['day_of_week']})");
        return true;
    }

    /**
     * Get single entry with joined details
     */
    public static function getEntryById(int $id): ?array {
        $db = getDBConnection();
        $query = "SELECT t.*, 
                         sub.subject_name, sub.subject_code, sub.credits,
                         fac.name as faculty_name, fac.employee_id, fac.email as faculty_email,
                         sec.name as section_name,
                         COALESCE(cls.name, CONCAT('B.E ', d.name)) as class_name, cls.code as class_code,
                         d.name as department_name, d.code as department_code,
                         sem.semester_name, sem.semester_number,
                         ay.year_name as academic_year_name,
                         c.classroom_name, c.building_name, c.room_number, c.building,
                         c.latitude, c.longitude, c.allowed_radius, c.allowed_radius_meters
                  FROM timetables t
                  JOIN subjects sub ON t.subject_id = sub.id
                  JOIN faculty fac ON t.faculty_id = fac.id
                  JOIN sections sec ON t.section_id = sec.id
                  LEFT JOIN classes cls ON (t.class_id = cls.id OR sec.class_id = cls.id OR sec.department_id = cls.department_id)
                  JOIN departments d ON t.department_id = d.id
                  JOIN semesters sem ON t.semester_id = sem.id
                  JOIN academic_years ay ON t.academic_year_id = ay.id
                  JOIN classrooms c ON t.classroom_id = c.id
                  WHERE t.id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * List timetable entries with multi-dimensional filtering
     */
    public static function listEntries(array $filters = []): array {
        $db = getDBConnection();

        $query = "SELECT t.*, 
                         sub.subject_name, sub.subject_code, sub.credits,
                         fac.name as faculty_name, fac.employee_id,
                         sec.name as section_name,
                         COALESCE(cls.name, CONCAT('B.E ', d.name)) as class_name, cls.code as class_code,
                         d.name as department_name, d.code as department_code,
                         sem.semester_name, sem.semester_number,
                         ay.year_name as academic_year_name,
                         c.classroom_name, c.building_name, c.room_number, c.building,
                         c.latitude, c.longitude, 
                         COALESCE(c.allowed_radius, c.allowed_radius_meters, 50) as allowed_radius
                  FROM timetables t
                  JOIN subjects sub ON t.subject_id = sub.id
                  JOIN faculty fac ON t.faculty_id = fac.id
                  JOIN sections sec ON t.section_id = sec.id
                  LEFT JOIN classes cls ON (t.class_id = cls.id OR sec.class_id = cls.id OR sec.department_id = cls.department_id)
                  JOIN departments d ON t.department_id = d.id
                  JOIN semesters sem ON t.semester_id = sem.id
                  JOIN academic_years ay ON t.academic_year_id = ay.id
                  JOIN classrooms c ON t.classroom_id = c.id
                  WHERE 1=1";
        $params = [];

        if (!empty($filters['department_id'])) {
            $query .= " AND t.department_id = ?";
            $params[] = (int)$filters['department_id'];
        }
        if (!empty($filters['semester_id'])) {
            $query .= " AND t.semester_id = ?";
            $params[] = (int)$filters['semester_id'];
        }
        if (!empty($filters['academic_year_id'])) {
            $query .= " AND t.academic_year_id = ?";
            $params[] = (int)$filters['academic_year_id'];
        }
        if (!empty($filters['class_id'])) {
            $query .= " AND (t.class_id = ? OR sec.class_id = ?)";
            $params[] = (int)$filters['class_id'];
            $params[] = (int)$filters['class_id'];
        }
        if (!empty($filters['section_id'])) {
            $query .= " AND t.section_id = ?";
            $params[] = (int)$filters['section_id'];
        }
        if (!empty($filters['faculty_id'])) {
            $query .= " AND t.faculty_id = ?";
            $params[] = (int)$filters['faculty_id'];
        }
        if (!empty($filters['subject_id'])) {
            $query .= " AND t.subject_id = ?";
            $params[] = (int)$filters['subject_id'];
        }
        if (!empty($filters['classroom_id'])) {
            $query .= " AND t.classroom_id = ?";
            $params[] = (int)$filters['classroom_id'];
        }
        if (!empty($filters['day_of_week'])) {
            $query .= " AND t.day_of_week = ?";
            $params[] = trim($filters['day_of_week']);
        }
        if (!empty($filters['status'])) {
            $query .= " AND t.status = ?";
            $params[] = trim($filters['status']);
        }
        if (isset($filters['is_published']) && $filters['is_published'] !== null && $filters['is_published'] !== '') {
            $query .= " AND t.is_published = ?";
            $params[] = (int)$filters['is_published'];
        }

        $query .= " ORDER BY FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time ASC";

        $stmt = $db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get Weekly Grid structure
     */
    public static function getWeeklyGrid(array $filters = []): array {
        $db = getDBConnection();
        $entries = self::listEntries($filters);

        // Fetch configured periods
        $pStmt = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC");
        $periods = $pStmt->fetchAll();

        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

        // Build grid structure: days -> periods -> entries
        $grid = [];
        foreach ($days as $day) {
            $grid[$day] = [];
            foreach ($periods as $p) {
                $grid[$day][$p['period_number']] = [
                    'period' => $p,
                    'classes' => []
                ];
            }
        }

        foreach ($entries as $e) {
            $day = $e['day_of_week'];
            $pNum = (int)$e['period_number'];
            if (isset($grid[$day][$pNum])) {
                $grid[$day][$pNum]['classes'][] = $e;
            } else {
                // Find matching period based on time
                $matched = false;
                foreach ($periods as $p) {
                    if (self::timesOverlap($e['start_time'], $e['end_time'], $p['start_time'], $p['end_time'])) {
                        $grid[$day][$p['period_number']]['classes'][] = $e;
                        $matched = true;
                        break;
                    }
                }
                if (!$matched && isset($grid[$day][1])) {
                    $grid[$day][1]['classes'][] = $e;
                }
            }
        }

        return [
            'days'    => $days,
            'periods' => $periods,
            'grid'    => $grid,
            'entries' => $entries
        ];
    }

    /**
     * Check if two time intervals overlap
     */
    private static function timesOverlap(string $start1, string $end1, string $start2, string $end2): bool {
        $s1 = strtotime($start1);
        $e1 = strtotime($end1);
        $s2 = strtotime($start2);
        $e2 = strtotime($end2);
        return max($s1, $s2) < min($e1, $e2);
    }

    /**
     * Automatically detect period number from start time
     */
    public static function detectPeriodNumber(string $startTime): int {
        $db = getDBConnection();
        $pStmt = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC");
        $periods = $pStmt->fetchAll();
        $st = strtotime($startTime);

        foreach ($periods as $p) {
            $pst = strtotime($p['start_time']);
            $pet = strtotime($p['end_time']);
            if ($st >= $pst && $st < $pet) {
                return (int)$p['period_number'];
            }
        }
        return 1;
    }

    /**
     * Get upcoming / current class for Faculty or Student
     */
    public static function getUpcomingClasses(string $role, int $targetId, int $limit = 5): array {
        $db = getDBConnection();
        $today = date('l');
        $nowTime = date('H:i:s');

        $query = "SELECT t.*, 
                         sub.subject_name, sub.subject_code, sub.credits,
                         fac.name as faculty_name, fac.employee_id,
                         sec.name as section_name,
                         c.classroom_name, c.building_name, c.room_number, c.building,
                         c.latitude, c.longitude, COALESCE(c.allowed_radius, 50) as allowed_radius
                  FROM timetables t
                  JOIN subjects sub ON t.subject_id = sub.id
                  JOIN faculty fac ON t.faculty_id = fac.id
                  JOIN sections sec ON t.section_id = sec.id
                  JOIN classrooms c ON t.classroom_id = c.id
                  WHERE t.status != 'cancelled' ";

        $params = [];
        if ($role === 'Faculty') {
            $query .= " AND t.faculty_id = ?";
            $params[] = $targetId;
        } elseif ($role === 'Student') {
            // Find student's section
            $sStmt = $db->prepare("SELECT section_id FROM students WHERE id = ?");
            $sStmt->execute([$targetId]);
            $secId = (int)$sStmt->fetchColumn();
            $query .= " AND t.section_id = ?";
            $params[] = $secId;
        }

        // Today's classes
        $todayQuery = $query . " AND t.day_of_week = ? ORDER BY t.start_time ASC";
        $todayParams = array_merge($params, [$today]);
        $stmt = $db->prepare($todayQuery);
        $stmt->execute($todayParams);
        $todayClasses = $stmt->fetchAll();

        $currentClass = null;
        $nextClass = null;

        foreach ($todayClasses as $c) {
            if ($nowTime >= $c['start_time'] && $nowTime <= $c['end_time']) {
                $currentClass = $c;
            } elseif ($nowTime < $c['start_time'] && $nextClass === null) {
                $nextClass = $c;
            }
        }

        // Complete upcoming list for the week
        $weekQuery = $query . " ORDER BY FIELD(t.day_of_week, '{$today}', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), t.start_time ASC LIMIT " . (int)$limit;
        $stmt2 = $db->prepare($weekQuery);
        $stmt2->execute($params);
        $upcomingList = $stmt2->fetchAll();

        return [
            'today'          => $today,
            'current_time'   => $nowTime,
            'current_class'  => $currentClass,
            'next_class'     => $nextClass,
            'today_classes'  => $todayClasses,
            'upcoming_week'  => $upcomingList
        ];
    }

    /**
     * Copy timetable between sections or semesters
     */
    public static function copyTimetable(int $sourceSectionId, int $targetSectionId, ?int $userId = null): array {
        $db = getDBConnection();

        $srcStmt = $db->prepare("SELECT * FROM timetables WHERE section_id = ? AND status != 'cancelled'");
        $srcStmt->execute([$sourceSectionId]);
        $sourceEntries = $srcStmt->fetchAll();

        if (empty($sourceEntries)) {
            throw new Exception("No active timetable entries found in source section to copy.");
        }

        $targetSecStmt = $db->prepare("SELECT * FROM sections WHERE id = ?");
        $targetSecStmt->execute([$targetSectionId]);
        $targetSec = $targetSecStmt->fetch();
        if (!$targetSec) {
            throw new Exception("Target section not found.");
        }

        $copiedCount = 0;
        $skippedCount = 0;
        $errors = [];

        foreach ($sourceEntries as $entry) {
            $data = [
                'academic_year_id' => $targetSec['academic_year_id'],
                'semester_id'      => $targetSec['semester_id'],
                'department_id'    => $targetSec['department_id'],
                'section_id'       => $targetSectionId,
                'subject_id'       => $entry['subject_id'],
                'faculty_id'       => $entry['faculty_id'],
                'classroom_id'     => $entry['classroom_id'],
                'day_of_week'      => $entry['day_of_week'],
                'period_number'    => $entry['period_number'],
                'start_time'       => $entry['start_time'],
                'end_time'         => $entry['end_time'],
                'status'           => 'scheduled'
            ];

            // Validate conflicts before copying this slot
            $chk = self::checkConflicts($data);
            if ($chk['conflict']) {
                // If classroom is occupied, check for an available classroom
                $freeRoomStmt = $db->prepare("SELECT id FROM classrooms WHERE status = 'active' AND id NOT IN (
                    SELECT classroom_id FROM timetables WHERE day_of_week = ? AND status != 'cancelled' 
                    AND (TIME(?) < TIME(end_time) AND TIME(?) > TIME(start_time))
                ) LIMIT 1");
                $freeRoomStmt->execute([$data['day_of_week'], $data['start_time'], $data['end_time']]);
                $altRoom = $freeRoomStmt->fetchColumn();
                if ($altRoom) {
                    $data['classroom_id'] = (int)$altRoom;
                }

                // If faculty is occupied, check for an available faculty member in the department
                $freeFacStmt = $db->prepare("SELECT id FROM faculty WHERE status = 'active' AND department_id = ? AND id NOT IN (
                    SELECT faculty_id FROM timetables WHERE day_of_week = ? AND status != 'cancelled' 
                    AND (TIME(?) < TIME(end_time) AND TIME(?) > TIME(start_time))
                ) LIMIT 1");
                $freeFacStmt->execute([$targetSec['department_id'], $data['day_of_week'], $data['start_time'], $data['end_time']]);
                $altFac = $freeFacStmt->fetchColumn();
                if ($altFac) {
                    $data['faculty_id'] = (int)$altFac;
                }

                $chk = self::checkConflicts($data);
            }

            if ($chk['conflict']) {
                $skippedCount++;
                $errors[] = "Slot {$entry['day_of_week']} {$entry['start_time']}: {$chk['message']}";
                continue;
            }

            try {
                self::createEntry($data, $userId);
                $copiedCount++;
            } catch (Exception $e) {
                $skippedCount++;
                $errors[] = $e->getMessage();
            }
        }

        return [
            'copied_count'  => $copiedCount,
            'skipped_count' => $skippedCount,
            'errors'        => $errors,
            'message'       => "Copied {$copiedCount} entries successfully. {$skippedCount} slots skipped due to scheduling conflicts."
        ];
    }

    /**
     * Log change to timetable_changes table
     */
    private static function logChange(int $timetableId, string $type, string $description, ?array $old, ?array $new, ?int $userId = null): void {
        try {
            $db = getDBConnection();
            $stmt = $db->prepare("INSERT INTO timetable_changes (timetable_id, change_type, description, old_details, new_details, changed_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $timetableId,
                $type,
                $description,
                $old ? json_encode($old) : null,
                $new ? json_encode($new) : null,
                $userId
            ]);
        } catch (Exception $e) {
            // Non-blocking
        }
    }

    /**
     * Send notifications to affected faculty and students
     */
    private static function sendTimetableNotifications(int $timetableId, string $changeType, ?array $oldData = null): void {
        try {
            $db = getDBConnection();
            $entry = self::getEntryById($timetableId);
            if (!$entry) return;

            $subCode  = $entry['subject_code'];
            $subName  = $entry['subject_name'];
            $secName  = $entry['section_name'];
            $roomNum  = $entry['room_number'];
            $day      = $entry['day_of_week'];
            $timeSlot = substr($entry['start_time'], 0, 5) . ' - ' . substr($entry['end_time'], 0, 5);

            $title = "Timetable Notification";
            $message = "";

            switch ($changeType) {
                case 'created':
                    $title = "New Class Scheduled";
                    $message = "A new class for {$subCode} ({$subName}) has been scheduled for {$secName} on {$day} ({$timeSlot}) in Room {$roomNum}.";
                    break;
                case 'cancelled':
                    $title = "Class Cancelled";
                    $message = "Class for {$subCode} ({$subName}) on {$day} ({$timeSlot}) in Room {$roomNum} has been CANCELLED.";
                    break;
                case 'rescheduled':
                    $title = "Class Rescheduled";
                    $message = "Class for {$subCode} ({$subName}) has been rescheduled to {$day} ({$timeSlot}) in Room {$roomNum}.";
                    break;
                case 'classroom_changed':
                    $title = "Classroom Relocated";
                    $message = "Class for {$subCode} ({$subName}) on {$day} ({$timeSlot}) has moved to Room {$roomNum}.";
                    break;
                case 'faculty_changed':
                    $title = "Instructor Update";
                    $message = "Instructor for {$subCode} ({$subName}) in {$secName} on {$day} ({$timeSlot}) has been updated.";
                    break;
                default:
                    $title = "Schedule Updated";
                    $message = "Timetable entry for {$subCode} in {$secName} was updated for {$day} ({$timeSlot}).";
                    break;
            }

            // 1. Notify Faculty
            $facStmt = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
            $facStmt->execute([$entry['faculty_id']]);
            $facUserId = $facStmt->fetchColumn();
            if ($facUserId) {
                NotificationService::send((int)$facUserId, $title, $message, 'classes', 'high', '/edu/faculty/timetable.php');
            }

            // If old faculty was different, notify old faculty too
            if ($oldData && !empty($oldData['faculty_id']) && $oldData['faculty_id'] != $entry['faculty_id']) {
                $oldFacStmt = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
                $oldFacStmt->execute([$oldData['faculty_id']]);
                $oldFacUserId = $oldFacStmt->fetchColumn();
                if ($oldFacUserId) {
                    NotificationService::send((int)$oldFacUserId, "Timetable Assignment Changed", "You have been reassigned from {$subCode} ({$secName}) on {$day}.", 'classes', 'high', '/edu/faculty/timetable.php');
                }
            }

            // 2. Notify Enrolled Students in Section
            $studStmt = $db->prepare("SELECT user_id FROM students WHERE section_id = ?");
            $studStmt->execute([$entry['section_id']]);
            $studUserIds = $studStmt->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($studUserIds)) {
                foreach ($studUserIds as $sUid) {
                    NotificationService::send((int)$sUid, $title, $message, 'classes', 'high', '/edu/student/timetable.php');
                }
            }

            // 3. Notify Administrators of Timetable Event
            $adminUids = $db->query("SELECT id FROM users WHERE role_name = 'Admin'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($adminUids as $admUid) {
                NotificationService::send((int)$admUid, "Admin Alert: {$title}", "{$message} (Section: {$secName})", 'classes', 'normal', '/edu/admin/timetable.php');
            }
        } catch (Exception $e) {
            // Non-blocking
        }
    }
}
