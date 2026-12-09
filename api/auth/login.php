<?php
/**
 * API: User Authentication Login Endpoint
 * Returns JSON response with user session info
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../services/StudentEarlyExitService.php';

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$identifier = trim($input['identifier'] ?? $input['username'] ?? '');
$password   = $input['password'] ?? '';
$role       = trim($input['role'] ?? '');

if (empty($identifier) || empty($password)) {
    jsonResponse(false, 'Identifier (username/register number) and password are required.', [], 400);
}

try {
    $db = getDBConnection();
    
    // Search by username or email
    $query = "SELECT u.*, r.name as role_title 
              FROM users u 
              JOIN roles r ON u.role_id = r.id 
              WHERE (u.username = ? OR u.email = ?)";
    $params = [$identifier, $identifier];
    
    if (!empty($role)) {
        $query .= " AND u.role_name = ?";
        $params[] = $role;
    }
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $user = $stmt->fetch();

    if (!$user) {
        // Also check student register_number or faculty employee_id
        if (empty($role) || $role === 'Student') {
            $sStmt = $db->prepare("SELECT u.*, r.name as role_title FROM users u 
                                   JOIN roles r ON u.role_id = r.id
                                   JOIN students s ON s.user_id = u.id 
                                   WHERE s.register_number = ?");
            $sStmt->execute([$identifier]);
            $user = $sStmt->fetch();
        }
        if (!$user && (empty($role) || $role === 'Faculty')) {
            $fStmt = $db->prepare("SELECT u.*, r.name as role_title FROM users u 
                                   JOIN roles r ON u.role_id = r.id
                                   JOIN faculty f ON f.user_id = u.id 
                                   WHERE f.employee_id = ?");
            $fStmt->execute([$identifier]);
            $user = $fStmt->fetch();
        }
    }

    if ($user && password_verify($password, $user['password_hash'])) {
        if ($user['status'] !== 'active') {
            jsonResponse(false, 'Your account has been deactivated.', [], 403);
        }

        $stuId = 0;
        if ($user['role_name'] === 'Student') {
            $stuIdStmt = $db->prepare("SELECT id FROM students WHERE user_id = ? LIMIT 1");
            $stuIdStmt->execute([(int)$user['id']]);
            $stuId = (int)$stuIdStmt->fetchColumn();
        }

        loginUser($user);
        if ($stuId > 0) {
            $eeRes = StudentEarlyExitService::startLoginSession($stuId, session_id());
            $_SESSION['student_login_session_id'] = $eeRes['login_session_id'];
        }
        $roleName = $user['role_name'];
        $redirectUrl = "/edu/" . strtolower($roleName) . "/dashboard.php";

        jsonResponse(true, 'Login successful.', [
            'user_id'      => (int)$user['id'],
            'username'     => $user['username'],
            'role'         => $roleName,
            'redirect_url' => $redirectUrl,
            'csrf_token'   => $_SESSION['csrf_token'] ?? ''
        ]);
    } else {
        jsonResponse(false, 'Invalid username or password.', [], 401);
    }
} catch (Exception $e) {
    jsonResponse(false, 'Authentication error: ' . $e->getMessage(), [], 500);
}
