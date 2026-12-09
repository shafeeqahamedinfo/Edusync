<?php
/**
 * EduSync – Designated Staff Classroom Booking Approval API
 * Strictly restricted to the HOD-designated active approval staff member.
 */
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingAuthorityService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);
$userId = (int)$user['id'];

if (!ClassroomBookingAuthorityService::isDesignatedApprover($facultyId)) {
    jsonResponse(false, 'Forbidden: Only the HOD-designated Classroom Booking Approval Authority can access this endpoint.', [], 403);
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET') {
        if ($action === 'overview') {
            $pending  = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'pending'")->fetchColumn();
            $approved = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'approved'")->fetchColumn();
            $rejected = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'rejected'")->fetchColumn();
            $today    = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'approved' AND booking_date = CURDATE()")->fetchColumn();
            $upcoming = (int)$db->query("SELECT COUNT(*) FROM classroom_bookings WHERE status = 'approved' AND booking_date > CURDATE()")->fetchColumn();
            jsonResponse(true, 'Overview loaded.', [
                'pending' => $pending, 'approved' => $approved, 'rejected' => $rejected,
                'today' => $today, 'upcoming' => $upcoming, 'csrf_token' => $_SESSION['csrf_token']
            ]);
        }

        if ($action === 'requests') {
            $status = trim((string)($_GET['status'] ?? 'pending'));
            $sql = "
                SELECT b.*, c.classroom_name, c.room_number, c.capacity, f.name AS requester_name, f.employee_id AS requester_emp_id,
                       d.name AS department_name
                FROM classroom_bookings b
                JOIN classrooms c ON b.classroom_id = c.id
                LEFT JOIN faculty f ON b.requested_by = f.id
                LEFT JOIN departments d ON b.department_id = d.id
            ";
            $params = [];
            if ($status !== '' && $status !== 'all') {
                $sql .= " WHERE b.status = ?";
                $params[] = $status;
            }
            $sql .= " ORDER BY FIELD(b.status,'pending','approved','rejected','completed','cancelled'), b.booking_date ASC, b.start_time ASC LIMIT 150";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            jsonResponse(true, 'Requests loaded.', ['requests' => $stmt->fetchAll()]);
        }

        if ($action === 'request_detail') {
            $bookingId = (int)($_GET['booking_id'] ?? 0);
            $stmt = $db->prepare("
                SELECT b.*, c.classroom_name, c.room_number, c.capacity, c.classroom_type,
                       c.has_projector, c.has_smart_board, c.has_computer, c.has_wifi, c.has_ac,
                       f.name AS requester_name, f.employee_id AS requester_emp_id, f.email AS requester_email, f.designation AS requester_designation,
                       d.name AS department_name
                FROM classroom_bookings b
                JOIN classrooms c ON b.classroom_id = c.id
                LEFT JOIN faculty f ON b.requested_by = f.id
                LEFT JOIN departments d ON b.department_id = d.id
                WHERE b.id = ?
            ");
            $stmt->execute([$bookingId]);
            $b = $stmt->fetch();
            if (!$b) jsonResponse(false, 'Booking not found.', [], 404);

            $avail = ClassroomBookingService::checkAvailability(
                (int)$b['classroom_id'], $b['booking_date'], $b['start_time'], $b['end_time'],
                (int)$b['expected_participants'], $bookingId
            );
            $alternatives = array_values(array_filter(
                ClassroomBookingAuthorityService::searchClassroomsAvailability([
                    'date' => $b['booking_date'],
                    'start_time' => $b['start_time'],
                    'end_time' => $b['end_time'],
                    'min_capacity' => (int)$b['expected_participants'],
                ]),
                fn($r) => $r['available'] && (int)$r['id'] !== (int)$b['classroom_id']
            ));

            jsonResponse(true, 'Detail loaded.', [
                'booking'      => $b,
                'availability' => $avail,
                'alternatives' => array_slice($alternatives, 0, 5),
            ]);
        }

        jsonResponse(false, 'Unknown action.', [], 400);
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        $csrf = $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
            jsonResponse(false, 'Invalid CSRF token.', [], 403);
        }

        $action = $input['action'] ?? $action;
        $bookingId = (int)($input['booking_id'] ?? 0);

        if ($action === 'approve') {
            $res = ClassroomBookingAuthorityService::approveByDesignatedStaff($bookingId, $facultyId, $userId, $input['remarks'] ?? null);
            jsonResponse(true, $res['message']);
        }
        if ($action === 'reject') {
            $res = ClassroomBookingAuthorityService::rejectByDesignatedStaff($bookingId, $facultyId, $userId, (string)($input['reason'] ?? ''));
            jsonResponse(true, $res['message']);
        }
        if ($action === 'request_info') {
            $res = ClassroomBookingAuthorityService::requestMoreInfo($bookingId, $facultyId, $userId, (string)($input['note'] ?? ''));
            jsonResponse(true, $res['message']);
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
