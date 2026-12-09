<?php
/**
 * API: List and Filter Study Materials
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();

$subjectId    = (int)($_GET['subject_id'] ?? 0);
$semesterId   = (int)($_GET['semester_id'] ?? 0);
$unitNumber   = (int)($_GET['unit_number'] ?? 0);
$search       = trim($_GET['search'] ?? '');

$query = "SELECT m.*, sub.subject_name, sub.subject_code, d.name as department_name, fac.name as faculty_name 
          FROM study_materials m
          JOIN subjects sub ON m.subject_id = sub.id
          JOIN departments d ON m.department_id = d.id
          JOIN faculty fac ON m.faculty_id = fac.id
          WHERE 1=1";

$params = [];
if ($subjectId) {
    $query .= " AND m.subject_id = ?";
    $params[] = $subjectId;
}
if ($semesterId) {
    $query .= " AND m.semester_id = ?";
    $params[] = $semesterId;
}
if ($unitNumber) {
    $query .= " AND m.unit_number = ?";
    $params[] = $unitNumber;
}
if (!empty($search)) {
    $query .= " AND (m.title LIKE ? OR m.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$query .= " ORDER BY m.subject_id ASC, m.unit_number ASC, m.uploaded_at DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$materials = $stmt->fetchAll();

jsonResponse(true, 'Materials retrieved.', $materials);
