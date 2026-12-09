<?php
/**
 * EduSync Staff / Mentor API
 */
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/MentorService.php';

$user = requireRole('Faculty');
$mentorId = (int)($user['faculty_id'] ?? 0);
if ($mentorId <= 0) {
    jsonResponse(false, 'Faculty profile not found.', [], 400);
}

$service = new MentorService();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET') {
        if ($action === 'overview') {
            $stats = $service->getMentorDashboardStats($mentorId);
            jsonResponse(true, 'Mentor overview loaded.', $stats);
        }

        if ($action === 'mentees') {
            $res = $service->getMentorMentees($mentorId, $_GET);
            jsonResponse(true, 'Mentees loaded.', $res);
        }

        if ($action === 'mentee_profile') {
            $studentId = (int)($_GET['student_id'] ?? 0);
            $profile = $service->getMenteeProfile($studentId, $mentorId, false);
            jsonResponse(true, 'Mentee profile loaded.', $profile);
        }

        if ($action === 'requests') {
            $stmt = $db->prepare("
                SELECT r.*, s.name AS student_name, s.register_number, s.mobile AS student_mobile, s.email AS student_email
                FROM mentor_meeting_requests r
                JOIN students s ON r.student_id = s.id
                WHERE r.mentor_id = ?
                ORDER BY FIELD(r.request_status, 'Pending', 'Rescheduled', 'Approved', 'Completed', 'Rejected'), r.preferred_date ASC
                LIMIT 100
            ");
            $stmt->execute([$mentorId]);
            jsonResponse(true, 'Requests loaded.', ['requests' => $stmt->fetchAll()]);
        }

        if ($action === 'meetings') {
            $stmt = $db->prepare("
                SELECT m.*, s.name AS student_name, s.register_number
                FROM mentor_meetings m
                JOIN students s ON m.student_id = s.id
                WHERE m.mentor_id = ?
                ORDER BY m.meeting_date DESC, m.start_time DESC
                LIMIT 100
            ");
            $stmt->execute([$mentorId]);
            jsonResponse(true, 'Meetings loaded.', ['meetings' => $stmt->fetchAll()]);
        }

        if ($action === 'notes') {
            $studentId = (int)($_GET['student_id'] ?? 0);
            $sql = "
                SELECT n.*, s.name AS student_name, s.register_number
                FROM mentor_notes n
                JOIN students s ON n.student_id = s.id
                WHERE n.mentor_id = ?
            ";
            $params = [$mentorId];
            if ($studentId > 0) {
                $sql .= " AND n.student_id = ?";
                $params[] = $studentId;
            }
            $sql .= " ORDER BY n.note_date DESC, n.id DESC LIMIT 100";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            jsonResponse(true, 'Notes loaded.', ['notes' => $stmt->fetchAll()]);
        }

        jsonResponse(false, 'Unknown action.', [], 400);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        $action = $input['action'] ?? $action;

        if ($action === 'respond_request') {
            $reqId = (int)($input['request_id'] ?? 0);
            $decision = (string)($input['decision'] ?? '');
            $service->respondToRequest($mentorId, $reqId, $decision, $input);
            logAudit((int)$user['id'], 'mentor_request_' . $decision, 'mentor_meeting_requests', $reqId);
            jsonResponse(true, 'Meeting request updated.');
        }

        if ($action === 'create_meeting') {
            $id = $service->createMeeting($mentorId, $input);
            logAudit((int)$user['id'], 'mentor_meeting_created', 'mentor_meetings', $id);
            jsonResponse(true, 'Meeting scheduled.', ['meeting_id' => $id]);
        }

        if ($action === 'update_meeting') {
            $meetingId = (int)($input['meeting_id'] ?? 0);
            $status = (string)($input['meeting_status'] ?? 'Completed');
            $remarks = (string)($input['mentor_remarks'] ?? '');
            $followUp = !empty($input['follow_up_date']) ? (string)$input['follow_up_date'] : null;
            $service->updateMeetingStatus($mentorId, $meetingId, $status, $remarks, $followUp);
            logAudit((int)$user['id'], 'mentor_meeting_updated', 'mentor_meetings', $meetingId, $status);
            jsonResponse(true, 'Meeting updated.');
        }

        if ($action === 'save_note') {
            $id = $service->saveMentoringNote($mentorId, $input);
            logAudit((int)$user['id'], 'mentor_note_saved', 'mentor_notes', $id);
            jsonResponse(true, 'Private mentoring note saved.', ['note_id' => $id]);
        }

        if ($action === 'toggle_followup') {
            $noteId = (int)($input['note_id'] ?? 0);
            $done = !empty($input['done']) ? 1 : 0;
            $stmt = $db->prepare("UPDATE mentor_notes SET is_follow_up_done = ? WHERE id = ? AND mentor_id = ?");
            $stmt->execute([$done, $noteId, $mentorId]);
            jsonResponse(true, 'Follow-up status updated.');
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
