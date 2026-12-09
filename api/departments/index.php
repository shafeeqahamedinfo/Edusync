<?php
/**
 * API: Departments Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->query("SELECT d.*, 
                               (SELECT COUNT(*) FROM students s WHERE s.department_id = d.id) as student_count,
                               (SELECT COUNT(*) FROM faculty f WHERE f.department_id = d.id) as faculty_count,
                               (SELECT COUNT(*) FROM subjects sub WHERE sub.department_id = d.id) as subject_count
                        FROM departments d 
                        ORDER BY d.name ASC");
    jsonResponse(true, 'Departments retrieved.', $stmt->fetchAll());
} elseif ($method === 'POST') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id      = (int)($input['id'] ?? 0);
    $code    = strtoupper(trim($input['code'] ?? ''));
    $name    = trim($input['name'] ?? '');
    $hodName = trim($input['hod_name'] ?? '');
    $status  = trim($input['status'] ?? 'active');

    if (empty($code) || empty($name)) {
        jsonResponse(false, 'Department Code and Name are required.', [], 400);
    }

    if ($id > 0) {
        $stmt = $db->prepare("UPDATE departments SET code = ?, name = ?, hod_name = ?, status = ? WHERE id = ?");
        $stmt->execute([$code, $name, $hodName, $status, $id]);
        jsonResponse(true, 'Department updated successfully.');
    } else {
        $stmt = $db->prepare("INSERT INTO departments (code, name, hod_name, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$code, $name, $hodName, $status]);
        jsonResponse(true, 'Department created successfully.', ['id' => (int)$db->lastInsertId()]);
    }
} elseif ($method === 'DELETE') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResponse(false, 'ID required.', [], 400);

    $db->prepare("DELETE FROM departments WHERE id = ?")->execute([$id]);
    jsonResponse(true, 'Department deleted.');
}
