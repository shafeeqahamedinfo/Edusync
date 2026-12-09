<?php
/**
 * API: Mentor Early Logout PIN Requests
 * GET  ?action=list|view&request_id=...
 * POST action=generate_pin|reject
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/StudentEarlyExitService.php';

$user = requireAnyRole(['Faculty', 'Admin']);
$facultyId = (int)($user['faculty_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = trim((string)($_GET['action'] ?? 'list'));
    try {
        if ($action === 'view') {
            $reqId = (int)($_GET['request_id'] ?? 0);
            if (!$reqId) jsonResponse(false, 'Request ID is required.', [], 400);
            $data = StudentEarlyExitService::viewRequest($reqId, $user);
            jsonResponse(true, 'Early exit request loaded.', $data);
        }
        $data = StudentEarlyExitService::getMentorRequests($facultyId, $user);
        jsonResponse(true, 'Early exit requests loaded.', $data);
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
        $res = StudentEarlyExitService::generateAndSendPin($requestId, $user);
        jsonResponse(true, '4-digit early logout PIN generated and sent privately.', $res);
    } elseif ($action === 'reject') {
        $reason = trim((string)($input['reason'] ?? ''));
        $res = StudentEarlyExitService::rejectRequest($requestId, $user, $reason);
        jsonResponse(true, 'Early logout request rejected.', $res);
    } else {
        jsonResponse(false, 'Invalid action.', [], 400);
    }
} catch (Exception $e) {
    $code = stripos($e->getMessage(), 'Forbidden') !== false ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
