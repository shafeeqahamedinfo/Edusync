<?php
/**
 * API: Sections Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $deptId = (int)($_GET['department_id'] ?? 0);
    $query = "SELECT s.*, d.name as department_name, d.code as department_code, 
                     ay.year_name, sem.semester_name,
                     (SELECT COUNT(*) FROM students stud WHERE stud.section_id = s.id) as student_count
              FROM sections s
              JOIN departments d ON s.department_id = d.id
              JOIN academic_years ay ON s.academic_year_id = ay.id
              JOIN semesters sem ON s.semester_id = sem.id";
    $params = [];
    if ($deptId) {
        $query .= " WHERE s.department_id = ?";
        $params[] = $deptId;
    }
    $query .= " ORDER BY d.name ASC, s.name ASC";
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    jsonResponse(true, 'Sections retrieved.', $stmt->fetchAll());
} elseif ($method === 'POST') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id      = (int)($input['id'] ?? 0);
    $deptId  = (int)($input['department_id'] ?? 0);
    $name    = trim($input['name'] ?? '');
    $yearId  = (int)($input['academic_year_id'] ?? 2);
    $semId   = (int)($input['semester_id'] ?? 5);

    if (empty($name) || !$deptId) {
        jsonResponse(false, 'Section Name and Department are required.', [], 400);
    }

    if ($id > 0) {
        $stmt = $db->prepare("UPDATE sections SET department_id = ?, name = ?, academic_year_id = ?, semester_id = ? WHERE id = ?");
        $stmt->execute([$deptId, $name, $yearId, $semId, $id]);
        jsonResponse(true, 'Section updated successfully.');
    } else {
        $stmt = $db->prepare("INSERT INTO sections (department_id, name, academic_year_id, semester_id) VALUES (?, ?, ?, ?)");
        $stmt->execute([$deptId, $name, $yearId, $semId]);
        jsonResponse(true, 'Section created successfully.', ['id' => (int)$db->lastInsertId()]);
    }
} elseif ($method === 'DELETE') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResponse(false, 'ID required.', [], 400);

    $db->prepare("DELETE FROM sections WHERE id = ?")->execute([$id]);
    jsonResponse(true, 'Section deleted.');
}
