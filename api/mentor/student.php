<?php
/**
 * EduSync Student Mentor & Mentee API
 */
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/MentorService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);
if ($studentId <= 0) {
    jsonResponse(false, 'Student profile not found.', [], 400);
}

$service = new MentorService();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET') {
        $data = $service->getStudentMentorOverview($studentId);
        jsonResponse(true, 'Mentor details loaded.', $data);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        $action = $input['action'] ?? $action;

        if ($action === 'request_meeting') {
            $id = $service->createMeetingRequest($studentId, $input);
            logAudit((int)$user['id'], 'mentor_meeting_requested', 'mentor_meeting_requests', $id, $input['subject'] ?? '');
            jsonResponse(true, 'Meeting request submitted successfully.', ['request_id' => $id]);
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
