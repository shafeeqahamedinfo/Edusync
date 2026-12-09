<?php
/**
 * EduSync Unified Secure Login Page
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    $user = getCurrentUser();
    $role = strtolower($user['role_name'] ?? 'student');
    header("Location: /edu/{$role}/dashboard.php");
    exit;
}

$errorMessage = '';
$selectedRole = $_GET['role'] ?? 'Student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';
    $role       = trim($_POST['role'] ?? 'Student');

    if (empty($identifier) || empty($password)) {
        $errorMessage = 'Please enter your username/register number and password.';
    } else {
        try {
            $db = getDBConnection();
            
            // Search by username or email or register_number/employee_id
            $query = "SELECT u.*, r.name as role_title 
                      FROM users u 
                      JOIN roles r ON u.role_id = r.id 
                      WHERE (u.username = ? OR u.email = ?) AND u.role_name = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$identifier, $identifier, $role]);
            $user = $stmt->fetch();

            if (!$user) {
                // Also check if student register_number or faculty employee_id matches
                if ($role === 'Student') {
                    $sQuery = "SELECT u.* FROM users u 
                               JOIN students s ON s.user_id = u.id 
                               WHERE s.register_number = ? AND u.role_name = 'Student'";
                    $sStmt = $db->prepare($sQuery);
                    $sStmt->execute([$identifier]);
                    $user = $sStmt->fetch();
                } elseif ($role === 'Faculty') {
                    $fQuery = "SELECT u.* FROM users u 
                               JOIN faculty f ON f.user_id = u.id 
                               WHERE f.employee_id = ? AND u.role_name = 'Faculty'";
                    $fStmt = $db->prepare($fQuery);
                    $fStmt->execute([$identifier]);
                    $user = $fStmt->fetch();
                }
            }

            if ($user && password_verify($password, $user['password_hash'])) {
                if ($user['status'] !== 'active') {
                    $errorMessage = 'Your account has been deactivated. Please contact administrator.';
                } else {
                    loginUser($user);
                    $targetPath = strtolower($user['role_name']);
                    header("Location: /edu/{$targetPath}/dashboard.php");
                    exit;
                }
            } else {
                $errorMessage = 'Invalid credentials or role mismatch. Please check your details.';
            }
        } catch (Exception $e) {
            $errorMessage = 'Authentication service error: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Sign In - EduSync Platform';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
    
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 60%, #312e81 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .login-card {
            background: #ffffff;
            border-radius: var(--radius-xl);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4);
            width: 100%;
            max-width: 480px;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .login-header {
            background: #ffffff;
            padding: 2.5rem 2.5rem 1.5rem;
            text-align: center;
        }
        .login-body {
            padding: 0 2.5rem 2.5rem;
        }
        .role-btn-group .btn {
            border-radius: var(--radius-sm);
            font-weight: 600;
            font-size: 0.88rem;
            padding: 0.5rem 0.75rem;
        }
        .demo-chip {
            cursor: pointer;
            padding: 6px 12px;
            border-radius: 6px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            font-size: 0.78rem;
            font-weight: 600;
            transition: all 0.2s;
        }
        @media (max-width: 575.98px) {
            body { padding: 0.75rem; }
            .login-header { padding: 1.5rem 1.25rem 1rem; }
            .login-body { padding: 0 1.25rem 1.5rem; }
            .role-btn-group { flex-wrap: wrap; }
        }
        .demo-chip:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <a href="/edu/" class="d-inline-flex align-items-center gap-2 mb-3 text-decoration-none">
            <div class="brand-icon" style="width:44px; height:44px; font-size:1.3rem;">
                <i class="bi bi-mortarboard-fill"></i>
            </div>
            <span class="fs-3 fw-bold text-dark">EduSync</span>
        </a>
        <h4 class="fw-bold text-dark mb-1">Welcome Back</h4>
        <p class="text-muted small mb-0">Sign in to your EduSync academic portal</p>
    </div>

    <div class="login-body">
        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-danger py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span><?= htmlspecialchars($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['logged_out'])): ?>
            <div class="alert alert-success py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                <i class="bi bi-check-circle-fill"></i>
                <span>You have been safely signed out.</span>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" id="loginForm">
            <!-- Role Selection -->
            <label class="form-label small fw-bold text-secondary mb-1">Select Role</label>
            <div class="btn-group w-100 mb-3 role-btn-group" role="group">
                <input type="radio" class="btn-check" name="role" id="roleStudent" value="Student" <?= ($selectedRole === 'Student') ? 'checked' : '' ?>>
                <label class="btn btn-outline-primary" for="roleStudent"><i class="bi bi-mortarboard me-1"></i>Student</label>

                <input type="radio" class="btn-check" name="role" id="roleFaculty" value="Faculty" <?= ($selectedRole === 'Faculty') ? 'checked' : '' ?>>
                <label class="btn btn-outline-primary" for="roleFaculty"><i class="bi bi-person-video3 me-1"></i>Faculty</label>

                <input type="radio" class="btn-check" name="role" id="roleAdmin" value="Admin" <?= ($selectedRole === 'Admin') ? 'checked' : '' ?>>
                <label class="btn btn-outline-primary" for="roleAdmin"><i class="bi bi-shield-lock me-1"></i>Admin</label>
            </div>

            <!-- Identifier (Username / Reg No / Emp ID) -->
            <div class="mb-3">
                <label class="form-label small fw-bold text-secondary" id="identifierLabel">Username or Register Number</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-person"></i></span>
                    <input type="text" name="identifier" id="identifierInput" class="form-control border-start-0 ps-0" placeholder="e.g. REG2026001 or student" required autofocus>
                </div>
            </div>

            <!-- Password -->
            <div class="mb-3">
                <div class="d-flex justify-content-between">
                    <label class="form-label small fw-bold text-secondary">Password</label>
                    <a href="#" onclick="alert('Please contact your department administrator to reset credentials.'); return false;" class="small text-muted text-decoration-none">Forgot password?</a>
                </div>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-lock"></i></span>
                    <input type="password" name="password" id="passwordInput" class="form-control border-start-0 ps-0" placeholder="••••••••" required>
                    <button class="btn btn-light border border-start-0 text-muted" type="button" onclick="togglePass()"><i class="bi bi-eye" id="eyeIcon"></i></button>
                </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-2">
                <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
            </button>
        </form>

        <!-- Fast Demo Credentials Buttons -->
        <div class="mt-4 pt-3 border-top">
            <div class="small fw-bold text-muted text-uppercase mb-2 text-center" style="font-size:0.7rem; letter-spacing:0.05em;">Quick Demo Credentials</div>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <button type="button" class="demo-chip text-success" onclick="fillDemo('Student', 'student', 'student123')">
                    <i class="bi bi-person-fill me-1"></i>Student
                </button>
                <button type="button" class="demo-chip text-primary" onclick="fillDemo('Faculty', 'faculty', 'faculty123')">
                    <i class="bi bi-person-video3 me-1"></i>Faculty
                </button>
                <button type="button" class="demo-chip text-danger" onclick="fillDemo('Admin', 'admin', 'admin123')">
                    <i class="bi bi-shield-fill me-1"></i>Admin
                </button>
            </div>
        </div>

        <div class="mt-4 text-center small text-muted">
            New student? <a href="/edu/register.php" class="fw-semibold text-primary">Create an account</a>
        </div>
    </div>
</div>

<script>
function togglePass() {
    const input = document.getElementById('passwordInput');
    const eye = document.getElementById('eyeIcon');
    if (input.type === 'password') {
        input.type = 'text';
        eye.className = 'bi bi-eye-slash';
    } else {
        input.type = 'password';
        eye.className = 'bi bi-eye';
    }
}

function fillDemo(role, username, pass) {
    if (role === 'Student') document.getElementById('roleStudent').checked = true;
    else if (role === 'Faculty') document.getElementById('roleFaculty').checked = true;
    else if (role === 'Admin') document.getElementById('roleAdmin').checked = true;

    document.getElementById('identifierInput').value = username;
    document.getElementById('passwordInput').value = pass;
    document.getElementById('loginForm').submit();
}

// Adjust label dynamically
document.querySelectorAll('input[name="role"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const lbl = document.getElementById('identifierLabel');
        const inp = document.getElementById('identifierInput');
        if (this.value === 'Student') {
            lbl.textContent = 'Username or Register Number';
            inp.placeholder = 'e.g. REG2026001 or student';
        } else if (this.value === 'Faculty') {
            lbl.textContent = 'Username or Employee ID';
            inp.placeholder = 'e.g. EMP101 or faculty';
        } else {
            lbl.textContent = 'Admin Username or Email';
            inp.placeholder = 'e.g. admin';
        }
    });
});
</script>

</body>
</html>
