<?php
/**
 * API: HOD / Admin Student Exit Restriction Settings & Monitoring
 * GET  -> Monitoring overview & policy
 * POST -> Update policy
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/StudentEarlyExitService.php';

$user = requireRole('Admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $data = StudentEarlyExitService::getHodMonitoringData($user);
        jsonResponse(true, 'HOD exit restriction monitoring loaded.', $data);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
try {
    $policy = StudentEarlyExitService::updatePolicy($user, $input);
    jsonResponse(true, 'Exit restriction policy saved.', ['policy' => $policy]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
