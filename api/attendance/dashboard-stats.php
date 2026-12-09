<?php
/**
 * API: Attendance Dashboard Real-Time Statistics & Telemetry
 * Endpoint: /api/attendance/dashboard-stats.php
 * Roles: Admin (institution-wide), Faculty (assigned periods)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/AttendanceService.php';

$user = requireAuth();
$role = $user['role_name'] ?? 'User';

if ($role !== 'Admin' && $role !== 'Faculty') {
    jsonResponse(false, 'Unauthorized to view dashboard telemetry.', [], 403);
}

$facultyId = ($role === 'Faculty') ? (int)($user['faculty_id'] ?? 0) : null;

try {
    $stats = AttendanceService::getDashboardStats($facultyId);
    jsonResponse(true, 'Attendance telemetry loaded.', $stats);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
