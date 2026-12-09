<?php
/**
 * API: Classroom Questions & Doubt Clearance
 * Methods: GET (list questions), POST (ask, answer, upvote, pin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/ClassroomService.php';
require_once __DIR__ . '/../../services/ClassroomMonitorService.php';

$user = requireAuth();
$userId = (int)$user['id'];
$roleName = $user['role_name'] ?? 'Student';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $sessionId = (int)($_GET['session_id'] ?? 0);
    if (!$sessionId) {
        jsonResponse(false, 'Session ID is required.', [], 400);
    }

    try {
        if ($roleName === 'Student') {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        $questions = ClassroomService::getQuestions($sessionId, $roleName === 'Student' ? $userId : null);
        jsonResponse(true, 'Questions retrieved.', [
            'questions' => $questions,
            'count'     => count($questions)
        ]);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? 'ask';
    $sessionId = (int)($input['session_id'] ?? 0);

    try {
        if ($roleName === 'Student' && $sessionId > 0) {
            ClassroomMonitorService::assertStudentCanAccessPresentation($sessionId, $userId);
        }
        switch ($action) {
            case 'ask':
                if (!$sessionId) {
                    jsonResponse(false, 'Session ID is required.', [], 400);
                }
                $text = trim($input['question_text'] ?? $input['text'] ?? '');
                $isAnonymous = !empty($input['is_anonymous']);
                $q = ClassroomService::submitQuestion($sessionId, $userId, $text, $isAnonymous);
                jsonResponse(true, 'Question submitted.', $q);
                break;

            case 'answer':
                if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                    jsonResponse(false, 'Only faculty can answer doubts.', [], 403);
                }
                $questionId = (int)($input['question_id'] ?? 0);
                $answerText = trim($input['answer_text'] ?? $input['answer'] ?? '');
                $isPrivate  = !empty($input['is_private']);
                ClassroomService::answerQuestion($questionId, $userId, $answerText, $isPrivate);
                jsonResponse(true, 'Question answered successfully.');
                break;

            case 'upvote':
                $questionId = (int)($input['question_id'] ?? 0);
                if (!$questionId) {
                    jsonResponse(false, 'Question ID is required.', [], 400);
                }
                $newCount = ClassroomService::upvoteQuestion($questionId, $userId);
                jsonResponse(true, 'Vote recorded.', ['question_id' => $questionId, 'upvotes' => $newCount]);
                break;

            case 'pin':
                if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                    jsonResponse(false, 'Only faculty can pin questions.', [], 403);
                }
                $questionId = (int)($input['question_id'] ?? 0);
                $pinned = isset($input['pinned']) ? (bool)$input['pinned'] : true;
                ClassroomService::pinQuestion($questionId, $userId, $pinned);
                jsonResponse(true, $pinned ? 'Question pinned to top.' : 'Question unpinned.');
                break;

            default:
                jsonResponse(false, "Unknown question action: {$action}", [], 400);
                break;
        }
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
