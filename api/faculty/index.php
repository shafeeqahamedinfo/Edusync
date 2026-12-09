<?php
/**
 * API: Faculty Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $deptId = (int)($_GET['department_id'] ?? 0);
    $query = "SELECT f.*, d.name as department_name, d.code as department_code, u.status as account_status,
                     (SELECT GROUP_CONCAT(sub.subject_name SEPARATOR ', ') 
                      FROM faculty_subjects fs 
                      JOIN subjects sub ON fs.subject_id = sub.id 
                      WHERE fs.faculty_id = f.id) as assigned_subjects
              FROM faculty f
              JOIN departments d ON f.department_id = d.id
              JOIN users u ON f.user_id = u.id";
    $params = [];
    if ($deptId) {
        $query .= " WHERE f.department_id = ?";
        $params[] = $deptId;
    }
    $query .= " ORDER BY f.name ASC";
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    jsonResponse(true, 'Faculty retrieved.', $stmt->fetchAll());
} elseif ($method === 'POST') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id          = (int)($input['id'] ?? 0);
    $employeeId  = strtoupper(trim($input['employee_id'] ?? ''));
    $name        = trim($input['name'] ?? '');
    $email       = trim($input['email'] ?? '');
    $mobile      = trim($input['mobile'] ?? '');
    $deptId      = (int)($input['department_id'] ?? 0);
    $designation = trim($input['designation'] ?? 'Assistant Professor');
    $password    = $input['password'] ?? 'faculty123';
    $status      = trim($input['status'] ?? 'active');

    if (empty($employeeId) || empty($name) || empty($email) || !$deptId) {
        jsonResponse(false, 'Employee ID, Name, Email and Department are required.', [], 400);
    }

    if ($id > 0) {
        // Update
        $stmt = $db->prepare("UPDATE faculty SET employee_id = ?, name = ?, email = ?, mobile = ?, department_id = ?, designation = ?, status = ? WHERE id = ?");
        $stmt->execute([$employeeId, $name, $email, $mobile, $deptId, $designation, $status, $id]);

        // Update user email
        $fStmt = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
        $fStmt->execute([$id]);
        $uId = $fStmt->fetchColumn();
        if ($uId) {
            $db->prepare("UPDATE users SET email = ?, status = ? WHERE id = ?")->execute([$email, $status, $uId]);
        }
        jsonResponse(true, 'Faculty updated successfully.');
    } else {
        // Create user
        $passHash = password_hash($password, PASSWORD_BCRYPT);
        $uStmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 2, 'Faculty', ?)");
        $uStmt->execute([$employeeId, $email, $passHash, $status]);
        $userId = (int)$db->lastInsertId();

        $stmt = $db->prepare("INSERT INTO faculty (user_id, employee_id, name, email, mobile, department_id, designation, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $employeeId, $name, $email, $mobile, $deptId, $designation, $status]);
        jsonResponse(true, 'Faculty created successfully.', ['id' => (int)$db->lastInsertId()]);
    }
} elseif ($method === 'DELETE') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResponse(false, 'ID required.', [], 400);

    // Get user_id to cascade
    $fStmt = $db->prepare("SELECT user_id FROM faculty WHERE id = ?");
    $fStmt->execute([$id]);
    $userId = $fStmt->fetchColumn();

    $db->prepare("DELETE FROM faculty WHERE id = ?")->execute([$id]);
    if ($userId) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
    }
    jsonResponse(true, 'Faculty removed.');
}
