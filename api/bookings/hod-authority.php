<?php
/**
 * EduSync – HOD Classroom Booking Authority, Maintenance & Monitoring API
 */
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingAuthorityService.php';

$user = requireRole('Admin');
$userId = (int)$user['id'];
$db = getDBConnection();

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET') {
        if ($action === 'overview') {
            $activeAuthority = ClassroomBookingAuthorityService::getActiveAuthority();
            $authorityHistory = ClassroomBookingAuthorityService::getAuthorityHistory();
            $inactiveAlert = ($activeAuthority && $activeAuthority['staff_status'] !== 'active');

            $maint = $db->query("
                SELECT m.*, c.classroom_name, c.room_number
                FROM classroom_maintenance m
                JOIN classrooms c ON m.classroom_id = c.id
                ORDER BY m.start_datetime DESC
                LIMIT 50
            ")->fetchAll();

            $bookings = $db->query("
                SELECT b.*, c.classroom_name, c.room_number, f.name AS requester_name,
                       d.name AS department_name, u.username AS reviewer_name
                FROM classroom_bookings b
                JOIN classrooms c ON b.classroom_id = c.id
                LEFT JOIN faculty f ON b.requested_by = f.id
                LEFT JOIN departments d ON b.department_id = d.id
                LEFT JOIN users u ON b.reviewed_by = u.id
                ORDER BY b.created_at DESC
                LIMIT 150
            ")->fetchAll();

            jsonResponse(true, 'HOD booking overview loaded.', [
                'active_authority'  => $activeAuthority,
                'inactive_alert'    => $inactiveAlert,
                'authority_history' => $authorityHistory,
                'maintenance'       => $maint,
                'bookings'          => $bookings,
                'csrf_token'        => $_SESSION['csrf_token'],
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

        if ($action === 'designate_approver') {
            $staffId = (int)($input['staff_id'] ?? 0);
            $deptId  = !empty($input['department_id']) ? (int)$input['department_id'] : null;
            $res = ClassroomBookingAuthorityService::designateApprover($staffId, $deptId, $userId);
            jsonResponse(true, "Designated {$res['staff_name']} as the active Classroom Booking Approval Authority.", $res);
        }

        if ($action === 'save_maintenance') {
            $roomId = (int)($input['classroom_id'] ?? 0);
            $title  = trim((string)($input['maintenance_title'] ?? ''));
            $start  = str_replace('T', ' ', trim((string)($input['start_datetime'] ?? '')));
            $end    = str_replace('T', ' ', trim((string)($input['end_datetime'] ?? '')));
            $reason = trim((string)($input['reason'] ?? ''));

            if ($roomId <= 0 || $title === '' || $start === '' || $end === '' || strtotime($start) >= strtotime($end)) {
                jsonResponse(false, 'Valid classroom, title, start, and end datetime are required.', [], 400);
            }
            $stmt = $db->prepare("
                INSERT INTO classroom_maintenance (classroom_id, maintenance_title, start_datetime, end_datetime, reason, created_by, status)
                VALUES (?, ?, ?, ?, ?, ?, 'active')
            ");
            $stmt->execute([$roomId, $title, $start, $end, $reason ?: null, $userId]);
            jsonResponse(true, 'Maintenance / blocked period created.');
        }

        if ($action === 'toggle_maintenance') {
            $id = (int)($input['id'] ?? 0);
            $status = ($input['status'] ?? 'inactive') === 'active' ? 'active' : 'inactive';
            $db->prepare("UPDATE classroom_maintenance SET status = ? WHERE id = ?")->execute([$status, $id]);
            jsonResponse(true, 'Maintenance status updated.');
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
