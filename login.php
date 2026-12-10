<?php
/**
 * EduSync Unified Secure Login Page
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/auth.php';
require_once __DIR__ . '/services/StudentEarlyExitService.php';

// Redirect if already logged in
if (isLoggedIn()) {
    $user = getCurrentUser();
    if ($user) {
        $role = strtolower($user['role_name'] ?? 'student');
        header("Location: " . APP_BASE_PATH . "/{$role}/dashboard.php");
        exit;
    }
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
                    $stuId = 0;
                    if ($user['role_name'] === 'Student') {
                        $stuStmt = $db->prepare("SELECT id FROM students WHERE user_id = ? LIMIT 1");
                        $stuStmt->execute([(int)$user['id']]);
                        $stuId = (int)$stuStmt->fetchColumn();
                    }
                    loginUser($user);
                    if ($stuId > 0) {
                        $eeRes = StudentEarlyExitService::startLoginSession($stuId, session_id());
                        $_SESSION['student_login_session_id'] = $eeRes['login_session_id'];
                    }
                    $targetPath = strtolower($user['role_name']);
                    header("Location: " . APP_BASE_PATH . "/{$targetPath}/dashboard.php");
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

$lockedState = null;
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

<?php if ($lockedState):
    $lStu = $lockedState['student'] ?? [];
    $lLock = $lockedState['lock'] ?? [];
    $lMentor = $lockedState['mentor'] ?? null;
    $lReq = $lockedState['latest_request'] ?? null;
    $lMsgs = $lockedState['messages'] ?? [];
    $lPin = $lockedState['active_pin_info'] ?? null;
    $reqStatus = $lReq['request_status'] ?? 'NOT_REQUESTED';
?>
<div class="login-card" style="max-width: 560px;">
    <div class="login-header pb-2">
        <div class="d-inline-flex align-items-center justify-content-center bg-danger-subtle text-danger rounded-circle mb-3" style="width: 64px; height: 64px;">
            <i class="bi bi-shield-lock-fill fs-2"></i>
        </div>
        <h4 class="fw-bold text-dark mb-1">Account Locked – Mentor Approval Required</h4>
        <p class="text-muted small mb-0">You logged out before completing <?= (int)($lockedState['policy']['min_login_minutes'] ?? 15) ?> minutes of your login session.</p>
    </div>

    <div class="login-body pt-2">
        <div id="lockAlertBox" class="mb-3"></div>

        <div class="bg-light border rounded-3 p-3 mb-3 small">
            <div class="row g-2">
                <div class="col-6"><span class="text-muted d-block">Student</span><strong><?= htmlspecialchars($lStu['name'] ?? '') ?> (<?= htmlspecialchars($lStu['register_number'] ?? '') ?>)</strong></div>
                <div class="col-6"><span class="text-muted d-block">Lock Status</span><span class="badge bg-danger"><?= htmlspecialchars($lLock['lock_status'] ?? 'LOCKED_PENDING_MENTOR_PIN') ?></span></div>
                <div class="col-6"><span class="text-muted d-block">Previous Login Time</span><strong class="font-mono"><?= !empty($lLock['last_login_at']) ? date('d M, h:i A', strtotime($lLock['last_login_at'])) : '—' ?></strong></div>
                <div class="col-6"><span class="text-muted d-block">Early Logout Time</span><strong class="font-mono"><?= !empty($lLock['early_logout_at']) ? date('d M, h:i A', strtotime($lLock['early_logout_at'])) : '—' ?></strong></div>
                <div class="col-6"><span class="text-muted d-block">Assigned Mentor</span><strong><?= htmlspecialchars($lMentor['mentor_name'] ?? 'Not Assigned (Contact HOD)') ?></strong></div>
                <div class="col-6"><span class="text-muted d-block">Unlock Request Status</span><span id="lockReqStatusBadge" class="badge bg-warning text-dark"><?= htmlspecialchars($reqStatus) ?></span></div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-primary btn-sm flex-fill fw-semibold" onclick="toggleLockSection('requestPinBox')">
                <i class="bi bi-send-fill me-1"></i>Request Unlock PIN
            </button>
            <button type="button" class="btn btn-success btn-sm flex-fill fw-semibold" onclick="toggleLockSection('enterPinBox')">
                <i class="bi bi-key-fill me-1"></i>Enter 4-Digit PIN
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold" onclick="refreshLockStatus()">
                <i class="bi bi-arrow-clockwise me-1"></i>Check Request Status
            </button>
        </div>

        <!-- Request Unlock PIN Composer -->
        <div id="requestPinBox" class="border rounded-3 p-3 mb-3 bg-white <?= $lReq ? 'd-none' : '' ?>">
            <label class="form-label small fw-bold text-dark">Message to Assigned Mentor</label>
            <textarea id="unlockRequestMessage" class="form-control form-control-sm mb-2" rows="3"><?= htmlspecialchars(StudentLoginLockService::DEFAULT_REQUEST_MESSAGE) ?></textarea>
            <button type="button" id="btnSendUnlockReq" class="btn btn-primary btn-sm w-100 fw-semibold" onclick="submitUnlockRequest()">
                <i class="bi bi-send me-1"></i>Send Unlock PIN Request to Mentor
            </button>
        </div>

        <!-- Enter 4-Digit Mentor Unlock PIN -->
        <div id="enterPinBox" class="border rounded-3 p-3 mb-3 bg-white <?= ($lReq && in_array($reqStatus, ['PIN_SENT', 'PIN_GENERATED'], true)) ? '' : 'd-none' ?>">
            <h6 class="fw-bold text-dark mb-1">Enter Mentor Unlock PIN</h6>
            <p class="text-muted small mb-2">Enter the 4-digit PIN sent by your assigned mentor.</p>
            <div class="input-group mb-2">
                <input type="text" id="mentorUnlockPinInput" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" class="form-control form-control-lg text-center font-mono fw-bold" placeholder="••••" style="letter-spacing: 0.4em;">
                <button type="button" id="btnVerifyUnlockPin" class="btn btn-success fw-bold px-4" onclick="verifyUnlockPin()">Verify PIN</button>
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="submitUnlockRequest()">Request New PIN</button>
        </div>

        <!-- Private Mentor Conversation (Shows Mentor's 4-Digit PIN Message Privately) -->
        <div id="mentorMessagesBox" class="border rounded-3 p-3 mb-3 bg-light <?= empty($lMsgs) ? 'd-none' : '' ?>">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <strong class="small text-dark"><i class="bi bi-chat-dots-fill text-primary me-1"></i>Private Mentor Messages</strong>
                <span class="badge bg-info-subtle text-info-emphasis" id="pinExpiryInfo">
                    <?= ($lPin && $lPin['pin_status'] === 'ACTIVE') ? 'PIN Expires: ' . date('h:i A', strtotime($lPin['expires_at'])) : '' ?>
                </span>
            </div>
            <div id="mentorMessagesList" class="d-flex flex-column gap-2" style="max-height: 180px; overflow-y: auto;">
                <?php foreach ($lMsgs as $m): ?>
                    <div class="p-2 rounded border bg-white small <?= $m['is_pin_delivery'] ? 'border-success bg-success-subtle' : '' ?>">
                        <div class="d-flex justify-content-between text-muted" style="font-size: 0.72rem;">
                            <strong><?= htmlspecialchars($m['sender_role']) ?></strong>
                            <span><?= date('h:i A', strtotime($m['created_at'])) ?></span>
                        </div>
                        <div class="mt-1" style="white-space: pre-line;"><?= htmlspecialchars($m['message_text']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="text-center small text-muted pt-2 border-top">
            <a href="<?= APP_BASE_PATH ?>/login.php?switch=1" onclick="fetch('/api/auth/logout.php').then(()=>location.href='<?= APP_BASE_PATH ?>/login.php');return false;" class="text-decoration-none">Use another account</a>
        </div>
    </div>
</div>

<script>
function toggleLockSection(id) {
    ['requestPinBox', 'enterPinBox'].forEach(boxId => {
        const box = document.getElementById(boxId);
        if (!box) return;
        if (boxId === id) {
            box.classList.remove('d-none');
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } else {
            box.classList.add('d-none');
        }
    });
    if (id === 'enterPinBox') {
        document.getElementById('mentorUnlockPinInput')?.focus();
    } else if (id === 'requestPinBox') {
        document.getElementById('unlockRequestMessage')?.focus();
    }
}
function showLockAlert(msg, type = 'info') {
    document.getElementById('lockAlertBox').innerHTML = `<div class="alert alert-${type} py-2 px-3 small mb-0">${msg}</div>`;
}
async function submitUnlockRequest() {
    const msg = document.getElementById('unlockRequestMessage')?.value || '';
    const res = await fetch('/api/auth/login-lock.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'request_pin', message: msg })
    }).then(r => r.json());
    if (res.success) {
        showLockAlert(res.message, 'success');
        refreshLockStatus();
    } else {
        showLockAlert(res.message || 'Could not submit request.', 'danger');
    }
}
async function refreshLockStatus() {
    const res = await fetch('/api/auth/login-lock.php?action=status').then(r => r.json());
    if (!res.success || !res.data) return;
    const d = res.data;
    if (!d.is_locked) {
        location.href = (window.APP_BASE || '') + '/login.php';
        return;
    }
    if (d.latest_request) {
        document.getElementById('lockReqStatusBadge').textContent = d.latest_request.request_status;
    }
    const msgs = d.messages || [];
    const msgBox = document.getElementById('mentorMessagesBox');
    const list = document.getElementById('mentorMessagesList');
    if (msgs.length > 0 && msgBox && list) {
        msgBox.classList.remove('d-none');
        list.innerHTML = msgs.map(m => `
            <div class="p-2 rounded border bg-white small ${m.is_pin_delivery == 1 ? 'border-success bg-success-subtle' : ''}">
                <div class="d-flex justify-content-between text-muted" style="font-size:0.72rem;">
                    <strong>${m.sender_role}</strong><span>${m.created_at}</span>
                </div>
                <div class="mt-1" style="white-space: pre-line;">${m.message_text.replace(/</g,'&lt;')}</div>
            </div>
        `).join('');
    }
    if (d.active_pin_info && d.active_pin_info.pin_status === 'ACTIVE') {
        document.getElementById('pinExpiryInfo').textContent = 'PIN Expires: ' + d.active_pin_info.expires_at;
        document.getElementById('enterPinBox').classList.remove('d-none');
    }
}
async function verifyUnlockPin() {
    const pin = (document.getElementById('mentorUnlockPinInput')?.value || '').trim();
    const res = await fetch('/api/auth/login-lock.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'verify_pin', pin: pin })
    }).then(r => r.json());
    if (res.success) {
        showLockAlert('Account unlocked! Redirecting to normal login...', 'success');
        setTimeout(() => { location.href = (window.APP_BASE || '') + '/login.php'; }, 900);
    } else {
        showLockAlert(res.message || 'Invalid PIN.', 'danger');
    }
}
</script>
<?php else: ?>
<div class="login-card">
    <div class="login-header">
        <a href="<?= APP_BASE_PATH ?>/" class="d-inline-flex align-items-center gap-2 mb-3 text-decoration-none">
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
            New student? <a href="<?= APP_BASE_PATH ?>/register.php" class="fw-semibold text-primary">Create an account</a>
        </div>
    </div>
</div>
<?php endif; ?>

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
