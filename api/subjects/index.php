<?php
/**
 * API: Subjects Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $deptId = (int)($_GET['department_id'] ?? 0);
    $query = "SELECT sub.*, d.name as department_name, d.code as department_code, sem.semester_name,
                     (SELECT COUNT(*) FROM faculty_subjects fs WHERE fs.subject_id = sub.id) as assigned_faculty_count
              FROM subjects sub
              JOIN departments d ON sub.department_id = d.id
              JOIN semesters sem ON sub.semester_id = sem.id";
    $params = [];
    if ($deptId) {
        $query .= " WHERE sub.department_id = ?";
        $params[] = $deptId;
    }
    $query .= " ORDER BY sub.subject_code ASC";
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    jsonResponse(true, 'Subjects retrieved.', $stmt->fetchAll());
} elseif ($method === 'POST') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id      = (int)($input['id'] ?? 0);
    $code    = strtoupper(trim($input['subject_code'] ?? ''));
    $name    = trim($input['subject_name'] ?? '');
    $deptId  = (int)($input['department_id'] ?? 0);
    $semId   = (int)($input['semester_id'] ?? 5);
    $credits = (int)($input['credits'] ?? 3);
    $status  = trim($input['status'] ?? 'active');

    if (empty($code) || empty($name) || !$deptId) {
        jsonResponse(false, 'Subject Code, Name and Department are required.', [], 400);
    }

    if ($id > 0) {
        $stmt = $db->prepare("UPDATE subjects SET subject_code = ?, subject_name = ?, department_id = ?, semester_id = ?, credits = ?, status = ? WHERE id = ?");
        $stmt->execute([$code, $name, $deptId, $semId, $credits, $status, $id]);
        jsonResponse(true, 'Subject updated successfully.');
    } else {
        $stmt = $db->prepare("INSERT INTO subjects (subject_code, subject_name, department_id, semester_id, credits, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$code, $name, $deptId, $semId, $credits, $status]);
        jsonResponse(true, 'Subject created successfully.', ['id' => (int)$db->lastInsertId()]);
    }
} elseif ($method === 'DELETE') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResponse(false, 'ID required.', [], 400);

    $db->prepare("DELETE FROM subjects WHERE id = ?")->execute([$id]);
    jsonResponse(true, 'Subject deleted.');
}
