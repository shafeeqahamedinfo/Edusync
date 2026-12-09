<?php
/**
 * API: Mentor Student Login Unlock Requests
 * GET  ?action=list|view&request_id=...
 * POST action=generate_pin|reject
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/StudentLoginLockService.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$facultyId = (int)($user['faculty_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = trim((string)($_GET['action'] ?? 'list'));
    try {
        if ($action === 'view') {
            $reqId = (int)($_GET['request_id'] ?? 0);
            if (!$reqId) jsonResponse(false, 'Request ID is required.', [], 400);
            $data = StudentLoginLockService::viewUnlockRequest($reqId, $user);
            jsonResponse(true, 'Unlock request details loaded.', $data);
        }
        $data = StudentLoginLockService::getMentorUnlockRequests($facultyId, $user);
        jsonResponse(true, 'Unlock requests loaded.', $data);
    } catch (Exception $e) {
        $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
        jsonResponse(false, $e->getMessage(), [], $code);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = trim((string)($input['action'] ?? ''));
$requestId = (int)($input['request_id'] ?? 0);
if (!$requestId) {
    jsonResponse(false, 'Request ID is required.', [], 400);
}

try {
    if ($action === 'generate_pin') {
        $res = StudentLoginLockService::generateAndSendUnlockPin($requestId, $user);
        jsonResponse(true, '4-digit unlock PIN generated and sent privately to the student.', $res);
    } elseif ($action === 'reject') {
        $reason = trim((string)($input['reason'] ?? ''));
        $res = StudentLoginLockService::rejectUnlockRequest($requestId, $user, $reason);
        jsonResponse(true, 'Unlock request rejected.', $res);
    } else {
        jsonResponse(false, 'Invalid action.', [], 400);
    }
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
