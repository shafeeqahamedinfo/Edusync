<?php
/**
 * API: Vote in Live Poll (Student)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$pollId   = (int)($input['poll_id'] ?? 0);
$optionId = (int)($input['option_id'] ?? 0);

if (!$pollId || !$optionId) {
    jsonResponse(false, 'Poll ID and Option ID required.', [], 400);
}

try {
    $db = getDBConnection();

    // Verify poll is active
    $pStmt = $db->prepare("SELECT is_active FROM polls WHERE id = ?");
    $pStmt->execute([$pollId]);
    $isActive = (bool)$pStmt->fetchColumn();

    if (!$isActive) {
        jsonResponse(false, 'This poll has ended or is closed.', [], 400);
    }

    // Check duplicate vote
    $checkStmt = $db->prepare("SELECT id FROM poll_responses WHERE poll_id = ? AND student_id = ?");
    $checkStmt->execute([$pollId, $studentId]);
    if ($checkStmt->fetch()) {
        jsonResponse(false, 'You have already submitted your vote for this poll.', [], 400);
    }

    // Record response
    $insStmt = $db->prepare("INSERT INTO poll_responses (poll_id, option_id, student_id, voted_at) VALUES (?, ?, ?, NOW())");
    $insStmt->execute([$pollId, $optionId, $studentId]);

    // Increment votes count on option
    $upStmt = $db->prepare("UPDATE poll_options SET votes_count = votes_count + 1 WHERE id = ?");
    $upStmt->execute([$optionId]);

    jsonResponse(true, 'Vote recorded successfully.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
