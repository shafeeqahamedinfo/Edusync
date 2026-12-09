<?php
/**
 * API: HOD / Admin Student Login Lock Settings & Monitoring
 * GET  -> Monitoring overview & policy
 * POST -> Update policy
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../services/StudentLoginLockService.php';

$user = requireRole('Admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $data = StudentLoginLockService::getHodMonitoringData($user);
        jsonResponse(true, 'HOD login lock monitoring loaded.', $data);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
try {
    $policy = StudentLoginLockService::updatePolicy($user, $input);
    jsonResponse(true, 'Student Login Lock policy saved.', ['policy' => $policy]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 400);
}
