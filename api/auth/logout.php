<?php
/**
 * API: User Logout Endpoint
 * Enforces 15-minute minimum login duration for Students unless authorized by Mentor PIN.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/StudentEarlyExitService.php';

$currentUser = getCurrentUser();

if ($currentUser && ($currentUser['role_name'] ?? '') === 'Student' && !empty($currentUser['student_id'])) {
    $sessRowId = !empty($_SESSION['student_login_session_id']) ? (int)$_SESSION['student_login_session_id'] : null;
    $res = StudentEarlyExitService::attemptNormalLogout((int)$currentUser['student_id'], $sessRowId);
    if (empty($res['allowed'])) {
        jsonResponse(false, 'Early logout restricted. Complete 15 minutes or enter a 4-digit PIN from your assigned mentor.', [
            'exit_restricted'   => true,
            'remaining_seconds' => $res['remaining_seconds'] ?? 0,
            'state'             => $res['state'] ?? null,
        ], 403);
    }
}

logoutUser();
jsonResponse(true, 'Logged out successfully.', ['exit_restricted' => false, 'redirect_url' => '/edu/login.php?logged_out=1']);
