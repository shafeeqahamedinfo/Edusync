<?php
/**
 * API: User Notification Preferences
 * Method: GET (read) | POST (update)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    try {
        $prefs = NotificationService::getPreferences($userId);
        jsonResponse(true, 'Preferences retrieved successfully.', [
            'preferences' => $prefs,
            'categories'  => NotificationService::CATEGORIES
        ]);
    } catch (Exception $e) {
        jsonResponse(false, 'Failed to get preferences: ' . $e->getMessage(), [], 500);
    }
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $preferences = $input['preferences'] ?? [];

    if (!is_array($preferences)) {
        jsonResponse(false, 'Invalid preferences payload format.', [], 400);
    }

    try {
        NotificationService::updatePreferences($userId, $preferences);
        $updated = NotificationService::getPreferences($userId);
        jsonResponse(true, 'Notification preferences updated successfully.', [
            'preferences' => $updated
        ]);
    } catch (Exception $e) {
        jsonResponse(false, 'Failed to update preferences: ' . $e->getMessage(), [], 500);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
