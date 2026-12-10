<?php
/**
 * EduSync Faculty Profile & Desk
 */
$pageTitle = 'Faculty Profile & Desk';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');

$facultyId = (int)($user['faculty_id'] ?? 0);
$userId    = (int)($user['id'] ?? 0);
$db = getDBConnection();

$stmt = $db->prepare("
    SELECT f.*, u.username, u.email AS user_email, u.last_login,
           d.name AS department_name, d.code AS department_code
    FROM faculty f
    JOIN users u ON f.user_id = u.id
    LEFT JOIN departments d ON f.department_id = d.id
    WHERE f.id = ?
");
$stmt->execute([$facultyId]);
$faculty = $stmt->fetch(PDO::FETCH_ASSOC);

// Assigned subjects
$subStmt = $db->prepare("
    SELECT s.subject_code, s.subject_name, sec.name AS section_name
    FROM faculty_subjects fs
    JOIN subjects s ON fs.subject_id = s.id
    JOIN sections sec ON fs.section_id = sec.id
    WHERE fs.faculty_id = ?
    ORDER BY s.subject_code ASC
");
$subStmt->execute([$facultyId]);
$assignedSubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);

// Assigned mentee count
$menteeStmt = $db->prepare("SELECT COUNT(*) FROM mentor_assignments WHERE mentor_id = ? AND assignment_status = 'active'");
$menteeStmt->execute([$facultyId]);
$menteeCount = (int)$menteeStmt->fetchColumn();

$message = '';
$messageType = '';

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
            $uStmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
            $uStmt->execute([$userId]);
            $hash = $uStmt->fetchColumn();

            if (!password_verify($curPass, $hash)) {
                $message = 'Incorrect current password.';
                $messageType = 'danger';
            } else {
                $newHash = password_hash($newPass, PASSWORD_BCRYPT);
                $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, $userId]);
                logAudit($userId, 'UPDATE_PASSWORD', 'users', $userId, "Faculty changed account password");
                $message = 'Account password updated successfully.';
                $messageType = 'success';
            }
        }
    } elseif ($action === 'update_contact') {
        $mobile = trim((string)($_POST['mobile'] ?? ''));
        $db->prepare("UPDATE faculty SET mobile = ? WHERE id = ?")->execute([$mobile, $facultyId]);
        $faculty['mobile'] = $mobile;
        $message = 'Contact number updated.';
        $messageType = 'success';
    }
}
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-4">
    <div>
        <h2 class="fw-bold text-dark mb-1"><i class="bi bi-person-workspace text-primary me-2"></i>Faculty Profile &amp; Desk</h2>
        <p class="text-muted small mb-0">View your academic profile, assigned courses, mentoring load, and account security.</p>
    </div>
    <a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
    </a>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?> border-0 shadow-sm mb-4"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card card-custom p-4 border-0 shadow-sm h-100">
            <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
                <div class="avatar-circle" style="width:60px;height:60px;font-size:1.5rem;">
                    <?= strtoupper(substr($faculty['name'] ?? 'F', 0, 1)) ?>
                </div>
                <div>
                    <h5 class="fw-bold text-dark mb-0"><?= htmlspecialchars($faculty['name'] ?? '') ?></h5>
                    <div class="text-muted small"><?= htmlspecialchars($faculty['designation'] ?? 'Faculty Member') ?></div>
                    <span class="badge bg-primary-subtle text-primary mt-1 font-mono"><?= htmlspecialchars($faculty['employee_id'] ?? '') ?></span>
                </div>
            </div>

            <div class="small d-flex flex-column gap-2 mb-4">
                <div class="d-flex justify-content-between"><span class="text-muted">Department</span><strong><?= htmlspecialchars($faculty['department_name'] ?? '—') ?> (<?= htmlspecialchars($faculty['department_code'] ?? '') ?>)</strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Username</span><strong class="font-mono"><?= htmlspecialchars($faculty['username'] ?? '') ?></strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Email</span><strong><?= htmlspecialchars($faculty['email'] ?: $faculty['user_email'] ?? '') ?></strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Mobile</span><strong><?= htmlspecialchars($faculty['mobile'] ?: 'Not set') ?></strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Active Mentees</span><strong class="text-success"><?= $menteeCount ?></strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Last Login</span><span class="font-mono"><?= !empty($faculty['last_login']) ? date('d M Y, h:i A', strtotime($faculty['last_login'])) : '—' ?></span></div>
            </div>

            <form method="POST" class="border-top pt-3">
                <input type="hidden" name="action" value="update_contact">
                <label class="form-label small fw-bold">Update Mobile Number</label>
                <div class="input-group input-group-sm">
                    <input type="text" name="mobile" class="form-control" value="<?= htmlspecialchars($faculty['mobile'] ?? '') ?>" placeholder="Enter mobile number">
                    <button type="submit" class="btn btn-outline-primary">Save</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card card-custom p-4 border-0 shadow-sm mb-4">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-book-half text-primary me-2"></i>Assigned Courses &amp; Sections</h6>
            <?php if (empty($assignedSubjects)): ?>
                <p class="small text-muted mb-0">No courses assigned yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light"><tr><th>Code</th><th>Subject</th><th>Section</th></tr></thead>
                        <tbody>
                            <?php foreach ($assignedSubjects as $sub): ?>
                                <tr>
                                    <td class="font-mono fw-semibold"><?= htmlspecialchars($sub['subject_code']) ?></td>
                                    <td><?= htmlspecialchars($sub['subject_name']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($sub['section_name']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card card-custom p-4 border-0 shadow-sm">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-shield-lock text-warning me-2"></i>Change Account Password</h6>
            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Current Password</label>
                        <input type="password" name="current_password" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">New Password</label>
                        <input type="password" name="new_password" class="form-control form-control-sm" minlength="6" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Confirm Password</label>
                        <input type="password" name="confirm_password" class="form-control form-control-sm" minlength="6" required>
                    </div>
                </div>
                <div class="mt-3 text-end">
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
