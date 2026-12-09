<?php
/**
 * API: Request Classroom Booking
 * Method: POST
 * Role: Faculty, Admin
 * Body: {
 *   "booking_title": string,
 *   "purpose": string,
 *   "classroom_id": int,
 *   "booking_date": "YYYY-MM-DD",
 *   "start_time": "HH:MM",
 *   "end_time": "HH:MM",
 *   "expected_participants": int,
 *   "booking_type": "lecture" | "extra_class" | "seminar" | "workshop" | "presentation" | "special_event" | "other",
 *   "department_id": int (optional),
 *   "class_id": int (optional),
 *   "section_id": int (optional),
 *   "notes": string (optional)
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireAnyRole(['Faculty', 'Admin', 'Student']);
$userId = (int)$user['id'];
$role = $user['role_name'] ?? 'Faculty';
$db = getDBConnection();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

if ($role === 'Student') {
    $sStmt = $db->prepare("SELECT id, department_id, section_id FROM students WHERE user_id = ?");
    $sStmt->execute([$userId]);
    $student = $sStmt->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        jsonResponse(false, 'Student profile not found.', [], 404);
    }
    $requesterId = (int)$student['id'];
    $requesterType = 'student';
    if (empty($input['department_id'])) $input['department_id'] = $student['department_id'];
    if (empty($input['section_id'])) $input['section_id'] = $student['section_id'];
} else {
    $requesterType = 'faculty';
    $facultyId = (int)($user['faculty_id'] ?? 0);
    if (!$facultyId) {
        $fStmt = $db->prepare("SELECT id FROM faculty WHERE user_id = ?");
        $fStmt->execute([$userId]);
        $facultyId = (int)$fStmt->fetchColumn();
        if (!$facultyId) {
            $fStmt = $db->query("SELECT id FROM faculty ORDER BY id ASC LIMIT 1");
            $facultyId = (int)$fStmt->fetchColumn() ?: 1;
        }
    }
    $requesterId = $facultyId;
}

try {
    $result = ClassroomBookingService::createBooking($input, $userId, $requesterId, $requesterType);
    jsonResponse(true, $result['message'], $result, 201);
} catch (InvalidArgumentException $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
} catch (RuntimeException $e) {
    jsonResponse(false, $e->getMessage(), [], 409); // Conflict
} catch (Exception $e) {
    jsonResponse(false, 'Failed to submit booking request: ' . $e->getMessage(), [], 500);
}
