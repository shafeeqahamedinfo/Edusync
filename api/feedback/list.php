<?php
/**
 * API: List Classroom Feedback (Faculty & Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$sessionId = (int)($_GET['session_id'] ?? 0);
$facultyId = ($user['role_name'] === 'Faculty') ? (int)($user['faculty_id'] ?? 0) : 0;

$query = "SELECT fb.*, s.name as student_name, s.register_number, pf.title as presentation_title, ps.session_code
          FROM feedback fb
          JOIN students s ON fb.student_id = s.id
          JOIN presentation_sessions ps ON fb.session_id = ps.id
          JOIN presentation_files pf ON ps.presentation_id = pf.id
          WHERE 1=1";
$params = [];
if ($sessionId) {
    $query .= " AND fb.session_id = ?";
    $params[] = $sessionId;
}
if ($facultyId) {
    $query .= " AND ps.faculty_id = ?";
    $params[] = $facultyId;
}
$query .= " ORDER BY fb.created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$feedbacks = $stmt->fetchAll();

// Calculate average rating
$avgRating = 0;
if (!empty($feedbacks)) {
    $avgRating = round(array_sum(array_column($feedbacks, 'rating')) / count($feedbacks), 2);
}

jsonResponse(true, 'Feedback list retrieved.', [
    'feedbacks' => $feedbacks,
    'average_rating' => $avgRating,
    'total_reviews' => count($feedbacks)
]);
