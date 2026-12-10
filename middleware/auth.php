<?php
/**
 * EduSync Authentication Middleware
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/role.php';

/**
 * Check if the user is logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get the currently logged-in user array with role-specific details
 */
function getCurrentUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }

    static $currentUser = null;
    if ($currentUser !== null) {
        return $currentUser;
    }

    try {
        $db = getDBConnection();
        $stmt = $db->prepare("SELECT id, username, email, role_name, status, last_login FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            logoutUser();
            return null;
        }

        // Attach profile data
        if ($user['role_name'] === 'Student') {
            $sStmt = $db->prepare("SELECT s.*, d.name as department_name, sec.name as section_name 
                                  FROM students s 
                                  JOIN departments d ON s.department_id = d.id 
                                  JOIN sections sec ON s.section_id = sec.id 
                                  WHERE s.user_id = ?");
            $sStmt->execute([$user['id']]);
            $user['profile'] = $sStmt->fetch() ?: [];
            $user['student_id'] = $user['profile']['id'] ?? null;
        } elseif ($user['role_name'] === 'Faculty') {
            $fStmt = $db->prepare("SELECT f.*, d.name as department_name 
                                  FROM faculty f 
                                  JOIN departments d ON f.department_id = d.id 
                                  WHERE f.user_id = ?");
            $fStmt->execute([$user['id']]);
            $user['profile'] = $fStmt->fetch() ?: [];
            $user['faculty_id'] = $user['profile']['id'] ?? null;
        } else {
            $user['profile'] = ['name' => 'System Administrator'];
        }

        $currentUser = $user;
        return $currentUser;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Require user authentication. Redirects to login or yields 401 JSON.
 */
function requireAuth(): array {
    $user = getCurrentUser();
    if (!$user) {
        $isApi = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) || 
                 (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isApi) {
            jsonResponse(false, 'Unauthorized. Please log in to continue.', [], 401);
        } else {
            $currentUrl = urlencode($_SERVER['REQUEST_URI'] ?? '');
            header("Location: " . APP_BASE_PATH . "/login.php?redirect={$currentUrl}");
            exit;
        }
    }
    return $user;
}

/**
 * Set user session on successful login
 */
function loginUser(array $user): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    session_regenerate_id(true);

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['username']  = $user['username'];
    $_SESSION['role_name'] = $user['role_name'];
    $_SESSION['email']     = $user['email'];
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    // Update last login
    try {
        $db = getDBConnection();
        $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
        logAudit($user['id'], 'USER_LOGIN', 'users', $user['id'], "Logged in as {$user['role_name']}");
    } catch (Exception $e) {
        // Continue
    }
}

/**
 * Log out user safely
 */
function logoutUser(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['user_id'])) {
        logAudit($_SESSION['user_id'], 'USER_LOGOUT', 'users', $_SESSION['user_id'], 'User logged out');
    }
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}
