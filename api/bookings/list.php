<?php
/**
 * API: Admin Classroom Bookings Management List
 * Method: GET
 * Role: Admin
 * Parameters:
 *   - status: 'all' | 'pending' | 'approved' | 'rejected' | 'cancelled' | 'completed'
 *   - date: string (YYYY-MM-DD)
 *   - classroom_id: int
 *   - department_id: int
 *   - requested_by: int
 *   - search: string
 *   - page: int (default 1)
 *   - limit: int (default 20)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomBookingService.php';

requireRole('Admin');

$filters = [
    'status'         => $_GET['status'] ?? 'all',
    'date'           => $_GET['date'] ?? null,
    'classroom_id'   => !empty($_GET['classroom_id']) ? (int)$_GET['classroom_id'] : null,
    'department_id'  => !empty($_GET['department_id']) ? (int)$_GET['department_id'] : null,
    'requested_by'   => !empty($_GET['requested_by']) ? (int)$_GET['requested_by'] : null,
    'requester_type' => !empty($_GET['requester_type']) ? trim($_GET['requester_type']) : null,
    'search'         => $_GET['search'] ?? null
];
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = max(5, min(100, (int)($_GET['limit'] ?? 20)));

try {
    $result = ClassroomBookingService::getAdminBookings($filters, $page, $limit);
    jsonResponse(true, 'Booking requests retrieved successfully.', $result);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to retrieve bookings: ' . $e->getMessage(), [], 500);
}
