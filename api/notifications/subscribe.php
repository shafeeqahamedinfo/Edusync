<?php
/**
 * API: Web Push Subscription Registration
 * Method: POST
 * Body: {
 *   "endpoint": "https://...",
 *   "keys": {
 *     "p256dh": "...",
 *     "auth": "..."
 *   }
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$endpoint = trim($input['endpoint'] ?? '');
$p256dh   = trim($input['keys']['p256dh'] ?? $input['p256dh'] ?? '');
$auth     = trim($input['keys']['auth'] ?? $input['auth'] ?? '');

if (empty($endpoint) || empty($p256dh) || empty($auth)) {
    jsonResponse(false, 'Invalid push subscription payload.', [], 400);
}

try {
    $ok = NotificationService::savePushSubscription($userId, $endpoint, $p256dh, $auth);
    jsonResponse(true, 'Push subscription saved successfully.');
} catch (Exception $e) {
    jsonResponse(false, 'Failed to save push subscription: ' . $e->getMessage(), [], 500);
}
