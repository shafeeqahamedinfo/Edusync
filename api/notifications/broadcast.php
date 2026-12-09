<?php
/**
 * API: Broadcast Notification to Target Audience
 * Method: POST
 * Roles Allowed: Admin, Faculty
 * Body JSON: {
 *   "target_audience": "students" | "faculty" | "admin" | "all" | "section",
 *   "target_id": 1, // optional section_id
 *   "title": "Important Announcement",
 *   "message": "Notification body content...",
 *   "category": "system" | "classes" | "attendance" | "assignments" | "exams",
 *   "priority": "normal" | "high" | "urgent" | "low",
 *   "target_url": "/edu/presentation.php" // optional
 * }
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/NotificationService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$userRole = $user['role_name'] ?? 'User';

if ($userRole !== 'Admin' && $userRole !== 'Faculty') {
    jsonResponse(false, 'Forbidden: Only Faculty and Administrators are authorized to broadcast notifications.', [], 403);
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$title          = trim($input['title'] ?? '');
$message        = trim($input['message'] ?? '');
$targetAudience = strtolower(trim($input['target_audience'] ?? ''));
$targetId       = !empty($input['target_id']) ? (int)$input['target_id'] : null;
$category       = strtolower(trim($input['category'] ?? 'system'));
$priority       = strtolower(trim($input['priority'] ?? 'normal'));
$targetUrl      = !empty($input['target_url']) ? trim($input['target_url']) : null;

// Validation
if (empty($title)) {
    jsonResponse(false, 'Notification title is required.', [], 400);
}
if (empty($message)) {
    jsonResponse(false, 'Notification message body is required.', [], 400);
}

$validAudiences = ['all', 'everyone', 'students', 'student', 'faculty', 'staff', 'admin', 'section'];
if (!in_array($targetAudience, $validAudiences)) {
    jsonResponse(false, 'Invalid target audience selected.', [], 400);
}

// Faculty role audience restrictions
if ($userRole === 'Faculty' && in_array($targetAudience, ['admin', 'all', 'everyone'])) {
    jsonResponse(false, 'Faculty members can broadcast to Students, Section, or Faculty.', [], 403);
}

if ($targetAudience === 'section' && (!$targetId || $targetId <= 0)) {
    jsonResponse(false, 'Please select a specific class section to broadcast to.', [], 400);
}

try {
    $result = NotificationService::broadcast(
        $targetAudience,
        $title,
        $message,
        $category,
        $priority,
        $targetUrl,
        $targetId,
        $userId
    );

    jsonResponse(true, "Broadcast dispatched successfully to {$result['count']} user(s).", $result);
} catch (Exception $e) {
    jsonResponse(false, 'Failed to broadcast notification: ' . $e->getMessage(), [], 500);
}
