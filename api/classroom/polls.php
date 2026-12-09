<?php
/**
 * API: Classroom Polls & Quizzes
 * Methods: GET (poll status), POST (create, vote, close, score)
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
        $state = ClassroomService::getSessionState($sessionId, $userId, $roleName);
        jsonResponse(true, 'Active poll state fetched.', ['active_poll' => $state['active_poll']]);
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? 'vote';

    try {
        if ($roleName === 'Student' && !empty($input['session_id'])) {
            ClassroomMonitorService::assertStudentCanAccessPresentation((int)$input['session_id'], $userId);
        }
        switch ($action) {
            case 'create':
                if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                    jsonResponse(false, 'Only faculty can create live polls and quizzes.', [], 403);
                }
                $sessionId          = (int)($input['session_id'] ?? 0);
                $question           = trim($input['question'] ?? '');
                $options            = (array)($input['options'] ?? []);
                $pollType           = trim($input['poll_type'] ?? 'single_choice');
                $timerSeconds       = (int)($input['timer_seconds'] ?? 60);
                $isAnonymous        = !empty($input['is_anonymous']);
                $correctOptionIndex = isset($input['correct_option_index']) && $input['correct_option_index'] !== '' ? (int)$input['correct_option_index'] : null;
                $points             = (int)($input['points'] ?? 1);

                $poll = ClassroomService::createPoll(
                    $sessionId,
                    $userId,
                    $question,
                    $options,
                    $pollType,
                    $timerSeconds,
                    $isAnonymous,
                    $correctOptionIndex,
                    $points
                );
                jsonResponse(true, 'Live poll published to students.', $poll);
                break;

            case 'vote':
                $pollId     = (int)($input['poll_id'] ?? 0);
                $optionId   = !empty($input['option_id']) ? (int)$input['option_id'] : null;
                $textAnswer = isset($input['text_answer']) ? trim($input['text_answer']) : null;

                if (!$pollId || (!$optionId && empty($textAnswer))) {
                    jsonResponse(false, 'Poll ID and valid response required.', [], 400);
                }

                $res = ClassroomService::votePoll($pollId, $userId, $optionId, $textAnswer);
                jsonResponse(true, 'Response recorded successfully.', $res);
                break;

            case 'close':
                if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                    jsonResponse(false, 'Only faculty can close live polls.', [], 403);
                }
                $pollId = (int)($input['poll_id'] ?? 0);
                $res = ClassroomService::closePoll($pollId, $userId);
                jsonResponse(true, 'Poll closed and final results compiled.', $res);
                break;

            case 'confirm_scores':
                if ($roleName !== 'Faculty' && $roleName !== 'Admin') {
                    jsonResponse(false, 'Only faculty can confirm academic quiz scores.', [], 403);
                }
                $pollId = (int)($input['poll_id'] ?? 0);
                $count = ClassroomService::confirmQuizScores($pollId, $userId);
                jsonResponse(true, "Quiz scores confirmed and notified for {$count} student(s).", ['awarded_count' => $count]);
                break;

            default:
                jsonResponse(false, "Unknown poll action: {$action}", [], 400);
                break;
        }
    } catch (Exception $e) {
        jsonResponse(false, $e->getMessage(), [], 400);
    }
} else {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
