<?php
/**
 * API: My Classroom Bookings (Staff / Faculty)
 * Method: GET
 * Parameters:
 *   - status: 'all' | 'pending' | 'approved' | 'rejected' | 'cancelled' | 'completed'
 *   - date: string (YYYY-MM-DD)
 *   - search: string
 *   - page: int (default 1)
 *   - limit: int (default 15)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

$user = requireAnyRole(['Faculty', 'Student']);
$userId = (int)$user['id'];
$role = $user['role_name'];
$db = getDBConnection();

$filters = [
    'status' => $_GET['status'] ?? 'all',
    'date'   => $_GET['date'] ?? null,
    'search' => $_GET['search'] ?? null
];
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = max(5, min(50, (int)($_GET['limit'] ?? 15)));

try {
    if ($role === 'Student') {
        $sStmt = $db->prepare("SELECT id FROM students WHERE user_id = ?");
        $sStmt->execute([$userId]);
        $studentId = (int)$sStmt->fetchColumn();
        if (!$studentId) {
            jsonResponse(false, 'Student profile not found for current user.', [], 404);
        }
        $result = ClassroomBookingService::getStudentBookings($studentId, $filters, $page, $limit);
        jsonResponse(true, 'Student bookings retrieved successfully.', $result);
    } else {
        $facultyId = (int)($user['faculty_id'] ?? 0);
        if (!$facultyId) {
            $fStmt = $db->prepare("SELECT id FROM faculty WHERE user_id = ?");
            $fStmt->execute([$userId]);
            $facultyId = (int)$fStmt->fetchColumn();
        }
        if (!$facultyId) {
            jsonResponse(false, 'Faculty profile not found for current user.', [], 404);
        }
        $result = ClassroomBookingService::getStaffBookings($facultyId, $filters, $page, $limit);
        jsonResponse(true, 'Staff bookings retrieved successfully.', $result);
    }
} catch (Exception $e) {
    jsonResponse(false, 'Failed to retrieve bookings: ' . $e->getMessage(), [], 500);
}
