<?php
/**
 * EduSync Role Authorization Middleware
 */

require_once __DIR__ . '/auth.php';

/**
 * Enforce a specific role
 */
function requireRole(string $expectedRole): array {
    $user = requireAuth();

    if (strcasecmp($user['role_name'], $expectedRole) !== 0) {
        $isApi = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) || 
                 (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isApi) {
            jsonResponse(false, "Forbidden. This resource requires {$expectedRole} privileges.", [], 403);
        } else {
            // Redirect to appropriate dashboard based on their real role
            $rolePath = strtolower($user['role_name']);
            $redirectUrl = "/edu/{$rolePath}/dashboard.php?error=unauthorized_access";
            if (headers_sent()) {
                echo "<script>window.location.replace('{$redirectUrl}');</script>";
                exit;
            }
            header("Location: {$redirectUrl}");
            exit;
        }
    }

    return $user;
}

/**
 * Enforce any of the allowed roles
 */
function requireAnyRole(array $allowedRoles): array {
    $user = requireAuth();

    $matched = false;
    foreach ($allowedRoles as $role) {
        if (strcasecmp($user['role_name'], $role) === 0) {
            $matched = true;
            break;
        }
    }

    if (!$matched) {
        $isApi = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false);
        if ($isApi) {
            jsonResponse(false, 'Forbidden. Insufficient permissions.', [], 403);
        } else {
            $rolePath = strtolower($user['role_name']);
            $redirectUrl = "/edu/{$rolePath}/dashboard.php?error=unauthorized_access";
            if (headers_sent()) {
                echo "<script>window.location.replace('{$redirectUrl}');</script>";
                exit;
            }
            header("Location: {$redirectUrl}");
            exit;
        }
    }

    return $user;
}

/**
 * Check if the user has permission to add/edit/delete/manage timetables
 * Rule:
 * - Admin: YES
 * - Faculty/Staff: NO by default, unless explicitly granted permission (can_manage_timetable = 1)
 * - Student: NO (never)
 */
function canManageTimetable(array $user): bool {
    if (strcasecmp($user['role_name'], 'Admin') === 0) {
        return true;
    }
    if (strcasecmp($user['role_name'], 'Faculty') === 0) {
        return !empty($user['profile']['can_manage_timetable']) || !empty($_SESSION['can_manage_timetable']);
    }
    return false;
}

/**
 * Enforce timetable management authorization
 */
function requireTimetableManagePermission(): array {
    $user = requireAuth();
    if (!canManageTimetable($user)) {
        $isApi = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) || 
                 (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        if ($isApi) {
            jsonResponse(false, 'Forbidden. Timetable management requires Admin or authorized staff privileges.', [], 403);
        } else {
            $rolePath = strtolower($user['role_name']);
            header("Location: /edu/{$rolePath}/timetable.php?error=unauthorized_management");
            exit;
        }
    }
    return $user;
}
