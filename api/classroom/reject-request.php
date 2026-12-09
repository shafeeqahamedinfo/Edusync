<?php
/**
 * API: Staff Reject Student Entry or Re-entry Request
 * Method: POST
 * Body: { "request_id": 12, "reason": "Optional note" }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAnyRole(['Faculty', 'Admin']);
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$csrf = ClassroomMonitorService::extractRequestCsrfToken($input);
if (!empty($_SESSION['csrf_token']) && $csrf !== null && !ClassroomMonitorService::verifyCsrfToken($csrf)) {
    jsonResponse(false, 'Invalid CSRF security token.', [], 403);
}

$requestId = (int)($input['request_id'] ?? 0);
$reason = trim((string)($input['reason'] ?? $input['rejection_reason'] ?? ''));
if (!$requestId) {
    jsonResponse(false, 'request_id is required.', [], 400);
}

try {
    $result = ClassroomMonitorService::reviewEntryRequest($requestId, $user, 'REJECTED', $reason ?: null);
    jsonResponse(true, 'Student request rejected.', $result);
} catch (Exception $e) {
    $code = str_contains($e->getMessage(), 'Forbidden') ? 403 : 400;
    jsonResponse(false, $e->getMessage(), [], $code);
}
