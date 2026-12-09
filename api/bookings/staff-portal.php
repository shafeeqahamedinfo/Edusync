<?php
/**
 * EduSync – Staff Classroom Booking & Calendar API
 */
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingAuthorityService.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$db = getDBConnection();
$role = $user['role_name'];
$facultyId = (int)($user['faculty_id'] ?? 0);
$userId = (int)$user['id'];

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET') {
        if ($action === 'search_rooms') {
            $facs = !empty($_GET['facilities']) ? explode(',', (string)$_GET['facilities']) : [];
            $rooms = ClassroomBookingAuthorityService::searchClassroomsAvailability([
                'date'           => $_GET['date'] ?? date('Y-m-d'),
                'start_time'     => $_GET['start_time'] ?? '10:00',
                'end_time'       => $_GET['end_time'] ?? '11:00',
                'min_capacity'   => (int)($_GET['min_capacity'] ?? 0),
                'classroom_type' => $_GET['classroom_type'] ?? '',
                'department_id'  => $_GET['department_id'] ?? '',
                'facilities'     => $facs,
            ]);
            jsonResponse(true, 'Availability checked.', ['classrooms' => $rooms, 'csrf_token' => $_SESSION['csrf_token']]);
        }

        if ($action === 'my_bookings') {
            $stmt = $db->prepare("
                SELECT b.*, c.classroom_name, c.room_number, c.building_name, c.floor, c.classroom_type,
                       d.name AS department_name, u.username AS reviewer_name
                FROM classroom_bookings b
                JOIN classrooms c ON b.classroom_id = c.id
                LEFT JOIN departments d ON b.department_id = d.id
                LEFT JOIN users u ON b.reviewed_by = u.id
                WHERE b.requester_type = 'faculty' AND b.requested_by = ?
                ORDER BY b.booking_date DESC, b.start_time DESC
                LIMIT 150
            ");
            $stmt->execute([$facultyId]);
            jsonResponse(true, 'My bookings loaded.', ['bookings' => $stmt->fetchAll(), 'csrf_token' => $_SESSION['csrf_token']]);
        }

        if ($action === 'calendar') {
            $start = substr((string)($_GET['start'] ?? date('Y-m-01')), 0, 10);
            $end   = substr((string)($_GET['end'] ?? date('Y-m-t')), 0, 10);
            $roomId = !empty($_GET['classroom_id']) ? (int)$_GET['classroom_id'] : null;
            $deptId = !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null;
            $statusFilter = trim((string)($_GET['status'] ?? ''));

            $events = [];

            // 1. Bookings
            if ($statusFilter !== 'timetable' && $statusFilter !== 'maintenance') {
                $bSql = "
                    SELECT b.*, c.classroom_name, c.room_number, f.name AS requester_name
                    FROM classroom_bookings b
                    JOIN classrooms c ON b.classroom_id = c.id
                    LEFT JOIN faculty f ON b.requested_by = f.id
                    WHERE b.booking_date BETWEEN ? AND ?
                      AND b.status IN ('approved','pending','completed')
                ";
                $bParams = [$start, $end];
                if ($roomId) { $bSql .= " AND b.classroom_id = ?"; $bParams[] = $roomId; }
                if ($deptId) { $bSql .= " AND b.department_id = ?"; $bParams[] = $deptId; }
                if (in_array($statusFilter, ['approved','pending','completed'], true)) {
                    $bSql .= " AND b.status = ?";
                    $bParams[] = $statusFilter;
                }
                $bStmt = $db->prepare($bSql);
                $bStmt->execute($bParams);
                foreach ($bStmt->fetchAll() as $b) {
                    $color = $b['status'] === 'approved' ? '#059669' : ($b['status'] === 'pending' ? '#D97706' : '#0284C7');
                    $events[] = [
                        'id'    => 'bk_' . $b['id'],
                        'title' => "[{$b['room_number']}] {$b['booking_title']} (" . strtoupper($b['status']) . ")",
                        'start' => "{$b['booking_date']}T{$b['start_time']}",
                        'end'   => "{$b['booking_date']}T{$b['end_time']}",
                        'color' => $color,
                        'extendedProps' => [
                            'eventType' => $b['status'] === 'pending' ? 'Pending Request' : 'Approved Booking',
                            'classroom' => $b['classroom_name'],
                            'requester' => $b['requester_name'] ?? 'Staff',
                            'purpose'   => $b['purpose'],
                            'status'    => strtoupper($b['status']),
                        ]
                    ];
                }
            }

            // 2. Maintenance
            if ($statusFilter === '' || $statusFilter === 'maintenance') {
                $mSql = "
                    SELECT m.*, c.classroom_name, c.room_number
                    FROM classroom_maintenance m
                    JOIN classrooms c ON m.classroom_id = c.id
                    WHERE m.status = 'active' AND DATE(m.end_datetime) >= ? AND DATE(m.start_datetime) <= ?
                ";
                $mParams = [$start, $end];
                if ($roomId) { $mSql .= " AND m.classroom_id = ?"; $mParams[] = $roomId; }
                $mStmt = $db->prepare($mSql);
                $mStmt->execute($mParams);
                foreach ($mStmt->fetchAll() as $m) {
                    $events[] = [
                        'id'    => 'mnt_' . $m['id'],
                        'title' => "[{$m['room_number']}] Maintenance: {$m['maintenance_title']}",
                        'start' => str_replace(' ', 'T', $m['start_datetime']),
                        'end'   => str_replace(' ', 'T', $m['end_datetime']),
                        'color' => '#DC2626',
                        'extendedProps' => [
                            'eventType' => 'Maintenance',
                            'classroom' => $m['classroom_name'],
                            'requester' => 'HOD / Admin',
                            'purpose'   => $m['reason'] ?: 'Scheduled Maintenance',
                            'status'    => 'MAINTENANCE',
                        ]
                    ];
                }
            }

            // 3. Regular Timetable Classes
            if ($statusFilter === '' || $statusFilter === 'timetable') {
                $tSql = "
                    SELECT t.*, c.classroom_name, c.room_number, sub.subject_code, sub.subject_name, f.name AS faculty_name, sec.name AS section_name
                    FROM timetables t
                    JOIN classrooms c ON t.classroom_id = c.id
                    JOIN subjects sub ON t.subject_id = sub.id
                    JOIN faculty f ON t.faculty_id = f.id
                    JOIN sections sec ON t.section_id = sec.id
                    WHERE t.status = 'scheduled' AND t.is_published = 1
                ";
                $tParams = [];
                if ($roomId) { $tSql .= " AND t.classroom_id = ?"; $tParams[] = $roomId; }
                if ($deptId) { $tSql .= " AND t.department_id = ?"; $tParams[] = $deptId; }
                $tStmt = $db->prepare($tSql);
                $tStmt->execute($tParams);
                $ttRows = $tStmt->fetchAll();

                $curTs = strtotime($start);
                $endTs = min(strtotime($end), strtotime($start . ' +45 days'));
                while ($curTs <= $endTs) {
                    $dow = date('l', $curTs);
                    $dStr = date('Y-m-d', $curTs);
                    foreach ($ttRows as $t) {
                        if ($t['day_of_week'] === $dow) {
                            $events[] = [
                                'id'    => "tt_{$t['id']}_{$dStr}",
                                'title' => "[{$t['room_number']}] {$t['subject_code']} ({$t['section_name']})",
                                'start' => "{$dStr}T{$t['start_time']}",
                                'end'   => "{$dStr}T{$t['end_time']}",
                                'color' => '#4F46E5',
                                'extendedProps' => [
                                    'eventType' => 'Regular Timetable Class',
                                    'classroom' => $t['classroom_name'],
                                    'requester' => $t['faculty_name'],
                                    'purpose'   => "{$t['subject_code']} - {$t['subject_name']} (Sec {$t['section_name']})",
                                    'status'    => 'TIMETABLE',
                                ]
                            ];
                        }
                    }
                    $curTs = strtotime('+1 day', $curTs);
                }
            }

            jsonResponse(true, 'Calendar events loaded.', ['events' => $events]);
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

        if ($action === 'create_request') {
            if ($facultyId <= 0) jsonResponse(false, 'Only staff members can submit staff booking requests.', [], 403);
            $res = ClassroomBookingAuthorityService::createStaffBookingRequest($input, $facultyId, $userId);
            jsonResponse(true, 'Classroom booking request submitted (' . $res['booking_reference'] . ').', $res);
        }

        if ($action === 'cancel_request') {
            $bookingId = (int)($input['booking_id'] ?? 0);
            $reason = trim((string)($input['reason'] ?? 'Cancelled by requesting staff'));
            $res = ClassroomBookingService::cancelBooking($bookingId, $userId, $role, $reason);
            jsonResponse(true, $res['message'] ?? 'Booking cancelled.');
        }

        if ($action === 'complete_booking') {
            $bookingId = (int)($input['booking_id'] ?? 0);
            $remarks = trim((string)($input['remarks'] ?? ''));
            $res = ClassroomBookingAuthorityService::markCompleted($bookingId, $facultyId, $userId, $role, $remarks);
            jsonResponse(true, $res['message']);
        }

        jsonResponse(false, 'Unsupported action.', [], 400);
    }

    jsonResponse(false, 'Method not allowed.', [], 405);
} catch (Throwable $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
