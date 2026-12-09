<?php
/**
 * API: Web Push Subscription Removal
 * Method: POST
 * Body: { "endpoint": "https://..." }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$endpoint = trim($input['endpoint'] ?? '');

if (empty($endpoint)) {
    jsonResponse(false, 'Endpoint is required.', [], 400);
}

try {
    $ok = NotificationService::deletePushSubscription($userId, $endpoint);
    jsonResponse(true, 'Push subscription removed successfully.');
} catch (Exception $e) {
    jsonResponse(false, 'Failed to remove push subscription: ' . $e->getMessage(), [], 500);
}
