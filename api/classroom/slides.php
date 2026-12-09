<?php
/**
 * API: Classroom Presentation Slides (List & Thumbnails)
 * Methods: GET (fetch all slides), POST (update/add slide)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$sessionId = (int)($_GET['session_id'] ?? $_POST['session_id'] ?? 0);

if (!$sessionId) {
    jsonResponse(false, 'Session ID is required.', [], 400);
}

try {
    if (strcasecmp($user['role_name'] ?? '', 'Student') === 0) {
        ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, (int)$user['id']);
    }
    $slides = ClassroomService::getSlides($sessionId);
    jsonResponse(true, 'Slides retrieved successfully.', [
        'count'  => count($slides),
        'slides' => $slides
    ]);
} catch (Exception $e) {
    $msg = $e->getMessage();
    $code = (str_contains($msg, 'Access') || str_contains($msg, 'Approval') || str_contains($msg, 'required')) ? 403 : 400;
    jsonResponse(false, $msg, ['terminated' => ($code === 403)], $code);
}
