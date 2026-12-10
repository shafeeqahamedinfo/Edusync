<?php
/**
 * EduSync Student Live Interactive Classroom Viewer
 * Integrated with Fullscreen Lock, Browser Activity Monitoring, Three-Strike Enforcement,
 * Session Restoration, Real-time Slide Sync, Digital Whiteboard, Live Polls, Doubts & Chat.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/role.php';
require_once __DIR__ . '/../services/ClassroomMonitorService.php';

$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);
$sessionId = (int)($_GET['session_id'] ?? 0);
$db = getDBConnection();

if ($sessionId > 0) {
    try {
        $preStatus = ClassroomMonitorService::getStudentRequestStatus($sessionId, (int)$user['id']);
        $prePartStatus = $preStatus['participation_status'] ?? 'NOT_JOINED';
        $canAutoActivate = !empty($preStatus['can_enter']) && $prePartStatus !== 'ACTIVE';
        if ($canAutoActivate) {
            ClassroomMonitorService::joinClassroom((string)$sessionId, (int)$user['id']);
            $preStatus = ClassroomMonitorService::getStudentRequestStatus($sessionId, (int)$user['id']);
            $prePartStatus = $preStatus['participation_status'] ?? 'ACTIVE';
        }
        $allowedStatesOnClassroomPage = ['ACTIVE', 'REENTRY_APPROVAL_REQUIRED', 'BLOCKED', 'ENDED'];
        if (!in_array($prePartStatus, $allowedStatesOnClassroomPage, true)) {
            header("Location: " . APP_BASE_PATH . "/student/join-classroom.php?session_id={$sessionId}");
            exit;
        }
    } catch (Exception $e) {
        header("Location: " . APP_BASE_PATH . "/student/join-classroom.php?session_id={$sessionId}");
        exit;
    }
}

$pageTitle = 'Live Classroom Theatre';
require_once __DIR__ . '/../includes/header.php';

if (!$sessionId) {
    echo '
    <div class="card card-custom p-5 text-center my-4">
        <h4 class="fw-bold text-dark">No Classroom Session Specified</h4>
        <p class="text-muted mb-4">Please enter a valid 6-digit classroom PIN or select an active session from your section.</p>
        <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-primary px-4 py-2 mx-auto">
            <i class="bi bi-box-arrow-in-right me-1"></i>Enter Classroom PIN
        </a>
    </div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Fetch session and program/semester metadata
$session = ClassroomMonitorService::findLiveClass((string)$sessionId);

if (!$session) {
    echo '
    <div class="alert alert-danger p-4 my-4 shadow-sm">
        <h5 class="fw-bold mb-1">Classroom Session Not Found</h5>
        <p class="mb-3">This live presentation does not exist or may have expired.</p>
        <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-outline-danger btn-sm">Return to Join Classroom</a>
    </div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Check student section enrollment security constraint
$studSecStmt = $db->prepare("SELECT section_id FROM students WHERE user_id = ?");
$studSecStmt->execute([(int)$user['id']]);
$studentSecId = (int)$studSecStmt->fetchColumn();

if ($studentSecId !== (int)$session['section_id']) {
    echo '
    <div class="alert alert-warning p-4 my-4 shadow-sm">
        <h5 class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-2 text-danger"></i>Classroom Access Restricted</h5>
        <p class="mb-3">This live classroom lecture is exclusive to <strong>Section ' . htmlspecialchars($session['section_name']) . '</strong>. You are enrolled in a different section.</p>
        <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-primary btn-sm">Return to Join Classroom</a>
    </div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Fetch authoritative participation & request status from live_class_participation
$statusPayload = ClassroomMonitorService::getStudentRequestStatus($sessionId, (int)$user['id']);
$participationStatus   = $statusPayload['participation_status'] ?? 'NOT_JOINED';
$violationCount        = (int)($statusPayload['violation_count'] ?? 0);
$maxViolations         = max(1, (int)($statusPayload['max_violations'] ?? 3));
$totalViolationsSess   = (int)($statusPayload['total_violations_session'] ?? $violationCount);
$periodNumber          = (int)($statusPayload['period_number'] ?? 1);
$participationId       = (int)($statusPayload['participation_id'] ?? 0);
$latestReqStatus       = $statusPayload['request_status'] ?? 'NOT_REQUESTED';
$latestReqType         = $statusPayload['request_type'] ?? null;
$latestReqReason       = $statusPayload['rejection_reason'] ?? null;
$firstExitTime         = $statusPayload['first_exit_time'] ?? null;
$secondExitTime        = $statusPayload['second_exit_time'] ?? null;
$thirdExitTime         = $statusPayload['third_exit_time'] ?? null;
$exitHistory           = $statusPayload['exit_history'] ?? [];
$allowStudentReentry   = !empty($statusPayload['allow_student_reentry']);

$pUidStmt = $db->prepare("SELECT participation_uid, exit_reason FROM live_class_participation WHERE id = ?");
$pUidStmt->execute([$participationId]);
$pMeta = $pUidStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$participationUid = $pMeta['participation_uid'] ?? '';
$exitReason       = $pMeta['exit_reason'] ?? null;
$csrfToken        = ClassroomMonitorService::getCsrfToken();
?>

<link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/classroom-interactive.css?v=<?= time() ?>">

<?php $needsStaffReentry = in_array($participationStatus, ['REENTRY_APPROVAL_REQUIRED', 'BLOCKED'], true) || ($participationStatus === 'ENDED' && $periodNumber >= ClassroomMonitorService::FREE_ENTRY_LIMIT); ?>
<?php if ($session['status'] !== 'ended' && $needsStaffReentry): ?>
    <!-- Staff Re-entry Request & Approval Screen (No Presentation Access Until Approved) -->
    <div id="classroom-reentry-view" class="card card-custom p-4 p-md-5 my-4 border-0 shadow-lg" style="background: linear-gradient(135deg, #1e1b4b 0%, #0f172a 100%); color: #fff;">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center <?= $participationStatus === 'BLOCKED' ? 'bg-danger' : 'bg-warning text-dark' ?>" style="width: 60px; height: 60px;">
                        <i class="bi <?= $participationStatus === 'BLOCKED' ? 'bi-slash-circle' : 'bi-shield-lock-fill' ?> fs-2"></i>
                    </div>
                    <div>
                        <span class="badge <?= $participationStatus === 'BLOCKED' ? 'bg-danger' : 'bg-warning text-dark' ?> mb-1">
                            <?= $participationStatus === 'BLOCKED' ? 'Re-entry Request Rejected' : 'Classroom Access Paused (Warning ' . $violationCount . '/' . $maxViolations . ')' ?>
                        </span>
                        <h3 class="fw-bold text-white mb-0">
                            <?= $participationStatus === 'BLOCKED' ? 'Re-entry Denied by Instructor' : 'Staff Re-entry Permission Required' ?>
                        </h3>
                    </div>
                </div>

                <p class="text-light text-opacity-85 mb-3">
                    <?php if ($participationStatus === 'BLOCKED'): ?>
                        Your re-entry request was rejected by the instructor. Live presentation access remains disabled.
                    <?php else: ?>
                        <?= ($participationStatus === 'ENDED' && $periodNumber >= ClassroomMonitorService::FREE_ENTRY_LIMIT)
                            ? "You have completed {$periodNumber}/" . ClassroomMonitorService::FREE_ENTRY_LIMIT . " direct classroom entries."
                            : "Warning {$violationCount}/{$maxViolations}: Maximum violations reached for Entry #{$periodNumber}." ?>
                        Classroom presentation access is paused until <strong><?= htmlspecialchars($session['faculty_name']) ?></strong> approves your re-entry request. Previous violation and exit records remain preserved in the log.
                    <?php endif; ?>
                </p>

                <div class="p-3 rounded-3 mb-3" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.14);">
                    <div class="row g-2 small">
                        <div class="col-sm-6">
                            <div class="text-white-50">Classroom</div>
                            <div class="fw-semibold text-white"><?= htmlspecialchars($session['classroom_name'] ?: ($session['room_number'] ?: 'Virtual Room')) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-white-50">Subject &amp; Session</div>
                            <div class="fw-semibold text-white"><?= htmlspecialchars($session['subject_code'] . ' - ' . $session['subject_name']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-white-50">Instructor</div>
                            <div class="fw-semibold text-white"><?= htmlspecialchars($session['faculty_name']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="text-white-50">Total Violations Recorded</div>
                            <div class="fw-bold text-warning font-mono"><?= $violationCount ?>/<?= $maxViolations ?> (Total Session Exits: <?= $totalViolationsSess ?>)</div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="small text-white-50 fw-semibold mb-2">Previous Exit Timestamps (Server Authoritative)</div>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-dark border border-secondary px-3 py-2 font-mono">1st Exit: <?= $firstExitTime ? date('h:i:s A', strtotime($firstExitTime)) : '—' ?></span>
                        <span class="badge bg-dark border border-secondary px-3 py-2 font-mono">2nd Exit: <?= $secondExitTime ? date('h:i:s A', strtotime($secondExitTime)) : '—' ?></span>
                        <span class="badge bg-dark border border-secondary px-3 py-2 font-mono">3rd Exit: <?= $thirdExitTime ? date('h:i:s A', strtotime($thirdExitTime)) : '—' ?></span>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border-0 rounded-4 shadow p-4 text-dark">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold text-dark mb-0">Re-entry Request</h5>
                        <span id="reentry-status-pill" class="badge <?= ($latestReqType === 'REENTRY' && $latestReqStatus === 'PENDING') ? 'bg-warning text-dark' : (($latestReqType === 'REENTRY' && $latestReqStatus === 'APPROVED') ? 'bg-success' : (($latestReqType === 'REENTRY' && $latestReqStatus === 'REJECTED') ? 'bg-danger' : 'bg-secondary')) ?>">
                            <?= ($latestReqType === 'REENTRY') ? htmlspecialchars($latestReqStatus) : 'NOT REQUESTED' ?>
                        </span>
                    </div>

                    <div id="reentry-box-default" class="<?= ($latestReqType === 'REENTRY' && in_array($latestReqStatus, ['PENDING', 'APPROVED', 'REJECTED'], true)) ? 'd-none' : '' ?>">
                        <?php if ($allowStudentReentry && $participationStatus !== 'BLOCKED'): ?>
                            <p class="small text-secondary mb-3">
                                Click below to send a formal re-entry request to your instructor. You will gain access automatically as soon as approved.
                            </p>
                            <button type="button" id="btn-request-reentry" class="btn btn-primary w-100 fw-bold py-2" onclick="submitReentryRequest()">
                                <i class="bi bi-arrow-repeat me-2"></i>Request Re-entry Permission
                            </button>
                        <?php else: ?>
                            <div class="alert alert-danger small mb-0">
                                Re-entry requests are currently disabled or blocked for this session.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div id="reentry-box-pending" class="text-center py-2 <?= ($latestReqType === 'REENTRY' && $latestReqStatus === 'PENDING') ? '' : 'd-none' ?>">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <h6 class="fw-bold text-dark mb-1">Waiting for Staff Approval</h6>
                        <p class="small text-secondary mb-0">Your re-entry request is in the instructor's approval queue. Checking automatically every 3 seconds...</p>
                    </div>

                    <div id="reentry-box-approved" class="text-center py-2 <?= ($latestReqType === 'REENTRY' && $latestReqStatus === 'APPROVED') ? '' : 'd-none' ?>">
                        <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>
                        <h6 class="fw-bold text-dark mb-1">Re-entry Approved!</h6>
                        <p class="small text-secondary mb-3">Your instructor approved your re-entry. Your previous violation history has been preserved and a new participation period will start.</p>
                        <button type="button" id="btn-enter-reapproved" class="btn btn-success w-100 fw-bold py-2" onclick="enterReapprovedClassroom()">
                            <i class="bi bi-fullscreen me-2"></i>Enter Fullscreen &amp; Resume Class
                        </button>
                    </div>

                    <div id="reentry-box-rejected" class="py-2 <?= ($latestReqType === 'REENTRY' && $latestReqStatus === 'REJECTED') || $participationStatus === 'BLOCKED' ? '' : 'd-none' ?>">
                        <div class="alert alert-danger small mb-0">
                            <strong><i class="bi bi-x-circle me-1"></i>Re-entry Rejected:</strong>
                            <span id="reentry-rejected-reason"><?= htmlspecialchars($latestReqReason ?: 'The instructor declined your re-entry request.') ?></span>
                        </div>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex gap-2">
                        <a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="btn btn-outline-secondary btn-sm flex-fill">Dashboard</a>
                        <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-outline-primary btn-sm flex-fill">Join Classroom</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?= APP_BASE_PATH ?>/assets/js/classroom-monitor.js?v=<?= time() ?>"></script>
    <script>
    const REENTRY_SESSION_ID = <?= (int)$sessionId ?>;
    const REENTRY_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
    let reentryPollTimer = null;

    function updateReentryBoxes(status, reason) {
        const pill = document.getElementById('reentry-status-pill');
        document.getElementById('reentry-box-default')?.classList.add('d-none');
        document.getElementById('reentry-box-pending')?.classList.add('d-none');
        document.getElementById('reentry-box-approved')?.classList.add('d-none');
        document.getElementById('reentry-box-rejected')?.classList.add('d-none');

        if (status === 'PENDING') {
            if (pill) { pill.className = 'badge bg-warning text-dark'; pill.textContent = 'PENDING'; }
            document.getElementById('reentry-box-pending')?.classList.remove('d-none');
        } else if (status === 'APPROVED') {
            if (pill) { pill.className = 'badge bg-success'; pill.textContent = 'APPROVED'; }
            document.getElementById('reentry-box-approved')?.classList.remove('d-none');
        } else if (status === 'REJECTED') {
            if (pill) { pill.className = 'badge bg-danger'; pill.textContent = 'REJECTED'; }
            const rEl = document.getElementById('reentry-rejected-reason');
            if (rEl && reason) rEl.textContent = reason;
            document.getElementById('reentry-box-rejected')?.classList.remove('d-none');
        } else {
            if (pill) { pill.className = 'badge bg-secondary'; pill.textContent = 'NOT REQUESTED'; }
            document.getElementById('reentry-box-default')?.classList.remove('d-none');
        }
    }

    async function submitReentryRequest() {
        const btn = document.getElementById('btn-request-reentry');
        const cap = ClassroomActivityMonitor.detectCapabilities();
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending Request...';
        }
        try {
            const res = await fetch('/api/classroom/request-reentry.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': REENTRY_CSRF_TOKEN },
                body: JSON.stringify({
                    session_id: REENTRY_SESSION_ID,
                    device_type: cap.deviceType,
                    browser_name: cap.browserName,
                    fullscreen_supported: cap.fullscreenSupported
                })
            }).then(r => r.json());

            if (res.success && res.data) {
                updateReentryBoxes(res.data.request_status || 'PENDING', res.data.rejection_reason);
                if (res.data.request_status === 'PENDING') {
                    startReentryPolling();
                }
            } else {
                EduSync.toast(res.message || 'Could not submit re-entry request.', 'danger');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-arrow-repeat me-2"></i>Request Re-entry Permission';
                }
            }
        } catch (err) {
            EduSync.toast('Network error: ' + err.message, 'danger');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-arrow-repeat me-2"></i>Request Re-entry Permission';
            }
        }
    }

    function startReentryPolling() {
        if (reentryPollTimer) clearInterval(reentryPollTimer);
        reentryPollTimer = setInterval(async () => {
            try {
                const res = await fetch(`/api/classroom/request-status.php?session_id=${REENTRY_SESSION_ID}`).then(r => r.json());
                if (!res.success || !res.data) return;
                if (res.data.session_status === 'ended') {
                    clearInterval(reentryPollTimer);
                    window.location.reload();
                    return;
                }
                if (res.data.can_enter || res.data.request_status === 'APPROVED') {
                    clearInterval(reentryPollTimer);
                    updateReentryBoxes('APPROVED');
                    EduSync.toast('Re-entry approved by instructor! Click Enter Fullscreen & Resume Class.', 'success');
                } else if (res.data.request_status === 'REJECTED') {
                    clearInterval(reentryPollTimer);
                    updateReentryBoxes('REJECTED', res.data.rejection_reason);
                }
            } catch (e) {}
        }, 3000);
    }

    async function enterReapprovedClassroom() {
        const cap = ClassroomActivityMonitor.detectCapabilities();
        if (cap.fullscreenSupported) {
            try { await ClassroomActivityMonitor.requestElementFullscreen(document.documentElement); } catch (e) {}
        }
        window.location.reload();
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (<?= json_encode($latestReqType === 'REENTRY' && $latestReqStatus === 'PENDING') ?>) {
            startReentryPolling();
        }
    });
    </script>
<?php elseif ($participationStatus === 'ENDED' || $session['status'] === 'ended'): ?>
    <!-- Ended / Terminated Participation Confirmation Screen (No Presentation Access) -->
    <div id="classroom-terminated-view" class="card card-custom p-5 text-center my-4 border-0 shadow-lg" style="background: linear-gradient(135deg, #1e1b4b 0%, #0f172a 100%); color: #fff;">
        <div class="mb-3 text-warning">
            <i class="bi bi-mortarboard-fill" style="font-size: 4rem;"></i>
        </div>
        <h2 class="fw-bold text-white mb-2">Classroom Participation Ended</h2>
        <p class="text-light text-opacity-80 mb-3" style="max-width: 560px; margin: 0 auto;">
            <?php if ($session['status'] === 'ended'): ?>
                The instructor has officially concluded today's interactive classroom lecture. Further interactions are disabled.
            <?php else: ?>
                You have exited this live classroom participation session. Presentation access is now closed.
            <?php endif; ?>
        </p>
        <div class="d-flex justify-content-center flex-wrap gap-2 mb-4">
            <span class="badge bg-white text-dark px-3 py-2 font-mono">Violations Recorded: <?= $violationCount ?>/<?= $maxViolations ?></span>
            <span class="badge bg-secondary px-3 py-2 font-mono">Status: ENDED</span>
            <?php if ($exitReason): ?>
                <span class="badge bg-danger px-3 py-2 font-mono">Reason: <?= htmlspecialchars($exitReason) ?></span>
            <?php endif; ?>
        </div>
        <div class="d-flex justify-content-center flex-wrap gap-3">
            <?php if ($session['status'] !== 'ended' && $periodNumber < ClassroomMonitorService::FREE_ENTRY_LIMIT): ?>
                <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php?session_id=<?= (int)$sessionId ?>" class="btn btn-success px-4 py-2 fw-semibold">
                    <i class="bi bi-fullscreen me-1"></i>Re-enter Classroom (<?= ClassroomMonitorService::FREE_ENTRY_LIMIT - $periodNumber ?> Free Entries Left)
                </a>
            <?php endif; ?>
            <a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="btn btn-primary px-4 py-2 fw-semibold">
                <i class="bi bi-house-door me-1"></i>Return to Dashboard
            </a>
            <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-outline-light px-4 py-2">
                <i class="bi bi-arrow-left me-1"></i>Back to Join Classroom
            </a>
        </div>
    </div>
<?php else: ?>

<script>
// Hide unnecessary sidebar/navbar navigation during active locked live classroom
document.body.classList.add('live-classroom-lock-mode');
</script>

<!-- Fullscreen Activation Gate Overlay (shown on initial entry/refresh when Fullscreen API is supported & not active) -->
<div id="fullscreen-entry-gate" class="fullscreen-gate-overlay d-none">
    <div class="card border-0 shadow-lg rounded-4 p-4 p-md-5 text-center" style="max-width: 520px; width: 92%;">
        <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle mx-auto mb-3" style="width: 68px; height: 68px;">
            <i class="bi bi-fullscreen fs-2"></i>
        </div>
        <h4 class="fw-bold text-dark mb-2">Activate Fullscreen Classroom Mode</h4>
        <p class="text-muted small mb-3">
            <strong><?= htmlspecialchars($session['presentation_title']) ?></strong><br>
            <?= htmlspecialchars($session['subject_code'] . ' - ' . $session['subject_name']) ?> &bull; <?= htmlspecialchars($session['faculty_name']) ?>
        </p>
        <div class="alert alert-light border small text-start mb-4">
            <i class="bi bi-shield-check text-primary me-1"></i>
            Click below to enter fullscreen mode and resume viewing. Current violation count:
            <strong class="font-mono text-danger"><?= $violationCount ?>/<?= $maxViolations ?></strong>
            <?php if ($periodNumber > 1): ?>
                <span class="badge bg-info text-dark ms-1">Re-entry Period #<?= $periodNumber ?></span>
            <?php endif; ?>.
        </div>
        <div class="d-grid gap-2">
            <button type="button" class="btn btn-primary fw-bold py-3 px-3 touch-target-btn" onclick="window.classroomMonitor && window.classroomMonitor.enterFullscreenFromUserGesture()">
                <i class="bi bi-fullscreen me-2"></i>Enter Fullscreen &amp; View Presentation
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm py-2" onclick="confirmExitClassroom()">
                <i class="bi bi-box-arrow-left me-1"></i>Exit Live Classroom
            </button>
        </div>
    </div>
</div>

<div id="student-theatre-container">
    <!-- Top Telemetry & Monitoring Status Bar -->
    <div class="card classroom-telemetry-bar p-3 p-md-4 mb-3 border-0">
        <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
            <div class="d-flex align-items-start align-items-md-center gap-3">
                <span class="badge bg-danger d-inline-flex align-items-center gap-1 px-3 py-2 flex-shrink-0" id="student-live-status-badge">
                    <span class="pulse-beacon pulse-beacon-success"></span> <?= strtoupper($session['status']) === 'PAUSED' ? 'PAUSED' : 'LIVE' ?>
                </span>
                <div>
                    <h4 class="fw-bold text-white mb-1" id="student-classroom-title"><?= htmlspecialchars($session['presentation_title']) ?></h4>
                    <div class="text-white-50 small d-flex flex-wrap align-items-center column-gap-2 row-gap-1">
                        <span><strong><?= htmlspecialchars($session['subject_code']) ?></strong> - <?= htmlspecialchars($session['subject_name']) ?></span>
                        <span>&bull; Staff: <strong class="text-white"><?= htmlspecialchars($session['faculty_name']) ?></strong></span>
                        <span>&bull; <?= htmlspecialchars($session['program_name']) ?> (<?= htmlspecialchars($session['semester_name']) ?>, Sec <?= htmlspecialchars($session['section_name']) ?>)</span>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <!-- Fullscreen Status Indicator -->
                <span id="student-fullscreen-badge" class="badge bg-warning text-dark px-2 py-2">
                    <i class="bi bi-fullscreen-exit me-1"></i>Checking Fullscreen...
                </span>
                <button type="button" id="btn-return-fullscreen" class="btn btn-warning btn-sm fw-bold px-3 py-2 d-none touch-target-btn" onclick="window.classroomMonitor && window.classroomMonitor.enterFullscreenFromUserGesture()">
                    <i class="bi bi-fullscreen me-1"></i>Return to Fullscreen
                </button>

                <!-- Violation Counter -->
                <span id="student-violation-badge" class="badge bg-success text-white font-mono px-3 py-2 fw-bold">
                    <i class="bi bi-shield-exclamation me-1"></i><span id="student-violation-count-text">Violations: <?= $violationCount ?>/<?= $maxViolations ?></span>
                </span>

                <!-- GPS Location Verification Status -->
                <button type="button" id="student-gps-badge" class="btn btn-sm badge bg-secondary text-white border border-light border-opacity-25 px-2 py-2" onclick="runClassroomGpsVerification('INITIAL')" title="Click to verify classroom GPS location">
                    <i class="bi bi-geo-alt-fill me-1"></i>GPS: Checking...
                </button>

                <!-- Connection Status -->
                <span id="student-connection-badge" class="badge bg-success bg-opacity-25 text-white border border-success px-2 py-2">
                    <i class="bi bi-wifi me-1 text-success"></i>Connected
                </span>

                <!-- Session Timer -->
                <span class="badge bg-white bg-opacity-10 text-white font-mono px-2 py-2">
                    <i class="bi bi-stopwatch me-1"></i><span id="student-session-duration">00:00</span>
                </span>

                <span class="badge bg-success-subtle text-success px-2 py-2 d-none" id="student-drawing-badge">
                    <i class="bi bi-pencil-fill me-1"></i>Draw Allowed
                </span>

                <!-- Classroom Exit Button -->
                <button type="button" class="btn btn-outline-light btn-sm px-3 py-2 touch-target-btn" onclick="confirmExitClassroom()">
                    <i class="bi bi-box-arrow-left me-1"></i>Exit Classroom
                </button>
            </div>
        </div>
    </div>

    <!-- Mobile / Unsupported Browser Limitation Banner -->
    <div id="monitor-limitation-banner" class="alert alert-info border-0 shadow-sm p-2 px-3 mb-3 small d-none d-flex align-items-center gap-2">
        <i class="bi bi-phone-fill fs-5 text-primary flex-shrink-0"></i>
        <span id="monitor-limitation-text"></span>
    </div>

    <!-- Attendance Notification Prompt (Only if Manual QR/PIN Period Attendance Opened) -->
    <?php
    $manualAttOpen = false;
    if (!empty($session['attendance_session_id'])) {
        $amStmt = $db->prepare("SELECT attendance_method FROM attendance_sessions WHERE id = ?");
        $amStmt->execute([(int)$session['attendance_session_id']]);
        $am = (string)$amStmt->fetchColumn();
        $manualAttOpen = ($am !== '' && $am !== 'LIVE_GPS');
    }
    ?>
    <div id="student-attendance-alert" class="alert alert-warning border-0 shadow-sm p-3 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2 <?= $manualAttOpen ? '' : 'd-none' ?>">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-qr-code-scan text-dark fs-4"></i>
            <div>
                <strong class="text-dark d-block">Period Attendance is Now Open!</strong>
                <small class="text-dark text-opacity-75">Your instructor has launched attendance for this scheduled class period.</small>
            </div>
        </div>
        <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="btn btn-dark btn-sm fw-bold px-3 py-2">
            <i class="bi bi-camera me-1"></i>Mark Period Attendance
        </a>
    </div>

    <!-- Paused Notice -->
    <div id="student-paused-banner" class="alert alert-warning border-0 shadow-sm p-3 mb-3 text-center fw-semibold" style="display:<?= $session['status'] === 'paused' ? 'block' : 'none' ?>;">
        <i class="bi bi-pause-circle-fill fs-5 me-2"></i>The instructor has temporarily paused the presentation.
    </div>

    <!-- Main Presentation & Whiteboard Stage -->
    <div class="classroom-theatre-stage mb-4">
        <!-- Slide Screen Container -->
        <div class="slide-display-wrapper <?= !empty($session['file_path']) ? 'has-doc-view' : '' ?>" id="student-slide-stage-card" style="<?= !empty($session['file_path']) ? 'padding: 1.25rem;' : '' ?>">
            <!-- Stage Header & Progress -->
            <div class="d-flex justify-content-between align-items-center mb-3 border-bottom border-light border-opacity-10 pb-2 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-primary text-white fw-bold px-3 py-2" id="student-slide-counter">Slide <?= (int)$session['current_slide'] ?> / <?= (int)$session['total_slides'] ?></span>
                    <span class="badge bg-dark bg-opacity-75 text-light border border-secondary border-opacity-25 px-2 py-2 text-truncate" id="student-deck-badge" style="max-width: 240px;" title="<?= htmlspecialchars($session['file_name'] ?? $session['presentation_title']) ?>">
                        <i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= htmlspecialchars($session['file_name'] ?? $session['presentation_title']) ?>
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <!-- Previous / Next Slide Controls (Broadcast control if allowed, otherwise local slide browsing) -->
                    <div class="btn-group btn-group-sm" id="student-slide-nav-controls">
                        <button type="button" id="btn-student-prev-slide" class="btn btn-outline-light py-1 px-2 touch-target-btn"
                                onclick="window.studentClassroom.navigateSlide('prev')"
                                title="Previous Slide">
                            <i class="bi bi-chevron-left"></i> Prev
                        </button>
                        <button type="button" id="btn-student-next-slide" class="btn btn-outline-light py-1 px-2 touch-target-btn"
                                onclick="window.studentClassroom.navigateSlide('next')"
                                title="Next Slide">
                            Next <i class="bi bi-chevron-right"></i>
                        </button>
                    </div>

                    <!-- Stage Mode Toggle -->
                    <div class="btn-group btn-group-sm" id="studentViewModeToggle" style="display: <?= !empty($session['file_path']) ? 'inline-flex' : 'none' ?>;">
                        <button type="button" class="btn btn-outline-light active py-1 px-2 small" id="btn-student-doc" onclick="window.studentClassroom.setStageMode('document')">
                            <i class="bi bi-file-earmark-pdf me-1"></i>Slides
                        </button>
                        <button type="button" class="btn btn-outline-light py-1 px-2 small" id="btn-student-notes" onclick="window.studentClassroom.setStageMode('notes')">
                            <i class="bi bi-card-text me-1"></i>Summary
                        </button>
                    </div>
                    <button type="button" class="btn btn-sm btn-link text-white-50 p-1 text-decoration-none" onclick="window.classroomMonitor ? window.classroomMonitor.enterFullscreenFromUserGesture() : window.studentClassroom.toggleFullscreen()" title="Enter Fullscreen">
                        <i class="bi bi-arrows-fullscreen"></i>
                    </button>
                    <button type="button" id="btn-follow-live-slide" class="btn btn-sm btn-link text-light text-opacity-75 p-1 text-decoration-none small font-mono d-none d-md-inline-flex align-items-center gap-1 ms-1" onclick="window.studentClassroom.followLiveSlide()" title="Synchronized with instructor">
                        <span class="pulse-beacon pulse-beacon-success"></span> <span id="student-sync-label">Synced</span>
                    </button>
                </div>
            </div>

            <!-- Slide Progress Bar -->
            <div class="progress mb-3" style="height: 4px; background: rgba(255,255,255,0.1);">
                <div id="student-slide-progress" class="progress-bar bg-primary" role="progressbar" style="width: <?= round(((int)$session['current_slide'] / max(1, (int)$session['total_slides'])) * 100) ?>%;"></div>
            </div>

            <!-- Real Presentation Slide Stage -->
            <div id="student-doc-wrapper" class="slide-deck-wrapper position-relative" style="display: <?= !empty($session['file_path']) ? 'flex' : 'none' ?>;">
                <div class="slide-deck-stage" id="student-slide-deck-stage">
                    <div class="slide-frame-container" id="student-slide-frame-container">
                        <canvas id="student-slide-canvas" class="slide-canvas-card"></canvas>
                        <canvas id="studentWhiteboardCanvas" class="slide-canvas-overlay" style="pointer-events: none;"></canvas>
                    </div>
                    <div id="student-slide-render-loading" class="slide-render-loading" style="display:none;">
                        <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                        <span class="text-light small font-mono">Synchronizing slide...</span>
                    </div>
                </div>
            </div>

            <!-- Slide Content Text -->
            <div id="student-text-slide-wrapper" style="display: <?= !empty($session['file_path']) ? 'none' : 'block' ?>;">
                <h1 class="slide-card-heading" id="student-slide-title">Loading synchronized lecture...</h1>
                <div class="slide-card-body" id="student-slide-content">Connecting to real-time classroom broadcast...</div>
            </div>
        </div>

        <!-- Screen Share Video Feed -->
        <video id="studentScreenShareVideo" class="screen-share-video" autoplay playsinline style="display:none;"></video>

        <!-- Floating Reactions Container -->
        <div id="student-floating-reactions-box" class="floating-reaction-container"></div>

        <!-- Student Theatre Bottom Bar -->
        <div class="theatre-bottom-bar">
            <button type="button" class="btn btn-outline-light btn-sm px-3 touch-target-btn" id="btn-raise-hand" onclick="window.studentClassroom.toggleRaiseHand()">
                <i class="bi bi-hand-index-thumb me-1"></i>Raise Hand
            </button>

            <div class="d-flex align-items-center gap-1 bg-white bg-opacity-10 p-1 rounded-pill">
                <button type="button" class="btn btn-sm btn-link p-1 text-decoration-none fs-5" onclick="window.studentClassroom.sendReaction('👍')" title="Thumbs Up">👍</button>
                <button type="button" class="btn btn-sm btn-link p-1 text-decoration-none fs-5" onclick="window.studentClassroom.sendReaction('👏')" title="Applause">👏</button>
                <button type="button" class="btn btn-sm btn-link p-1 text-decoration-none fs-5" onclick="window.studentClassroom.sendReaction('❤️')" title="Heart">❤️</button>
                <button type="button" class="btn btn-sm btn-link p-1 text-decoration-none fs-5" onclick="window.studentClassroom.sendReaction('💡')" title="Idea">💡</button>
                <button type="button" class="btn btn-sm btn-link p-1 text-decoration-none fs-5" onclick="window.studentClassroom.sendReaction('🎉')" title="Celebrate">🎉</button>
                <button type="button" class="btn btn-sm btn-link p-1 text-decoration-none fs-5" onclick="window.studentClassroom.sendReaction('🙋')" title="Question">🙋</button>
            </div>

            <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold touch-target-btn" data-bs-toggle="modal" data-bs-target="#askQuestionModal">
                <i class="bi bi-question-circle-fill me-1"></i>Ask Doubt
            </button>
        </div>
    </div>

    <!-- Student Side/Bottom Interaction Dock -->
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card card-custom p-4 mb-4 shadow-sm">
                <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-chat-left-quote-fill text-primary fs-5"></i>
                        <h5 class="fw-bold text-dark mb-0">Live Doubts &amp; Questions</h5>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#askQuestionModal">
                        <i class="bi bi-plus-circle me-1"></i>Ask Doubt
                    </button>
                </div>
                <div id="student-questions-list" style="max-height: 380px; overflow-y: auto;">
                    <div class="text-center py-4 text-muted small">Loading questions...</div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card card-custom p-3 mb-4 shadow-sm">
                <ul class="nav nav-pills mb-3 border-bottom pb-2 gap-2" id="studentDockTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active btn-sm" data-bs-toggle="pill" data-bs-target="#dock-chat">
                            <i class="bi bi-chat-dots me-1"></i>Class Chat
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link btn-sm" data-bs-toggle="pill" data-bs-target="#dock-resources">
                            <i class="bi bi-folder2-open me-1"></i>Shared Notes
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="dock-chat">
                        <div id="student-chat-feed" style="height: 300px; overflow-y: auto;" class="p-2 bg-light rounded mb-2"></div>
                        <form id="studentChatForm" onsubmit="window.studentClassroom.sendChatMessage(event)">
                            <div class="input-group">
                                <input type="text" id="student-chat-input" class="form-control form-control-sm" placeholder="Send a message to class..." required>
                                <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-send-fill"></i></button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane fade" id="dock-resources">
                        <div id="student-resources-list" style="max-height: 340px; overflow-y: auto;">
                            <div class="text-center py-4 text-muted small">Loading shared notes...</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Warning Modal (Strike 1/3 and Strike 2/3) -->
<div class="modal fade" id="classroomWarningModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-warning text-dark border-0" id="warning-modal-header">
                <h5 class="modal-title fw-bold text-dark" id="warning-modal-title"><i class="bi bi-exclamation-triangle-fill me-2"></i>Classroom Activity Warning</h5>
            </div>
            <div class="modal-body p-4">
                <p class="fw-bold text-dark fs-6 mb-2" id="warning-modal-message"></p>
                <p class="text-muted small mb-0" id="warning-modal-subtext"></p>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" id="btn-warning-return-fullscreen" class="btn btn-primary w-100 py-2 fw-bold touch-target-btn">
                    Return to Fullscreen &amp; Continue
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Ask Doubt -->
<div class="modal fade" id="askQuestionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-question-circle-fill me-2"></i>Ask Doubt to Instructor</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">
                    Your doubt appears in real time on the instructor's console. Other students can upvote common doubts to prioritize them.
                </p>
                <div class="mb-3">
                    <label class="form-label fw-bold small text-dark">Your Question / Doubt *</label>
                    <textarea id="student-question-input" class="form-control" rows="4" placeholder="Explain what you need clarification on..." required></textarea>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="student-question-anon">
                    <label class="form-check-label small" for="student-question-anon">Ask Anonymously (Hide my name from classmates)</label>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" onclick="window.studentClassroom.submitQuestion()">
                    <i class="bi bi-send-fill me-1"></i>Submit Doubt
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Live Poll Prompt -->
<div class="modal fade" id="studentLivePollModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title fw-bold"><i class="bi bi-pie-chart-fill me-2"></i>Live Class Activity Active!</h5>
            </div>
            <div class="modal-body p-4">
                <div class="progress mb-3" style="height: 5px;">
                    <div id="student-poll-timer-bar" class="progress-bar bg-warning" role="progressbar" style="width: 100%;"></div>
                </div>
                <h5 id="poll-modal-question" class="fw-bold text-dark mb-4">Question loading...</h5>
                <div id="poll-modal-options" class="mb-3"></div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-primary w-100 py-2 fw-bold" onclick="window.studentClassroom.submitPollVote()">
                    <i class="bi bi-check2-circle me-1"></i>Submit Response
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= APP_BASE_PATH ?>/assets/js/classroom-monitor.js?v=<?= time() ?>"></script>
<script src="<?= APP_BASE_PATH ?>/assets/js/student-classroom.js?v=<?= time() ?>"></script>
<script>
function confirmExitClassroom() {
    if (confirm('Are you sure you want to leave this live classroom? Once ended, you cannot rejoin this participation session.')) {
        if (window.classroomMonitor) {
            window.classroomMonitor.exitClassroomVoluntarily();
        } else {
            window.location.href = (window.APP_BASE || '') + '/student/dashboard.php';
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    window.studentClassroom = new StudentInteractiveClassroom(<?= (int)$sessionId ?>);
    window.studentClassroom.init();

    window.classroomMonitor = new ClassroomActivityMonitor({
        sessionId: <?= (int)$sessionId ?>,
        participationId: <?= (int)$participationId ?>,
        participationUid: <?= json_encode($participationUid) ?>,
        csrfToken: <?= json_encode($csrfToken) ?>,
        violationCount: <?= (int)$violationCount ?>,
        maxViolations: <?= (int)$maxViolations ?>,
        participationStatus: <?= json_encode($participationStatus) ?>,
        onStateSynced: (restoredState) => {
            if (window.studentClassroom && restoredState) {
                window.studentClassroom.updateSlideControlPermission(!!restoredState.student_slide_control_enabled);
            }
        },
        onReentryRequired: (data) => {
            window.location.reload();
        },
        onTerminated: (data) => {
            if (window.studentClassroom) {
                window.studentClassroom.triggerParticipationTerminated(data);
            }
        }
    });
    window.classroomMonitor.init();

    // Initial + Periodic Classroom GPS Verification for Automated Attendance
    runClassroomGpsVerification('INITIAL');
});

let classroomGpsTimer = null;
function scheduleNextGpsCheck(intervalSec) {
    if (classroomGpsTimer) clearTimeout(classroomGpsTimer);
    const ms = Math.max(15, Number(intervalSec || 60)) * 1000;
    classroomGpsTimer = setTimeout(() => {
        if (window.classroomMonitor && window.classroomMonitor.isTerminated) return;
        runClassroomGpsVerification('PERIODIC');
    }, ms);
}

async function submitClassroomGpsPayload(payload) {
    const badge = document.getElementById('student-gps-badge');
    try {
        const res = await fetch('/api/classroom/verify-location.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': <?= json_encode($csrfToken) ?>
            },
            body: JSON.stringify(payload)
        }).then(r => r.json());

        if (res.success && res.data) {
            const st = res.data.verification_status;
            const dist = res.data.distance_from_classroom;
            if (badge) {
                if (st === 'LOCATION_VERIFIED') {
                    badge.className = 'btn btn-sm badge bg-success text-white px-2 py-2';
                    badge.innerHTML = `<i class="bi bi-geo-alt-fill me-1"></i>GPS Verified (${dist}m)`;
                } else if (st === 'LOCATION_FAILED') {
                    badge.className = 'btn btn-sm badge bg-danger text-white px-2 py-2';
                    badge.innerHTML = `<i class="bi bi-geo-alt-fill me-1"></i>Outside Radius (${dist}m)`;
                } else if (st === 'LOCATION_NOT_GRANTED') {
                    badge.className = 'btn btn-sm badge bg-warning text-dark px-2 py-2';
                    badge.innerHTML = `<i class="bi bi-geo-alt me-1"></i>GPS Denied (Retry)`;
                } else {
                    badge.className = 'btn btn-sm badge bg-warning text-dark px-2 py-2';
                    badge.innerHTML = `<i class="bi bi-geo-alt me-1"></i>${st}`;
                }
            }
            scheduleNextGpsCheck(res.data.check_interval_seconds || 60);
        }
    } catch (e) {
        scheduleNextGpsCheck(60);
    }
}

function runClassroomGpsVerification(checkType = 'INITIAL') {
    const cap = window.ClassroomActivityMonitor ? ClassroomActivityMonitor.detectCapabilities() : { deviceType: 'Desktop' };
    if (!navigator.geolocation) {
        submitClassroomGpsPayload({
            session_id: <?= (int)$sessionId ?>,
            check_type: checkType,
            permission_status: 'UNAVAILABLE',
            device_type: cap.deviceType,
            error_message: 'Geolocation API unsupported in this browser.'
        });
        return;
    }

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            submitClassroomGpsPayload({
                session_id: <?= (int)$sessionId ?>,
                check_type: checkType,
                permission_status: 'GRANTED',
                latitude: pos.coords.latitude,
                longitude: pos.coords.longitude,
                accuracy: pos.coords.accuracy,
                device_type: cap.deviceType
            });
        },
        (err) => {
            const perm = (err && err.code === 1) ? 'DENIED' : 'UNAVAILABLE';
            submitClassroomGpsPayload({
                session_id: <?= (int)$sessionId ?>,
                check_type: checkType,
                permission_status: perm,
                device_type: cap.deviceType,
                error_message: err ? err.message : 'Location unavailable'
            });
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}
</script>

<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
