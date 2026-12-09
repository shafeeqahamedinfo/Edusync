<?php
/**
 * API: Get Live Poll Results with Vote Tally
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$sessionId = (int)($_GET['session_id'] ?? 0);
$pollId    = (int)($_GET['poll_id'] ?? 0);

try {
    if ($pollId) {
        $pStmt = $db->prepare("SELECT * FROM polls WHERE id = ?");
        $pStmt->execute([$pollId]);
        $poll = $pStmt->fetch();
    } elseif ($sessionId) {
        $pStmt = $db->prepare("SELECT * FROM polls WHERE session_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
        $pStmt->execute([$sessionId]);
        $poll = $pStmt->fetch();
    } else {
        jsonResponse(false, 'Session ID or Poll ID required.', [], 400);
    }

    if (!$poll) {
        jsonResponse(true, 'No active poll.', null);
    }

    $optStmt = $db->prepare("SELECT * FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
    $optStmt->execute([$poll['id']]);
    $options = $optStmt->fetchAll();

    $totalVotes = array_sum(array_column($options, 'votes_count'));

    // Append percentage
    foreach ($options as &$opt) {
        $opt['percentage'] = ($totalVotes > 0) ? round(($opt['votes_count'] / $totalVotes) * 100, 1) : 0;
    }

    jsonResponse(true, 'Poll results', [
        'poll'        => $poll,
        'options'     => $options,
        'total_votes' => $totalVotes
    ]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage(), [], 500);
}
