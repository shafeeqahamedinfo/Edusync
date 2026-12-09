<?php
/**
 * API: Get Interactive Classroom Session State
 * Method: GET
 * Parameters: session_id
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    $state = ClassroomService::getSessionState($sessionId, (int)$user['id'], $user['role_name']);
    jsonResponse(true, 'Classroom state fetched.', $state);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 404);
}
