<?php
/**
 * EduSync Student Self-Registration Page
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/auth.php';

if (isLoggedIn()) {
    header("Location: " . APP_BASE_PATH . "/student/dashboard.php");
    exit;
}

$db = getDBConnection();

// Fetch active departments, sections, semesters
$departments = $db->query("SELECT * FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$sections    = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
$semesters   = $db->query("SELECT * FROM semesters ORDER BY semester_number")->fetchAll();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $regNo     = strtoupper(trim($_POST['register_number'] ?? ''));
    $name      = trim($_POST['name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $mobile    = trim($_POST['mobile'] ?? '');
    $deptId    = (int)($_POST['department_id'] ?? 0);
    $sectionId = (int)($_POST['section_id'] ?? 0);
    $semId     = (int)($_POST['semester_id'] ?? 1);
    $password  = $_POST['password'] ?? '';

    if (empty($regNo) || empty($name) || empty($email) || empty($password) || !$deptId || !$sectionId) {
        $error = 'Please fill all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please provide a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } else {
        try {
            // Check if register number or email already exists
            $checkStmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $checkStmt->execute([$regNo, $email]);
            if ($checkStmt->fetch()) {
                $error = 'Register number or email is already registered. Please sign in instead.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                
                // 1. Create User
                $uStmt = $db->prepare("INSERT INTO users (username, email, password_hash, role_id, role_name, status) VALUES (?, ?, ?, 3, 'Student', 'active')");
                $uStmt->execute([$regNo, $email, $passwordHash]);
                $userId = (int)$db->lastInsertId();

                // 2. Create Student
                $sStmt = $db->prepare("INSERT INTO students (user_id, register_number, name, email, mobile, department_id, section_id, academic_year_id, semester_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, 2, ?, 'active')");
                $sStmt->execute([$userId, $regNo, $name, $email, $mobile, $deptId, $sectionId, $semId]);
                $studentId = (int)$db->lastInsertId();

                // Create welcome notification
                $notifStmt = $db->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, 'Welcome to EduSync', 'Your account has been registered. You can now access your timetable and scan attendance.', 'general', '/student/dashboard.php')");
                $notifStmt->execute([$userId]);

                logAudit($userId, 'STUDENT_REGISTER', 'students', $studentId, "Student registered with register number $regNo");

                $success = 'Account created successfully! You can now sign in.';
            }
        } catch (Exception $e) {
            $error = 'Registration failed: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Student Registration - EduSync Platform';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/responsive.css">
    
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 60%, #312e81 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }
        .reg-card {
            background: #ffffff;
            border-radius: var(--radius-xl);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4);
            width: 100%;
            max-width: 600px;
            overflow: hidden;
        }
        @media (max-width: 575.98px) {
            body { padding: 0.75rem; }
            .reg-card { padding: 1.25rem !important; border-radius: 16px; }
        }
    </style>
</head>
<body>

<div class="reg-card p-4 p-md-5">
    <div class="text-center mb-4">
        <a href="<?= APP_BASE_PATH ?>/" class="d-inline-flex align-items-center gap-2 mb-2 text-decoration-none">
            <div class="brand-icon" style="width:40px; height:40px; font-size:1.2rem;">
                <i class="bi bi-mortarboard-fill"></i>
            </div>
            <span class="fs-4 fw-bold text-dark">EduSync</span>
        </a>
        <h4 class="fw-bold text-dark">Student Registration</h4>
        <p class="text-muted small">Enroll into the integrated smart academic portal</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger py-2 px-3 small d-flex align-items-center gap-2 mb-3">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success py-3 px-3 text-center mb-4">
            <i class="bi bi-check-circle-fill fs-3 text-success d-block mb-1"></i>
            <h5 class="fw-bold text-success mb-1">Registration Successful!</h5>
            <p class="small text-muted mb-3"><?= htmlspecialchars($success) ?></p>
            <a href="<?= APP_BASE_PATH ?>/login.php?role=Student" class="btn btn-success btn-sm px-4">Sign In Now</a>
        </div>
    <?php else: ?>

    <form method="POST" action="register.php">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-bold text-secondary">Register Number *</label>
                <input type="text" name="register_number" class="form-control" placeholder="e.g. REG2026105" required>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold text-secondary">Full Name *</label>
                <input type="text" name="name" class="form-control" placeholder="e.g. Jordan Lee" required>
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-bold text-secondary">Email Address *</label>
                <input type="email" name="email" class="form-control" placeholder="jordan@edusync.edu" required>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold text-secondary">Mobile Number</label>
                <input type="tel" name="mobile" class="form-control" placeholder="+1-555-0199">
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-bold text-secondary">Department *</label>
                <select name="department_id" class="form-select" required>
                    <option value="">Select Department</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= $dept['id'] ?>"><?= htmlspecialchars($dept['name']) ?> (<?= htmlspecialchars($dept['code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold text-secondary">Section *</label>
                <select name="section_id" class="form-select" required>
                    <option value="">Section</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?= $sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold text-secondary">Semester *</label>
                <select name="semester_id" class="form-select" required>
                    <?php foreach ($semesters as $sem): ?>
                        <option value="<?= $sem['id'] ?>" <?= ($sem['semester_number'] == 5) ? 'selected' : '' ?>>Sem <?= $sem['semester_number'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label small fw-bold text-secondary">Password *</label>
                <input type="password" name="password" class="form-control" placeholder="Minimum 6 characters" required minlength="6">
            </div>

            <div class="col-12 mt-4">
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="bi bi-person-check-fill me-1"></i>Complete Registration
                </button>
            </div>
        </div>
    </form>

    <div class="text-center mt-4 small text-muted">
        Already registered? <a href="<?= APP_BASE_PATH ?>/login.php" class="text-primary fw-semibold">Sign in here</a>
    </div>

    <?php endif; ?>
</div>

</body>
</html>
