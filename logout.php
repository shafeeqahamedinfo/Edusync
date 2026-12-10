<?php
/**
 * EduSync Unified Logout Handler
 * Enforces 15-minute minimum login duration for Students unless authorized by Mentor PIN.
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/auth.php';
require_once __DIR__ . '/services/StudentEarlyExitService.php';

$currentUser = getCurrentUser();

if ($currentUser && ($currentUser['role_name'] ?? '') === 'Student' && !empty($currentUser['student_id'])) {
    $sessRowId = !empty($_SESSION['student_login_session_id']) ? (int)$_SESSION['student_login_session_id'] : null;
    $res = StudentEarlyExitService::attemptNormalLogout((int)$currentUser['student_id'], $sessRowId);
    if (empty($res['allowed'])) {
        // Keep student logged in and redirect to dashboard with early exit restriction popup
        header("Location: " . APP_BASE_PATH . "/student/dashboard.php?early_exit_restricted=1");
        exit;
    }
}

logoutUser();
header("Location: " . APP_BASE_PATH . "/login.php?logged_out=1");
exit;
