<?php
/**
 * API: Create & Broadcast Official Institution Announcement
 * Method: POST
 * Role: Admin ONLY (Strict role-based security & audit logging)
 */
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../middleware/auth.php';
require_once __DIR__ . '/../../../middleware/role.php';
require_once __DIR__ . '/../../../services/NotificationService.php';

header('Content-Type: application/json; charset=UTF-8');

// Strict role verification: only authenticated Admin can create announcements
$user = requireRole('Admin');
$adminUserId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method Not Allowed. POST is required.', [], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$title          = trim($input['title'] ?? '');
$message        = trim($input['message'] ?? '');
$targetAudience = strtolower(trim($input['target_audience'] ?? 'all'));
$targetId       = !empty($input['target_id']) ? (int)$input['target_id'] : null;
$category       = strtolower(trim($input['category'] ?? 'announcements'));
$priority       = strtolower(trim($input['priority'] ?? 'normal'));
$targetUrl      = !empty($input['target_url']) ? trim($input['target_url']) : null;
$confirmed      = !empty($input['confirmed']);

if (empty($title)) {
    jsonResponse(false, 'Announcement title is required.', [], 400);
}
if (empty($message)) {
    jsonResponse(false, 'Announcement message content is required.', [], 400);
}

$validAudiences = ['all', 'everyone', 'students', 'student', 'staff', 'faculty', 'admin', 'section', 'class'];
if (!in_array($targetAudience, $validAudiences)) {
    jsonResponse(false, 'Invalid target audience selected.', [], 400);
}

// Confirmation requirement for large group broadcasts
if (in_array($targetAudience, ['all', 'everyone', 'students']) && !$confirmed) {
    jsonResponse(false, 'Confirmation is required before broadcasting to institution-wide audience or all students.', [
        'requires_confirmation' => true,
        'target_audience'       => $targetAudience
    ], 422);
}

try {
    $result = NotificationService::createAnnouncement($adminUserId, [
        'title'           => $title,
        'message'         => $message,
        'target_audience' => $targetAudience,
        'target_id'       => $targetId,
        'category'        => $category,
        'priority'        => $priority,
        'target_url'      => $targetUrl
    ]);

    jsonResponse(true, "Announcement broadcast dispatched successfully to {$result['recipient_count']} recipient(s).", $result);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to create and dispatch announcement: ' . $e->getMessage(), [], 500);
}
