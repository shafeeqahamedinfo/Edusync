<?php
/**
 * API: Student Login Lock Actions (Locked Login Screen)
 * GET  ?action=status      -> Returns lock state, mentor info, request status & private messages
 * POST action=request_pin  -> Submits unlock PIN request to assigned mentor
 * POST action=verify_pin   -> Verifies 4-digit mentor PIN and unlocks account
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/StudentLoginLockService.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$lockedStudentId = (int)($_SESSION['locked_student_id'] ?? 0);
if ($lockedStudentId <= 0) {
    jsonResponse(false, 'No locked student session found. Please sign in with your register number and password first.', [], 401);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $state = StudentLoginLockService::getStudentLockState($lockedStudentId);
        jsonResponse(true, 'Lock status loaded.', $state);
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
        $state = StudentLoginLockService::submitUnlockRequest($lockedStudentId, $msg ?: null);
        jsonResponse(true, 'Unlock PIN request sent to your assigned mentor.', $state);
    } elseif ($action === 'verify_pin') {
        $pin = trim((string)($input['pin'] ?? ''));
        $res = StudentLoginLockService::verifyUnlockPin($lockedStudentId, $pin);
        unset($_SESSION['locked_student_id']);
        jsonResponse(true, $res['message'], $res);
    } else {
        jsonResponse(false, 'Invalid action.', [], 400);
    }
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
