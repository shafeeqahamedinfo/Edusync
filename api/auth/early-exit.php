<?php
/**
 * API: Student 15-Minute Exit Restriction Actions
 * GET  ?action=status          -> Get server-side timer, mentor info, request status & private messages
 * POST action=request_pin      -> Request 4-digit early logout PIN from assigned mentor
 * POST action=verify_pin_logout-> Verify 4-digit PIN and immediately log out
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/StudentEarlyExitService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);
if ($studentId <= 0) {
    jsonResponse(false, 'Student profile not found.', [], 400);
}
$sessRowId = !empty($_SESSION['student_login_session_id']) ? (int)$_SESSION['student_login_session_id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $state = StudentEarlyExitService::getActiveSessionState($studentId, $sessRowId);
        $_SESSION['student_login_session_id'] = $state['login_session_id'];
        jsonResponse(true, 'Exit timer state loaded.', $state);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = trim((string)($input['action'] ?? ''));

try {
    if ($action === 'request_pin') {
        $msg = trim((string)($input['message'] ?? ''));
        $state = StudentEarlyExitService::submitEarlyExitRequest($studentId, $sessRowId, $msg ?: null);
        jsonResponse(true, 'Early logout PIN request sent to your assigned mentor.', $state);
    } elseif ($action === 'verify_pin_logout') {
        $pin = trim((string)($input['pin'] ?? ''));
        $res = StudentEarlyExitService::verifyPinAndAuthorizeLogout($studentId, $pin, $sessRowId);
        logoutUser();
        jsonResponse(true, 'Early logout authorized by mentor PIN.', [
            'authorized'   => true,
            'redirect_url' => APP_BASE_PATH . '/login.php?logged_out=1',
        ]);
    } else {
        jsonResponse(false, 'Invalid action.', [], 400);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
