<?php
/**
 * API: Create & Start Live Poll (Faculty)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/role.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$sessionId = (int)($input['session_id'] ?? 0);
$question  = trim($input['question'] ?? '');
$options   = $input['options'] ?? [];

if (!$sessionId || empty($question) || !is_array($options) || count($options) < 2) {
    jsonResponse(false, 'Please provide a question and at least 2 options.', [], 400);
}

try {
    $db = getDBConnection();

    // Close any previous active polls in this session
    $db->prepare("UPDATE polls SET is_active = 0, ended_at = NOW() WHERE session_id = ?")->execute([$sessionId]);

    // Create poll
    $stmt = $db->prepare("INSERT INTO polls (session_id, faculty_id, question, is_active, created_at) VALUES (?, ?, ?, 1, NOW())");
    $stmt->execute([$sessionId, $facultyId, $question]);
    $pollId = (int)$db->lastInsertId();

    // Insert options
    $optStmt = $db->prepare("INSERT INTO poll_options (poll_id, option_text, option_order, votes_count) VALUES (?, ?, ?, 0)");
    foreach ($options as $idx => $optText) {
        $cleanOpt = trim($optText);
        if (!empty($cleanOpt)) {
            $optStmt->execute([$pollId, $cleanOpt, $idx + 1]);
        }
    }

    // Query inserted options
    $optListStmt = $db->prepare("SELECT id, option_text, option_order FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
    $optListStmt->execute([$pollId]);
    $insertedOptions = $optListStmt->fetchAll();

    jsonResponse(true, 'Live poll published to students.', [
        'poll_id'  => $pollId,
        'question' => $question,
        'options'  => $insertedOptions
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
