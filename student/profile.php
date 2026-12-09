<?php
/**
 * EduSync Student Profile & Account Settings
 */
$pageTitle = 'Student Academic Profile';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$userId    = (int)($user['id'] ?? 0);
$db = getDBConnection();

// Fetch complete student record with joined department, section, academic year
$stmt = $db->prepare("SELECT s.*, u.username, u.email as user_email, u.last_login,
                             d.name as department_name, d.code as department_code,
                             sec.name as section_name,
                             ay.year_name,
                             sem.semester_name, sem.semester_number
                      FROM students s
                      JOIN users u ON s.user_id = u.id
                      LEFT JOIN departments d ON s.department_id = d.id
                      LEFT JOIN sections sec ON s.section_id = sec.id
                      LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
                      LEFT JOIN semesters sem ON s.semester_id = sem.id
                      WHERE s.id = ?");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

$message = '';
$messageType = '';

// Handle Password Change or Contact Info Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'change_password') {
        $curPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $cnfPass = $_POST['confirm_password'] ?? '';

        if (strlen($newPass) < 6) {
            $message = 'New password must be at least 6 characters.';
            $messageType = 'danger';
        } elseif ($newPass !== $cnfPass) {
            $message = 'New password and confirmation do not match.';
            $messageType = 'danger';
        } else {
            // Verify current password
            $uStmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
            $uStmt->execute([$userId]);
            $hash = $uStmt->fetchColumn();

            if (!password_verify($curPass, $hash)) {
                $message = 'Incorrect current password.';
                $messageType = 'danger';
            } else {
                $newHash = password_hash($newPass, PASSWORD_BCRYPT);
                $upd = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $upd->execute([$newHash, $userId]);
                logAudit($userId, 'UPDATE_PASSWORD', 'users', $userId, "Student changed account password");
                $message = 'Password changed successfully!';
                $messageType = 'success';
            }
        }
    } elseif ($action === 'update_profile') {
        $mobile = trim($_POST['mobile'] ?? '');
        $email  = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Please provide a valid email address.';
            $messageType = 'danger';
        } else {
            $updStu = $db->prepare("UPDATE students SET mobile = ?, email = ? WHERE id = ?");
            $updStu->execute([$mobile, $email, $studentId]);

            $updUsr = $db->prepare("UPDATE users SET email = ? WHERE id = ?");
            $updUsr->execute([$email, $userId]);

            // Update session profile
            $_SESSION['user']['email'] = $email;
            if (isset($_SESSION['user']['profile'])) {
                $_SESSION['user']['profile']['email'] = $email;
                $_SESSION['user']['profile']['mobile'] = $mobile;
            }

            logAudit($userId, 'UPDATE_PROFILE', 'students', $studentId, "Updated contact information");
            $message = 'Profile contact details updated successfully!';
            $messageType = 'success';

            // Refresh student record
            $stmt->execute([$studentId]);
            $student = $stmt->fetch();
        }
    }
}
?>

<div class="row g-4">
    <!-- Left Column: Profile Card & Quick Stats -->
    <div class="col-12 col-md-4">
        <div class="card card-custom p-4 text-center mb-4">
            <div class="avatar-circle mx-auto mb-3" style="width: 80px; height: 80px; font-size: 2.2rem;">
                <?= strtoupper(substr($student['name'] ?? 'S', 0, 1)) ?>
            </div>
            <h4 class="fw-bold text-dark mb-1"><?= htmlspecialchars($student['name'] ?? 'Student') ?></h4>
            <span class="badge badge-custom badge-primary mx-auto mb-3">Student</span>

            <div class="bg-light p-3 rounded text-start small mb-3">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Register No:</span>
                    <strong class="font-mono text-dark"><?= htmlspecialchars($student['register_number'] ?? '') ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Department:</span>
                    <span class="fw-semibold text-dark"><?= htmlspecialchars($student['department_code'] ?? '') ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Section:</span>
                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($student['section_name'] ?? '') ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Semester:</span>
                    <span class="text-dark">Semester <?= htmlspecialchars($student['semester_number'] ?? '') ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Academic Year:</span>
                    <span class="text-dark"><?= htmlspecialchars($student['year_name'] ?? '') ?></span>
                </div>
            </div>

            <div class="text-muted x-small">
                Last Login: <?= $student['last_login'] ? date('M d, Y h:i A', strtotime($student['last_login'])) : 'Today' ?>
            </div>
        </div>

        <div class="card card-custom p-3">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-shield-check text-primary me-2"></i>Account Security</h6>
            <div class="small text-muted mb-2">
                Your account is protected with Bcrypt cryptographic password hashing and role-based access control.
            </div>
            <div class="d-flex align-items-center gap-2 small text-success">
                <i class="bi bi-check-circle-fill"></i>
                <span>Active Student Account</span>
            </div>
        </div>
    </div>

    <!-- Right Column: Edit Forms -->
    <div class="col-12 col-md-8">
        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4" role="alert">
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Contact Information Form -->
        <div class="card card-custom p-4 mb-4">
            <h5 class="fw-bold text-dark mb-4"><i class="bi bi-person-lines-fill text-primary me-2"></i>Contact Details</h5>

            <form method="POST">
                <input type="hidden" name="action" value="update_profile">

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold text-dark">Full Name</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($student['name'] ?? '') ?>" disabled>
                        <small class="text-muted">Contact Academic Office to modify official name.</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold text-dark">Register Number</label>
                        <input type="text" class="form-control font-mono" value="<?= htmlspecialchars($student['register_number'] ?? '') ?>" disabled>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold text-dark">Email Address</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($student['email'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold text-dark">Mobile Number</label>
                        <input type="tel" name="mobile" class="form-control font-mono" value="<?= htmlspecialchars($student['mobile'] ?? '') ?>" placeholder="+91 9876543210">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary px-4 fw-semibold">
                    <i class="bi bi-check-lg me-1"></i>Save Contact Changes
                </button>
            </form>
        </div>

        <!-- Change Password Form -->
        <div class="card card-custom p-4 mb-4">
            <h5 class="fw-bold text-dark mb-4"><i class="bi bi-key-fill text-primary me-2"></i>Change Password</h5>

            <form method="POST">
                <input type="hidden" name="action" value="change_password">

                <div class="mb-3">
                    <label class="form-label fw-semibold text-dark">Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold text-dark">New Password</label>
                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                        <small class="text-muted">Minimum 6 characters.</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold text-dark">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-outline-primary px-4 fw-semibold">
                    <i class="bi bi-shield-lock me-1"></i>Update Password
                </button>
            </form>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
