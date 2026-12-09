<?php
/**
 * API: List Presentations (Faculty & Admin)
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$query = "SELECT pf.*, sub.subject_name, sub.subject_code, fac.name as faculty_name 
          FROM presentation_files pf
          JOIN subjects sub ON pf.subject_id = sub.id
          JOIN faculty fac ON pf.faculty_id = fac.id";

$params = [];
if ($user['role_name'] === 'Faculty') {
    $query .= " WHERE pf.faculty_id = ?";
    $params[] = $user['faculty_id'] ?? 0;
}

$query .= " ORDER BY pf.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$presentations = $stmt->fetchAll();

jsonResponse(true, 'Presentations listed.', $presentations);
