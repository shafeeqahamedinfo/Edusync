<?php
/**
 * EduSync Student Join Live Classroom
 * Step 1: Validate 6-digit PIN & Student Authorization
 * Step 2: Display Classroom Instruction & Monitoring Confirmation Screen
 * Step 3: Request Fullscreen (where supported) on User Confirmation & Start Participation
 */
$pageTitle = 'Join Live Classroom';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../services/ClassroomMonitorService.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$sectionId = (int)($user['profile']['section_id'] ?? 0);
$db = getDBConnection();
$csrfToken = ClassroomMonitorService::getCsrfToken();

// Fetch active broadcasts for student's section
$sessStmt = $db->prepare("
    SELECT ps.*, pf.title, sub.subject_name, sub.subject_code, fac.name AS faculty_name,
           pp.participation_status, pp.violation_count, pp.exit_reason
    FROM presentation_sessions ps
    JOIN presentation_files pf ON ps.presentation_id = pf.id
    JOIN subjects sub ON ps.subject_id = sub.id
    JOIN faculty fac ON ps.faculty_id = fac.id
    LEFT JOIN presentation_participants pp ON pp.session_id = ps.id AND pp.student_id = ?
    WHERE ps.section_id = ? AND ps.status IN ('active', 'paused')
    ORDER BY ps.started_at DESC
");
$sessStmt->execute([$studentId, $sectionId]);
$activeSessions = $sessStmt->fetchAll(PDO::FETCH_ASSOC);

$preselectSessionId = (int)($_GET['session_id'] ?? 0);
$preselectCode = '';
if ($preselectSessionId > 0) {
    foreach ($activeSessions as $as) {
        if ((int)$as['id'] === $preselectSessionId) {
            $preselectCode = $as['session_code'];
            break;
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-12 col-md-9 col-lg-7 col-xl-6">

        <!-- Header Hero -->
        <div class="card card-custom p-4 mb-4 text-center border-0 shadow-sm">
            <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle mx-auto mb-3 shadow-sm" style="width: 64px; height: 64px;">
                <i class="bi bi-easel2-fill fs-3"></i>
            </div>
            <h3 class="fw-bold text-dark mb-1">Join Live Classroom</h3>
            <p class="text-muted small mb-0">
                Enter the 6-digit PIN provided by your instructor. Fullscreen mode and browser activity monitoring apply during live sessions where supported.
            </p>
        </div>

        <!-- Browser Capability Banner (Updated dynamically by JS feature detection) -->
        <div id="browser-fs-capability-alert" class="alert alert-info border-0 shadow-sm small d-none mb-4">
            <i class="bi bi-info-circle-fill me-2"></i>
            <span id="browser-fs-capability-text"></span>
        </div>

        <!-- 6-Digit PIN Entry Card -->
        <div class="card card-custom p-4 mb-4 border-0 shadow-sm">
            <h5 class="fw-bold text-dark mb-3 text-center">Enter 6-Digit Live Classroom PIN</h5>

            <form id="form-join-code" onsubmit="event.preventDefault(); validateAndShowConfirmation();">
                <div class="mb-4">
                    <input type="text"
                           id="classroom-code-input"
                           class="form-control text-center font-mono fw-bold text-primary"
                           maxlength="6"
                           inputmode="numeric"
                           pattern="[0-9A-Za-z]{6}"
                           placeholder="······"
                           value="<?= htmlspecialchars($preselectCode) ?>"
                           style="font-size: 2.2rem; letter-spacing: 0.35em; height: 68px; text-transform: uppercase;"
                           required
                           autofocus autocomplete="off">
                    <div class="form-text text-center text-muted">Ask your instructor for the 6-digit Live Classroom PIN</div>
                </div>

                <div class="d-grid">
                    <button type="submit" id="btn-submit-code" class="btn btn-primary py-3 fw-bold fs-6">
                        <i class="bi bi-shield-check me-2"></i>Join Live Classroom
                    </button>
                </div>
            </form>
        </div>

        <!-- Active Broadcasts for Student's Section -->
        <div class="card card-custom p-4 mb-4 border-0 shadow-sm">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h6 class="fw-bold text-dark mb-0">Active Broadcasts for Your Section</h6>
                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" onclick="location.reload();">
                    <i class="bi bi-arrow-repeat me-1"></i>Refresh
                </button>
            </div>

            <?php if (empty($activeSessions)): ?>
                <div class="text-center py-4 text-muted small">
                    <i class="bi bi-broadcast-pin text-secondary fs-3 d-block mb-2"></i>
                    No live classroom presentations are broadcasting right now for your section.
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush gap-2">
                    <?php foreach ($activeSessions as $s):
                        $isEnded = (($s['participation_status'] ?? '') === 'ENDED');
                        $vCount  = (int)($s['violation_count'] ?? 0);
                    ?>
                        <div class="list-group-item p-3 border rounded hover-lift d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <span class="pulse-indicator"></span>
                                    <h6 class="fw-bold text-dark mb-0"><?= htmlspecialchars($s['title']) ?></h6>
                                    <?php if ($isEnded): ?>
                                        <span class="badge bg-danger">Ended (<?= htmlspecialchars($s['exit_reason'] ?: 'ENDED') ?>)</span>
                                    <?php elseif ($vCount > 0): ?>
                                        <span class="badge bg-warning text-dark">Active &bull; Violations: <?= $vCount ?>/3</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted small">
                                    <span class="fw-medium text-dark"><?= htmlspecialchars($s['subject_name']) ?></span> &bull;
                                    <?= htmlspecialchars($s['faculty_name']) ?>
                                </div>
                                <small class="text-muted font-mono">PIN: <strong class="text-primary"><?= htmlspecialchars($s['session_code']) ?></strong></small>
                            </div>

                            <?php if ($isEnded): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm px-3 py-2 fw-semibold" disabled>
                                    <i class="bi bi-lock-fill me-1"></i>Session Ended
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-primary btn-sm px-3 py-2 fw-semibold"
                                        onclick="prepareJoinFromCard('<?= htmlspecialchars($s['session_code']) ?>')">
                                    <i class="bi bi-box-arrow-in-right me-1"></i><?= $s['participation_status'] === 'ACTIVE' ? 'Resume' : 'Join Live Classroom' ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<!-- Classroom Instruction & Monitoring Confirmation Modal -->
<div class="modal fade" id="classroomConfirmModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white py-3 border-0">
                <div>
                    <h5 class="modal-title fw-bold text-white mb-0"><i class="bi bi-shield-lock-fill text-warning me-2"></i>Live Classroom Monitoring Guidelines</h5>
                    <small class="text-white-50">Please read and confirm before entering the live classroom</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Verified Classroom Summary -->
                <div class="p-3 bg-light rounded-3 border mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div class="flex-grow-1" style="min-width: 220px;">
                            <span class="badge bg-success mb-1">PIN Verified</span>
                            <h5 class="fw-bold text-dark mb-1" id="confirm-class-title">Live Classroom</h5>
                            <div class="small text-secondary" id="confirm-class-meta">Subject &bull; Instructor &bull; Program</div>
                        </div>
                        <div class="d-flex flex-column align-items-start align-items-md-end flex-shrink-0">
                            <span class="badge bg-primary-subtle text-primary font-mono px-3 py-2 fs-6" id="confirm-class-pin">PIN: ------</span>
                            <div class="small text-muted mt-1" id="confirm-existing-violations"></div>
                        </div>
                    </div>
                </div>

                <!-- Rules & Monitoring Explanation -->
                <h6 class="fw-bold text-dark mb-2">Classroom Conduct &amp; Browser Monitoring Policy</h6>
                <ul class="small text-secondary mb-3 ps-3" style="line-height: 1.6;">
                    <li><strong>Fullscreen Mode:</strong> Where supported by your browser, this live classroom opens in fullscreen mode.</li>
                    <li><strong>Activity Monitoring:</strong> Supported browser events (exiting fullscreen, switching tabs, hiding the page, losing window focus, or navigating away) are monitored during active participation.</li>
                    <li><strong>First 3 Entries (No Staff Approval):</strong> Your initial entry and up to <strong>3 entries / 2 warnings</strong> do not require staff approval. All student entries and exits are recorded in the live staff log.</li>
                    <li><strong>After 3 Exits / Entries (Staff Approval):</strong> Reaching <strong>3 violations</strong> or exceeding <strong>3 classroom entries</strong> temporarily locks access until your instructor approves your re-entry request.
                        <ul class="mt-1">
                            <li><strong>Strike 1/3:</strong> First warning &amp; request to return to fullscreen.</li>
                            <li><strong>Strike 2/3:</strong> Final warning &amp; staff notification.</li>
                            <li><strong>Strike 3/3 (or 4th+ Entry):</strong> Re-entry requires staff approval.</li>
                        </ul>
                    </li>
                    <li><strong>Academic Scope:</strong> Monitoring applies <em>only</em> to live classroom participation and will never submit exams or alter your attendance records.</li>
                </ul>

                <!-- Fullscreen Limitation Notice (Shown when browser does not support Fullscreen API) -->
                <div id="confirm-fs-limitation-box" class="alert alert-warning small border-0 d-none mb-3">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <strong>Browser Limitation Detected:</strong> Your current browser or device (for example iPhone Safari or an embedded webview) does not support native web fullscreen. You may still join using supported visibility and activity monitoring.
                </div>

                <!-- Dynamic Entry Approval Waiting / Approved / Rejected Panel -->
                <div id="entry-approval-status-panel" class="d-none mb-2">
                    <div id="entry-status-pending" class="p-4 text-center rounded-3 border bg-light d-none">
                        <div class="spinner-border text-primary mb-3" role="status"></div>
                        <h5 class="fw-bold text-dark mb-1">Waiting for Staff Approval</h5>
                        <p class="small text-secondary mb-2">Your classroom entry request has been sent to the instructor. This screen updates automatically once reviewed.</p>
                        <span class="badge bg-warning text-dark font-mono px-3 py-2" id="entry-pending-badge">Status: PENDING APPROVAL</span>
                    </div>
                    <div id="entry-status-approved" class="p-4 text-center rounded-3 border border-success bg-success-subtle d-none">
                        <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>
                        <h5 class="fw-bold text-dark mb-1">Entry Approved by Instructor</h5>
                        <p class="small text-secondary mb-3">Your request was approved. Click below to activate fullscreen mode (where supported) and enter the live classroom.</p>
                        <button type="button" id="btn-enter-approved-classroom" class="btn btn-success fw-bold px-4 py-2" onclick="enterApprovedClassroom()">
                            <i class="bi bi-fullscreen me-2"></i>Enter Fullscreen Live Classroom
                        </button>
                    </div>
                    <div id="entry-status-rejected" class="p-4 text-center rounded-3 border border-danger bg-danger-subtle d-none">
                        <i class="bi bi-x-octagon-fill text-danger fs-1 d-block mb-2"></i>
                        <h5 class="fw-bold text-dark mb-1">Entry Request Rejected</h5>
                        <p class="small text-secondary mb-0" id="entry-rejected-reason-text">The instructor did not approve entry to this live classroom.</p>
                    </div>
                </div>

                <div id="confirm-rules-wrapper">
                    <!-- Confirmation Checkbox -->
                    <div class="form-check p-3 bg-primary-subtle bg-opacity-25 rounded border border-primary border-opacity-25">
                        <input class="form-check-input ms-0 me-2" type="checkbox" id="confirm-monitoring-checkbox">
                        <label class="form-check-label small fw-semibold text-dark" for="confirm-monitoring-checkbox">
                            I understand that fullscreen (where supported) and browser activity monitoring will be active during this live classroom session.
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light px-4 py-3">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" onclick="stopEntryApprovalPolling()">Close</button>
                <button type="button" id="btn-confirm-enter-classroom" class="btn btn-primary fw-bold px-4" onclick="confirmAndEnterClassroom()" disabled>
                    <i class="bi bi-fullscreen me-2"></i>Confirm &amp; Enter Live Classroom
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= APP_BASE_PATH ?>/assets/js/classroom-monitor.js?v=<?= time() ?>"></script>
<script>
const JOIN_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
let validatedSessionMeta = null;
let confirmModalInstance = null;
let entryPollTimer = null;

function stopEntryApprovalPolling() {
    if (entryPollTimer) {
        clearInterval(entryPollTimer);
        entryPollTimer = null;
    }
}

function showEntryApprovalPanel(status, extraMsg = '') {
    const panel = document.getElementById('entry-approval-status-panel');
    const rulesWrap = document.getElementById('confirm-rules-wrapper');
    const confirmBtn = document.getElementById('btn-confirm-enter-classroom');
    const pendingBox = document.getElementById('entry-status-pending');
    const approvedBox = document.getElementById('entry-status-approved');
    const rejectedBox = document.getElementById('entry-status-rejected');

    panel.classList.remove('d-none');
    if (rulesWrap) rulesWrap.classList.add('d-none');
    if (confirmBtn) confirmBtn.classList.add('d-none');

    pendingBox.classList.add('d-none');
    approvedBox.classList.add('d-none');
    rejectedBox.classList.add('d-none');

    if (status === 'PENDING') {
        pendingBox.classList.remove('d-none');
    } else if (status === 'APPROVED') {
        approvedBox.classList.remove('d-none');
        const cap = ClassroomActivityMonitor.detectCapabilities();
        const enterBtn = document.getElementById('btn-enter-approved-classroom');
        if (enterBtn) {
            enterBtn.innerHTML = cap.fullscreenSupported
                ? '<i class="bi bi-fullscreen me-2"></i>Enter Fullscreen Live Classroom'
                : '<i class="bi bi-box-arrow-in-right me-2"></i>Enter Live Classroom';
        }
    } else if (status === 'REJECTED') {
        rejectedBox.classList.remove('d-none');
        const reasonEl = document.getElementById('entry-rejected-reason-text');
        if (reasonEl) {
            reasonEl.textContent = extraMsg || 'Your entry request was rejected by the instructor.';
        }
    }
}

function resetConfirmModalToInitialState() {
    stopEntryApprovalPolling();
    document.getElementById('entry-approval-status-panel')?.classList.add('d-none');
    document.getElementById('confirm-rules-wrapper')?.classList.remove('d-none');
    const confirmBtn = document.getElementById('btn-confirm-enter-classroom');
    if (confirmBtn) confirmBtn.classList.remove('d-none');
}

document.addEventListener('DOMContentLoaded', function() {
    const cap = ClassroomActivityMonitor.detectCapabilities();
    const capAlert = document.getElementById('browser-fs-capability-alert');
    const capText = document.getElementById('browser-fs-capability-text');
    const modalLimBox = document.getElementById('confirm-fs-limitation-box');

    if (!cap.fullscreenSupported) {
        if (capAlert && capText) {
            capText.textContent = `Detected ${cap.deviceType} (${cap.browserName}): Native fullscreen is not supported on this browser. Supported page visibility monitoring will remain active.`;
            capAlert.classList.remove('d-none');
        }
        if (modalLimBox) {
            modalLimBox.classList.remove('d-none');
        }
    }

    const chk = document.getElementById('confirm-monitoring-checkbox');
    const confirmBtn = document.getElementById('btn-confirm-enter-classroom');
    if (chk && confirmBtn) {
        chk.addEventListener('change', () => {
            confirmBtn.disabled = !chk.checked;
        });
    }

    const urlParams = new URLSearchParams(window.location.search);
    const codeParam = urlParams.get('code');
    if (codeParam && codeParam.length === 6) {
        document.getElementById('classroom-code-input').value = codeParam.toUpperCase();
        validateAndShowConfirmation();
    } else if (<?= $preselectSessionId > 0 && $preselectCode !== '' ? 'true' : 'false' ?>) {
        validateAndShowConfirmation();
    }
});

function prepareJoinFromCard(code) {
    const input = document.getElementById('classroom-code-input');
    if (input) input.value = code;
    validateAndShowConfirmation();
}

async function validateAndShowConfirmation() {
    const input = document.getElementById('classroom-code-input');
    const code = (input ? input.value : '').trim().toUpperCase();
    const btn = document.getElementById('btn-submit-code');

    if (!code || code.length !== 6) {
        EduSync.toast('Please enter the valid 6-digit live classroom PIN.', 'warning');
        return;
    }

    try {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Validating PIN...';

        const res = await EduSync.api('/api/classroom/validate-pin.php', 'POST', { code: code });
        if (!res.success || !res.data) {
            EduSync.toast(res.message || 'Invalid or unauthorized classroom PIN.', 'danger');
            return;
        }

        validatedSessionMeta = res.data;
        validatedSessionMeta.enteredCode = code;
        resetConfirmModalToInitialState();

        document.getElementById('confirm-class-title').textContent = res.data.title || 'Live Classroom';
        document.getElementById('confirm-class-meta').textContent =
            `${res.data.subject_code} - ${res.data.subject_name} • ${res.data.faculty_name} • ${res.data.program_name} (${res.data.semester_name}, Section ${res.data.section_name})`;
        document.getElementById('confirm-class-pin').textContent = `PIN: ${res.data.session_code}`;

        const evEl = document.getElementById('confirm-existing-violations');
        if (res.data.requires_reentry) {
            evEl.innerHTML = `<span class="badge bg-danger">Re-entry Approval Required (${res.data.existing_violations}/${res.data.max_violations || 3})</span>`;
        } else if (res.data.has_active_session && res.data.existing_violations > 0) {
            evEl.innerHTML = `<span class="text-danger fw-bold">Existing Violations: ${res.data.existing_violations}/${res.data.max_violations || 3}</span>`;
        } else {
            evEl.textContent = `Violations: 0/${res.data.max_violations || 3}`;
        }

        const chk = document.getElementById('confirm-monitoring-checkbox');
        const confirmBtn = document.getElementById('btn-confirm-enter-classroom');
        if (chk) chk.checked = false;
        if (confirmBtn) {
            confirmBtn.disabled = true;
            const cap = ClassroomActivityMonitor.detectCapabilities();
            confirmBtn.innerHTML = cap.fullscreenSupported
                ? '<i class="bi bi-fullscreen me-2"></i>Confirm &amp; Enter Fullscreen Classroom'
                : '<i class="bi bi-box-arrow-in-right me-2"></i>Confirm &amp; Enter Live Classroom';
        }

        const modalEl = document.getElementById('classroomConfirmModal');
        modalEl.addEventListener('hidden.bs.modal', stopEntryApprovalPolling, { once: true });
        confirmModalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
        confirmModalInstance.show();

        // If already locked (3 violations or >3 entries), open Re-entry Screen directly
        if (res.data.requires_reentry || res.data.participation_status === 'BLOCKED') {
            window.location.href = (window.APP_BASE || '') + `/student/classroom.php?session_id=${res.data.session_id}`;
            return;
        }
    } catch (err) {
        EduSync.toast('Failed to validate PIN: ' + err.message, 'danger');
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-shield-check me-2"></i>Join Live Classroom';
    }
}

async function confirmAndEnterClassroom() {
    if (!validatedSessionMeta) return;
    const confirmBtn = document.getElementById('btn-confirm-enter-classroom');
    const cap = ClassroomActivityMonitor.detectCapabilities();

    confirmBtn.disabled = true;
    confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Entering Live Classroom...';

    // Request fullscreen from user click gesture where supported
    const fsActive = await enterClassroomFullscreen(cap);
    if (cap.fullscreenSupported && !fsActive) {
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = '<i class="bi bi-fullscreen me-2"></i>Confirm &amp; Enter Live Classroom';
        return;
    }

    try {
        // First 3 entries proceed directly without staff approval
        const res = await fetchClassroomJoin(cap, fsActive);

        if (res.success && res.data && res.data.session_id) {
            try {
                sessionStorage.setItem(`edusync_lc_confirmed_${res.data.session_id}`, '1');
            } catch (e) {}
            window.location.href = (window.APP_BASE || '') + `/student/classroom.php?session_id=${res.data.session_id}`;
            return;
        }

        // After 3 strikes or 3 entries -> redirect to classroom Re-entry Approval Screen
        if (validatedSessionMeta.session_id && (res.message || '').includes('Re-entry')) {
            window.location.href = (window.APP_BASE || '') + `/student/classroom.php?session_id=${validatedSessionMeta.session_id}`;
            return;
        }

        EduSync.toast(res.message || 'Could not enter live classroom.', 'danger');
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = '<i class="bi bi-fullscreen me-2"></i>Confirm &amp; Enter Live Classroom';
    } catch (err) {
        EduSync.toast('Connection error: ' + err.message, 'danger');
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = '<i class="bi bi-fullscreen me-2"></i>Confirm &amp; Enter Live Classroom';
    }
}

async function enterClassroomFullscreen(cap) {
    if (!cap.fullscreenSupported) return false;
    try {
        const active = await ClassroomActivityMonitor.requestElementFullscreen(document.documentElement);
        if (active || ClassroomActivityMonitor.isCurrentlyFullscreen()) return true;
    } catch (err) {
        console.warn('Fullscreen request failed:', err);
    }
    EduSync.toast('Fullscreen could not be activated. Please try again.', 'danger');
    return false;
}

async function fetchClassroomJoin(cap, fullscreenActive) {
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 15000);
    try {
        const response = await fetch('/api/classroom/join.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': validatedSessionMeta.csrf_token || JOIN_CSRF_TOKEN
            },
            body: JSON.stringify({
                code: validatedSessionMeta.enteredCode,
                device_type: cap.deviceType,
                browser_name: cap.browserName,
                fullscreen_supported: cap.fullscreenSupported,
                fullscreen_active: fullscreenActive
            }),
            signal: controller.signal
        });
        return await response.json();
    } catch (err) {
        if (err.name === 'AbortError') {
            throw new Error('The classroom server did not respond within 15 seconds. Check your connection and try again.');
        }
        throw err;
    } finally {
        clearTimeout(timeoutId);
    }
}

function startEntryApprovalPolling(sessionId) {
    stopEntryApprovalPolling();
    entryPollTimer = setInterval(async () => {
        try {
            const res = await fetch(`/api/classroom/request-status.php?session_id=${sessionId}`).then(r => r.json());
            if (!res.success || !res.data) return;
            if (res.data.requires_reentry) {
                stopEntryApprovalPolling();
                window.location.href = (window.APP_BASE || '') + `/student/classroom.php?session_id=${sessionId}`;
                return;
            }
            if (res.data.request_status === 'APPROVED' && res.data.can_enter) {
                stopEntryApprovalPolling();
                showEntryApprovalPanel('APPROVED');
                EduSync.toast('Instructor approved your entry! Click Enter Live Classroom.', 'success');
            } else if (res.data.request_status === 'REJECTED') {
                stopEntryApprovalPolling();
                showEntryApprovalPanel('REJECTED', res.data.rejection_reason ? `Reason: ${res.data.rejection_reason}` : '');
            } else if (res.data.session_status === 'ended') {
                stopEntryApprovalPolling();
                showEntryApprovalPanel('REJECTED', 'This live classroom session has ended.');
            }
        } catch (e) {}
    }, 3000);
}

async function enterApprovedClassroom() {
    if (!validatedSessionMeta) return;
    const enterBtn = document.getElementById('btn-enter-approved-classroom');
    if (enterBtn) {
        enterBtn.disabled = true;
        enterBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Entering Classroom...';
    }
    const cap = ClassroomActivityMonitor.detectCapabilities();

    const fsActive = await enterClassroomFullscreen(cap);
    if (cap.fullscreenSupported && !fsActive) {
        if (enterBtn) {
            enterBtn.disabled = false;
            enterBtn.innerHTML = '<i class="bi bi-fullscreen me-2"></i>Enter Fullscreen Live Classroom';
        }
        return;
    }

    try {
        const res = await fetchClassroomJoin(cap, fsActive);

        if (res.success && res.data && res.data.session_id) {
            try {
                sessionStorage.setItem(`edusync_lc_confirmed_${res.data.session_id}`, '1');
            } catch (e) {}
            window.location.href = (window.APP_BASE || '') + `/student/classroom.php?session_id=${res.data.session_id}`;
        } else {
            EduSync.toast(res.message || 'Staff approval required to enter.', 'danger');
            if (enterBtn) {
                enterBtn.disabled = false;
                enterBtn.innerHTML = '<i class="bi bi-fullscreen me-2"></i>Enter Fullscreen Live Classroom';
            }
        }
    } catch (err) {
        EduSync.toast('Connection error: ' + err.message, 'danger');
        if (enterBtn) {
            enterBtn.disabled = false;
            enterBtn.innerHTML = '<i class="bi bi-fullscreen me-2"></i>Enter Fullscreen Live Classroom';
        }
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
