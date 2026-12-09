<?php
/**
 * EduSync HOD / Admin Mentor Management API
 */
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/MentorService.php';

$user = requireRole('Admin');
$userId = (int)$user['id'];
$service = new MentorService();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET') {
        if ($action === 'overview') {
            jsonResponse(true, 'HOD overview loaded.', $service->getHodOverview());
        }

        if ($action === 'mentors') {
            $deptId = !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null;
            $rows = $service->getHodMentorMonitoring($deptId);
            jsonResponse(true, 'Mentors loaded.', ['mentors' => $rows]);
        }

        if ($action === 'students') {
            $where = ["s.status = 'active'"];
            $params = [];
            if (!empty($_GET['department_id'])) { $where[] = "s.department_id = ?"; $params[] = (int)$_GET['department_id']; }
            if (!empty($_GET['program_id']))    { $where[] = "sec.class_id = ?";    $params[] = (int)$_GET['program_id']; }
            if (!empty($_GET['year_id']))       { $where[] = "s.academic_year_id = ?"; $params[] = (int)$_GET['year_id']; }
            if (!empty($_GET['semester_id']))   { $where[] = "s.semester_id = ?";   $params[] = (int)$_GET['semester_id']; }
            if (!empty($_GET['section_id']))    { $where[] = "s.section_id = ?";    $params[] = (int)$_GET['section_id']; }
            if (($_GET['assigned'] ?? '') === 'unassigned') {
                $where[] = "ma.id IS NULL";
            } elseif (($_GET['assigned'] ?? '') === 'assigned') {
                $where[] = "ma.id IS NOT NULL";
            }
            if (!empty($_GET['search'])) {
                $t = '%' . trim((string)$_GET['search']) . '%';
                $where[] = "(s.name LIKE ? OR s.register_number LIKE ?)";
                array_push($params, $t, $t);
            }

            $sql = "
                SELECT s.id, s.register_number, s.name, s.email, s.mobile,
                       d.name AS department_name, COALESCE(c.name, 'B.E') AS program_name,
                       ay.year_name, COALESCE(sem.semester_name, sem.name, CONCAT('Sem ', sem.semester_number)) AS semester_name,
                       sec.name AS section_name,
                       ma.mentor_id, ma.assigned_at, f.name AS mentor_name, f.employee_id AS mentor_emp_id
                FROM students s
                LEFT JOIN departments d ON s.department_id = d.id
                LEFT JOIN sections sec ON s.section_id = sec.id
                LEFT JOIN classes c ON sec.class_id = c.id
                LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
                LEFT JOIN semesters sem ON s.semester_id = sem.id
                LEFT JOIN mentor_assignments ma ON ma.student_id = s.id AND ma.assignment_status = 'active'
                LEFT JOIN faculty f ON ma.mentor_id = f.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY s.register_number ASC
                LIMIT 300
            ";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            jsonResponse(true, 'Students loaded.', ['students' => $stmt->fetchAll()]);
        }

        if ($action === 'history') {
            $stmt = $db->query("
                SELECT h.*, s.name AS student_name, s.register_number,
                       pf.name AS previous_mentor_name, nf.name AS new_mentor_name, u.username AS changed_by_user
                FROM mentor_assignment_history h
                JOIN students s ON h.student_id = s.id
                LEFT JOIN faculty pf ON h.previous_mentor_id = pf.id
                LEFT JOIN faculty nf ON h.new_mentor_id = nf.id
                LEFT JOIN users u ON h.changed_by = u.id
                ORDER BY h.changed_at DESC
                LIMIT 100
            ");
            jsonResponse(true, 'Assignment history loaded.', ['history' => $stmt->fetchAll()]);
        }

        if ($action === 'meeting_reports') {
            $where = ["1=1"];
            $params = [];
            if (!empty($_GET['mentor_id']))     { $where[] = "mm.mentor_id = ?";     $params[] = (int)$_GET['mentor_id']; }
            if (!empty($_GET['student_id']))    { $where[] = "mm.student_id = ?";    $params[] = (int)$_GET['student_id']; }
            if (!empty($_GET['department_id'])) { $where[] = "s.department_id = ?";  $params[] = (int)$_GET['department_id']; }
            if (!empty($_GET['program_id']))    { $where[] = "sec.class_id = ?";     $params[] = (int)$_GET['program_id']; }
            if (!empty($_GET['meeting_date']))  { $where[] = "COALESCE(mm.actual_meeting_date, mm.meeting_date) = ?"; $params[] = trim((string)$_GET['meeting_date']); }

            $sql = "
                SELECT mm.id, mm.meeting_title, mm.meeting_date, mm.actual_meeting_date, mm.meeting_type,
                       mm.meeting_location, mm.meeting_status, mm.completion_status, mm.meeting_summary,
                       mm.follow_up_required, mm.follow_up_date, mm.completed_at,
                       f.name AS mentor_name, f.employee_id AS mentor_staff_id,
                       s.name AS student_name, s.register_number,
                       d.name AS department_name, COALESCE(c.name, 'B.E') AS program_name,
                       (SELECT COUNT(*) FROM mentor_meeting_photos mp WHERE mp.meeting_id = mm.id) AS photo_count
                FROM mentor_meetings mm
                JOIN faculty f ON mm.mentor_id = f.id
                JOIN students s ON mm.student_id = s.id
                LEFT JOIN departments d ON s.department_id = d.id
                LEFT JOIN sections sec ON s.section_id = sec.id
                LEFT JOIN classes c ON sec.class_id = c.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY COALESCE(mm.actual_meeting_date, mm.meeting_date) DESC, mm.id DESC
                LIMIT 150
            ";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            jsonResponse(true, 'Meeting reports loaded.', ['reports' => $stmt->fetchAll()]);
        }

        if ($action === 'meeting_detail') {
            $meetingId = (int)($_GET['meeting_id'] ?? 0);
            $stmt = $db->prepare("
                SELECT mm.*, f.name AS mentor_name, f.employee_id AS mentor_staff_id,
                       s.name AS student_name, s.register_number,
                       d.name AS department_name, COALESCE(c.name, 'B.E') AS program_name
                FROM mentor_meetings mm
                JOIN faculty f ON mm.mentor_id = f.id
                JOIN students s ON mm.student_id = s.id
                LEFT JOIN departments d ON s.department_id = d.id
                LEFT JOIN sections sec ON s.section_id = sec.id
                LEFT JOIN classes c ON sec.class_id = c.id
                WHERE mm.id = ?
            ");
            $stmt->execute([$meetingId]);
            $m = $stmt->fetch();
            if (!$m) jsonResponse(false, 'Meeting not found.', [], 404);
            $pStmt = $db->prepare("SELECT id, original_filename, mime_type, file_size, location_label, latitude, longitude, uploaded_at FROM mentor_meeting_photos WHERE meeting_id = ? ORDER BY uploaded_at ASC, id ASC");
            $pStmt->execute([$meetingId]);
            jsonResponse(true, 'Meeting detail loaded.', ['meeting' => $m, 'photos' => $pStmt->fetchAll()]);
        }

        jsonResponse(false, 'Unknown action.', [], 400);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        $action = $input['action'] ?? $action;

        if ($action === 'assign' || $action === 'reassign') {
            $studentId = (int)($input['student_id'] ?? 0);
            $mentorId = (int)($input['mentor_id'] ?? 0);
            $reason = trim((string)($input['reason'] ?? ''));
            $service->assignStudentToMentor($studentId, $mentorId, $userId, $reason, $action === 'reassign' ? 'reassigned' : 'assigned');
            logAudit($userId, 'hod_mentor_' . $action, 'mentor_assignments', $studentId, "Mentor ID: {$mentorId}");
            jsonResponse(true, 'Mentor assignment saved successfully.');
        }

        if ($action === 'remove') {
            $studentId = (int)($input['student_id'] ?? 0);
            $reason = trim((string)($input['reason'] ?? ''));
            $service->removeStudentAssignment($studentId, $userId, $reason);
            logAudit($userId, 'hod_mentor_removed', 'mentor_assignments', $studentId, $reason);
            jsonResponse(true, 'Mentor assignment removed and logged in history.');
        }

        if ($action === 'auto_preview') {
            $studentIds = is_array($input['student_ids'] ?? null) ? $input['student_ids'] : [];
            $deptId = !empty($input['department_id']) ? (int)$input['department_id'] : null;
            $preview = $service->previewAutoAssign($studentIds, $deptId);
            jsonResponse(true, 'Automatic assignment preview ready.', $preview);
        }

        if ($action === 'auto_confirm') {
            $plan = is_array($input['plan'] ?? null) ? $input['plan'] : [];
            if (empty($plan)) {
                jsonResponse(false, 'No assignments in plan to confirm.', [], 400);
            }
            $assigned = 0;
            $errors = [];
            foreach ($plan as $item) {
                $sid = (int)($item['student_id'] ?? 0);
                $mid = (int)($item['mentor_id'] ?? 0);
                if ($sid <= 0 || $mid <= 0) continue;
                try {
                    $service->assignStudentToMentor($sid, $mid, $userId, 'Balanced auto-assignment by HOD', 'auto_assigned');
                    $assigned++;
                } catch (Throwable $ex) {
                    $errors[] = "Student #{$sid}: " . $ex->getMessage();
                }
            }
            logAudit($userId, 'hod_auto_assign_confirmed', 'mentor_assignments', null, "Assigned {$assigned} students");
            jsonResponse(true, "Assigned {$assigned} student(s) to mentors.", ['assigned' => $assigned, 'errors' => $errors]);
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
