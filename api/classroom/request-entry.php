<?php
/**
 * API: Student Request Initial Entry Approval
 * Method: POST
 * Body: { "code": "123456" } or { "session_id": 1, "device_type": "...", "browser_name": "...", "fullscreen_supported": true }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireRole('Student');
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$codeOrId = trim((string)($input['code'] ?? $input['session_id'] ?? $_GET['code'] ?? $_GET['session_id'] ?? ''));
if ($codeOrId === '') {
    jsonResponse(false, 'Please provide a 6-digit classroom PIN or session ID.', [], 400);
}

try {
    $res = ClassroomMonitorService::requestInitialEntry($codeOrId, (int)$user['id'], [
        'device_type'          => $input['device_type'] ?? 'Desktop',
        'browser_name'         => $input['browser_name'] ?? 'Unknown',
        'fullscreen_supported' => $input['fullscreen_supported'] ?? true,
    ]);
    $msg = match ($res['request_status'] ?? 'PENDING') {
        'APPROVED' => 'Entry request approved. You may enter the live classroom.',
        'REJECTED' => 'Your entry request was rejected by the instructor.',
        default    => 'Entry request submitted. Waiting for staff approval.',
    };
    jsonResponse(true, $msg, $res);
} catch (Exception $e) {
    $code = (str_contains($e->getMessage(), 'Denied') || str_contains($e->getMessage(), 'Access')) ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
