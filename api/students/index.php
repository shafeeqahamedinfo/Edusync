<?php
/**
 * API: Students Management
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $deptId    = (int)($_GET['department_id'] ?? 0);
    $sectionId = (int)($_GET['section_id'] ?? 0);
    $search    = trim($_GET['search'] ?? '');

    $query = "SELECT s.*, d.name as department_name, d.code as department_code, 
                     sec.name as section_name, sem.semester_name,
                     u.status as account_status
              FROM students s
              JOIN departments d ON s.department_id = d.id
              JOIN sections sec ON s.section_id = sec.id
              JOIN semesters sem ON s.semester_id = sem.id
              JOIN users u ON s.user_id = u.id
              WHERE 1=1";
    $params = [];
    if ($deptId) {
        $query .= " AND s.department_id = ?";
        $params[] = $deptId;
    }
    if ($sectionId) {
        $query .= " AND s.section_id = ?";
        $params[] = $sectionId;
    }
    if (!empty($search)) {
        $query .= " AND (s.name LIKE ? OR s.register_number LIKE ? OR s.email LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $query .= " ORDER BY s.register_number ASC";
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    jsonResponse(true, 'Students retrieved.', $stmt->fetchAll());
} elseif ($method === 'POST') {
    if (!in_array($user['role_name'], ['Admin', 'Faculty'])) jsonResponse(false, 'Permission denied.', [], 403);

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id        = (int)($input['id'] ?? 0);
    $regNo     = strtoupper(trim($input['register_number'] ?? ''));
    $name      = trim($input['name'] ?? '');
    $email     = trim($input['email'] ?? '');
    $mobile    = trim($input['mobile'] ?? '');
    $deptId    = (int)($input['department_id'] ?? 0);
    $sectionId = (int)($input['section_id'] ?? 0);
    $yearId    = (int)($input['academic_year_id'] ?? 2);
    $semId     = (int)($input['semester_id'] ?? 5);
    $password  = $input['password'] ?? 'student123';
    $status    = trim($input['status'] ?? 'active');

    if (empty($regNo) || empty($name) || empty($email) || !$deptId || !$sectionId) {
        jsonResponse(false, 'Register Number, Name, Email, Department and Section are required.', [], 400);
    }

    if ($id > 0) {
        // Update
        $stmt = $db->prepare("UPDATE students SET register_number = ?, name = ?, email = ?, mobile = ?, department_id = ?, section_id = ?, academic_year_id = ?, semester_id = ?, status = ? WHERE id = ?");
        $stmt->execute([$regNo, $name, $email, $mobile, $deptId, $sectionId, $yearId, $semId, $status, $id]);

        $sStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
        $sStmt->execute([$id]);
        $uId = $sStmt->fetchColumn();
        if ($uId) {
            $db->prepare("UPDATE users SET username = ?, email = ?, status = ? WHERE id = ?")->execute([$regNo, $email, $status, $uId]);
        }
        jsonResponse(true, 'Student updated successfully.');
    } else {
        // Create
        $passHash = password_hash($password, PASSWORD_BCRYPT);
        $uStmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 3, 'Student', ?)");
        $uStmt->execute([$regNo, $email, $passHash, $status]);
        $userId = (int)$db->lastInsertId();

        $stmt = $db->prepare("INSERT INTO students (user_id, register_number, name, email, mobile, department_id, section_id, academic_year_id, semester_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $regNo, $name, $email, $mobile, $deptId, $sectionId, $yearId, $semId, $status]);
        jsonResponse(true, 'Student registered successfully.', ['id' => (int)$db->lastInsertId()]);
    }
} elseif ($method === 'DELETE') {
    if ($user['role_name'] !== 'Admin') jsonResponse(false, 'Admin only.', [], 403);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonResponse(false, 'ID required.', [], 400);

    $sStmt = $db->prepare("SELECT user_id FROM students WHERE id = ?");
    $sStmt->execute([$id]);
    $userId = $sStmt->fetchColumn();

    $db->prepare("DELETE FROM students WHERE id = ?")->execute([$id]);
    if ($userId) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
    }
    jsonResponse(true, 'Student removed.');
}
