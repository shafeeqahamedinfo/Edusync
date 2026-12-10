<?php
/**
 * EduSync Faculty: Live Interactive Classroom Command Console
 * Full real-time synchronization, synchronized slides, digital whiteboard & annotations,
 * doubts clearance, live polls/quizzes, student hand raise queue, moderated chat, WebRTC,
 * and period-wise attendance integration.
 */
$pageTitle = 'Live Classroom Command Console';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

require_once __DIR__ . '/../services/LiveClassroomCommandService.php';
$db = getDBConnection();

// Check if specific or active session exists
$sessionId = (int)($_GET['session_id'] ?? 0);
$timetableIdParam = (int)($_GET['timetable_id'] ?? 0);
$viewMode = trim((string)($_GET['view'] ?? ''));
$presentationIdParam = (int)($_GET['presentation_id'] ?? 0);
$session = null;
$commandConsoleData = null;
$commandConsoleError = null;
$moduleOverview = null;

if ($sessionId > 0) {
    $stmt = $db->prepare("
        SELECT ps.*, pf.title, pf.file_path, pf.file_name, pf.file_type, sub.subject_name, sub.subject_code, sec.name as section_name,
               cr.room_number, cr.classroom_name, t.start_time, t.end_time, t.day_of_week
        FROM presentation_sessions ps
        JOIN presentation_files pf ON ps.presentation_id = pf.id
        JOIN subjects sub ON ps.subject_id = sub.id
        JOIN sections sec ON ps.section_id = sec.id
        LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
        LEFT JOIN timetables t ON ps.timetable_id = t.id
        WHERE ps.id = ? AND ps.faculty_id = ?
    ");
    $stmt->execute([$sessionId, $facultyId]);
    $session = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($timetableIdParam > 0 && $sessionId === 0) {
    try {
        $commandConsoleData = LiveClassroomCommandService::getCommandConsoleData($timetableIdParam, $user);
    } catch (Exception $e) {
        $commandConsoleError = $e->getMessage();
    }
} elseif (!$session && $viewMode !== 'overview') {
    $stmt = $db->prepare("
        SELECT ps.*, pf.title, pf.file_path, pf.file_name, pf.file_type, sub.subject_name, sub.subject_code, sec.name as section_name,
               cr.room_number, cr.classroom_name, t.start_time, t.end_time, t.day_of_week
        FROM presentation_sessions ps
        JOIN presentation_files pf ON ps.presentation_id = pf.id
        JOIN subjects sub ON ps.subject_id = sub.id
        JOIN sections sec ON ps.section_id = sec.id
        LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
        LEFT JOIN timetables t ON ps.timetable_id = t.id
        WHERE ps.faculty_id = ? AND ps.status IN ('active', 'paused')
        ORDER BY ps.started_at DESC LIMIT 1
    ");
    $stmt->execute([$facultyId]);
    $session = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$session && !$commandConsoleData) {
    $moduleOverview = LiveClassroomCommandService::getFacultyModuleOverview($facultyId, $user);
}

// Check if launched from an approved classroom booking
$bookingIdParam = (int)($_GET['booking_id'] ?? 0);
$linkedBooking = null;
$bookingNotice = null;

if ($bookingIdParam > 0) {
    $bStmt = $db->prepare("
        SELECT b.*, c.classroom_name, c.room_number, sec.name as section_name
        FROM classroom_bookings b
        JOIN classrooms c ON b.classroom_id = c.id
        LEFT JOIN sections sec ON b.section_id = sec.id
        WHERE b.id = ? AND b.requested_by = ?
    ");
    $bStmt->execute([$bookingIdParam, $facultyId]);
    $linkedBooking = $bStmt->fetch(PDO::FETCH_ASSOC);

    if ($linkedBooking) {
        if ($linkedBooking['status'] !== 'approved') {
            $bookingNotice = [
                'type' => 'danger',
                'msg'  => "Notice: Booking #BK-{$linkedBooking['id']} is currently '{$linkedBooking['status']}'. An interactive classroom session can only be initiated for approved bookings."
            ];
        } else {
            // Check if active session already exists for this booking
            $sStmt = $db->prepare("
                SELECT ps.*, pf.title, pf.file_path, pf.file_name, pf.file_type, sub.subject_name, sub.subject_code, sec.name as section_name,
                       cr.room_number, cr.classroom_name
                FROM presentation_sessions ps
                JOIN presentation_files pf ON ps.presentation_id = pf.id
                JOIN subjects sub ON ps.subject_id = sub.id
                JOIN sections sec ON ps.section_id = sec.id
                LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
                WHERE ps.booking_id = ? AND ps.faculty_id = ? AND ps.status IN ('active', 'paused')
                ORDER BY ps.id DESC LIMIT 1
            ");
            $sStmt->execute([$bookingIdParam, $facultyId]);
            $existingSession = $sStmt->fetch(PDO::FETCH_ASSOC);

            if ($existingSession) {
                $session = $existingSession;
            } elseif (!$session) {
                require_once __DIR__ . '/../services/ClassroomService.php';
                try {
                    $presId = (int)$db->query("SELECT id FROM presentation_files WHERE faculty_id = {$facultyId} ORDER BY id DESC LIMIT 1")->fetchColumn();
                    if (!$presId) {
                        $presId = (int)$db->query("SELECT id FROM presentation_files ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
                    }
                    $subId = (int)$db->query("SELECT id FROM subjects WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1;
                    $secId = (int)($linkedBooking['section_id'] ?: ($db->query("SELECT id FROM sections ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1));

                    $startRes = ClassroomService::startSession(
                        $facultyId,
                        null,
                        $presId,
                        $subId,
                        $secId,
                        (int)$linkedBooking['classroom_id'],
                        $bookingIdParam
                    );
                    $newId = (int)$startRes['session_id'];

                    $loadStmt = $db->prepare("
                        SELECT ps.*, pf.title, pf.file_path, pf.file_name, pf.file_type, sub.subject_name, sub.subject_code, sec.name as section_name,
                               cr.room_number, cr.classroom_name
                        FROM presentation_sessions ps
                        JOIN presentation_files pf ON ps.presentation_id = pf.id
                        JOIN subjects sub ON ps.subject_id = sub.id
                        JOIN sections sec ON ps.section_id = sec.id
                        LEFT JOIN classrooms cr ON ps.classroom_id = cr.id
                        WHERE ps.id = ?
                    ");
                    $loadStmt->execute([$newId]);
                    $session = $loadStmt->fetch(PDO::FETCH_ASSOC);
                } catch (Exception $e) {
                    $bookingNotice = ['type' => 'warning', 'msg' => 'Could not auto-start booking session: ' . $e->getMessage()];
                }
            }
        }
    }
}

// If user requested a specific presentation via ?presentation_id=, switch the active session to it
if ($session && $presentationIdParam > 0 && (int)$session['presentation_id'] !== $presentationIdParam) {
    require_once __DIR__ . '/../services/ClassroomService.php';
    try {
        $updatedState = ClassroomService::switchDeck((int)$session['id'], $facultyId, $presentationIdParam);
        $session['presentation_id'] = $presentationIdParam;
        $session['title']           = $updatedState['title'];
        $session['file_path']       = $updatedState['file_path'];
        $session['file_name']       = $updatedState['file_name'];
        $session['file_type']       = $updatedState['file_type'];
        $session['total_slides']    = $updatedState['total_slides'];
        $session['current_slide']   = 1;
    } catch (Exception $e) {
        // Fallback to existing session
    }
}

// Available slide decks for switching
$availableDecks = [];
$facultySubjects = [];
if ($session) {
    $deckStmt = $db->prepare("
        SELECT pf.*, s.subject_code, s.subject_name 
        FROM presentation_files pf
        LEFT JOIN subjects s ON pf.subject_id = s.id
        WHERE pf.faculty_id = ?
        ORDER BY pf.id DESC
    ");
    $deckStmt->execute([$facultyId]);
    $availableDecks = $deckStmt->fetchAll(PDO::FETCH_ASSOC);

    $subStmt = $db->prepare("SELECT DISTINCT s.id, s.subject_name, s.subject_code FROM subjects s JOIN timetables t ON t.subject_id = s.id WHERE t.faculty_id = ?");
    $subStmt->execute([$facultyId]);
    $facultySubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($facultySubjects)) {
        $facultySubjects = $db->query("SELECT id, subject_name, subject_code FROM subjects ORDER BY subject_name ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<style></style>

<link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/css/classroom-interactive.css?v=<?= time() ?>">

<?php if (!empty($bookingNotice)): ?>
    <div class="alert alert-<?= $bookingNotice['type'] ?> border-0 shadow-sm p-3 mb-4 rounded-3 d-flex align-items-center gap-2">
        <i class="bi bi-info-circle-fill fs-5"></i>
        <span><?= htmlspecialchars($bookingNotice['msg']) ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($commandConsoleError)): ?>
    <div class="alert alert-danger border-0 shadow-sm p-3 mb-4 rounded-3 d-flex align-items-center justify-content-between gap-2">
        <div><i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($commandConsoleError) ?></div>
        <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php?view=overview" class="btn btn-sm btn-outline-danger">Back to Live Classroom</a>
    </div>
<?php endif; ?>

<?php if ($commandConsoleData):
    $tt = $commandConsoleData['timetable'];
    $existingTcs = $commandConsoleData['existing_session'];
    $gpsReady = $commandConsoleData['gps_ready'];
?>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
        <div>
            <span class="badge bg-primary-subtle text-primary fw-bold text-uppercase mb-1">Class Command Console</span>
            <h2 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($tt['subject_name']) ?> (<?= htmlspecialchars($tt['subject_code']) ?>)</h2>
            <p class="text-muted small mb-0">Select Physical Class or Live Classroom for this scheduled timetable period.</p>
        </div>
        <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php?view=overview" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back to Live Classroom
        </a>
    </div>

    <!-- Selected Timetable Details -->
    <div class="card card-custom p-4 mb-4 border-0 shadow-sm">
        <div class="row g-3">
            <div class="col-6 col-md-3"><small class="text-muted d-block">Assigned Staff</small><strong><?= htmlspecialchars($tt['staff_name']) ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Program / Section</small><strong><?= htmlspecialchars($tt['program_name']) ?> &bull; Sec <?= htmlspecialchars($tt['section_name']) ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Year / Semester</small><strong><?= htmlspecialchars($tt['academic_year_name'] ?? 'Current') ?> &bull; <?= htmlspecialchars($tt['semester_name'] ?? '-') ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Classroom</small><strong><?= htmlspecialchars($tt['classroom_name'] ?: $tt['room_number']) ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Date</small><strong><?= htmlspecialchars($commandConsoleData['session_date']) ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Period</small><strong>Period <?= (int)$tt['period_number'] ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Scheduled Time</small><strong class="font-mono"><?= date('h:i A', strtotime($tt['start_time'])) ?> – <?= date('h:i A', strtotime($tt['end_time'])) ?></strong></div>
            <div class="col-6 col-md-3"><small class="text-muted d-block">Classroom GPS</small>
                <?php if ($gpsReady): ?>
                    <span class="badge bg-success-subtle text-success border border-success"><i class="bi bi-geo-alt-fill me-1"></i>Verified (<?= (int)$tt['allowed_radius'] ?>m)</span>
                <?php else: ?>
                    <span class="badge bg-danger-subtle text-danger border border-danger">GPS Not Configured</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($existingTcs && in_array($existingTcs['session_status'], ['CREATED','READY','ACTIVE','PAUSED'], true)): ?>
        <div class="alert alert-info border-0 shadow-sm p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-1">Active <?= htmlspecialchars($existingTcs['class_type']) ?> Session Already Running</h5>
                <p class="mb-0 small">Status: <strong><?= htmlspecialchars($existingTcs['session_status']) ?></strong>
                <?php if (!empty($existingTcs['live_pin'])): ?> &bull; Live PIN: <strong class="font-mono"><?= htmlspecialchars($existingTcs['live_pin']) ?></strong><?php endif; ?>
                <?php if (!empty($existingTcs['physical_pin'])): ?> &bull; Physical PIN: <strong class="font-mono"><?= htmlspecialchars($existingTcs['physical_pin']) ?></strong><?php endif; ?>
                </p>
            </div>
            <?php if ($existingTcs['class_type'] === 'LIVE_CLASSROOM' && !empty($existingTcs['live_class_session_id'])): ?>
                <a href="/faculty/start-classroom.php?session_id=<?= (int)$existingTcs['live_class_session_id'] ?>" class="btn btn-primary fw-semibold">
                    <i class="bi bi-broadcast me-1"></i>Open Live Control Panel
                </a>
            <?php else: ?>
                <a href="/faculty/attendance.php?timetable_id=<?= (int)$tt['id'] ?>" class="btn btn-primary fw-semibold">
                    <i class="bi bi-qr-code me-1"></i>Manage Physical Attendance
                </a>
            <?php endif; ?>
        </div>
        <?php if ($existingTcs['class_type'] === 'PHYSICAL' && !empty($existingTcs['attendance_session_id'])): ?>
        <div id="physicalClassLivePanel" class="card card-custom p-4 mb-4 border-0 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                <div>
                    <span class="badge bg-success mb-1">PHYSICAL CLASS ACTIVE</span>
                    <h5 class="fw-bold text-dark mb-0">Dynamic QR &amp; 4-Digit Attendance PIN</h5>
                </div>
                <div class="d-flex gap-2">
                    <a href="/faculty/attendance.php?timetable_id=<?= (int)$tt['id'] ?>" class="btn btn-outline-primary btn-sm">Open Full Attendance Sheet</a>
                    <button type="button" class="btn btn-danger btn-sm fw-semibold" onclick="endPhysicalClassSession(<?= (int)$existingTcs['attendance_session_id'] ?>, <?= (int)$tt['id'] ?>)">
                        <i class="bi bi-stop-circle-fill me-1"></i>End Session
                    </button>
                </div>
            </div>
            <div class="row g-4 align-items-center">
                <div class="col-md-4 text-center">
                    <div id="physicalQrBox" class="d-inline-block p-3 bg-white border rounded-3 shadow-sm mb-2"></div>
                    <div class="small text-muted">Scan QR inside classroom perimeter</div>
                </div>
                <div class="col-md-4 text-center">
                    <div class="p-4 bg-dark text-white rounded-3">
                        <div class="small text-white-50 text-uppercase">4-Digit Attendance PIN</div>
                        <div id="physicalPinDisplay" class="display-3 fw-bold font-mono text-warning my-2"><?= htmlspecialchars($existingTcs['physical_pin'] ?? '----') ?></div>
                        <div class="small text-white-50">GPS Radius: <?= (int)$tt['allowed_radius'] ?>m</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <h6 class="fw-bold text-dark mb-2">Live Physical Attendance Feed</h6>
                    <div id="physicalLiveFeed" class="border rounded p-3 bg-light small text-muted" style="max-height: 220px; overflow-y: auto;">
                        Loading live attendance...
                    </div>
                </div>
            </div>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const qrBox = document.getElementById('physicalQrBox');
            if (qrBox && typeof QRCode !== 'undefined') {
                const qrPayload = <?= json_encode(json_encode([
                    'session_id' => (int)$existingTcs['attendance_session_id'],
                    'token'      => $existingTcs['qr_token'] ?? '',
                    'pin'        => $existingTcs['physical_pin'] ?? '',
                ])) ?>;
                new QRCode(qrBox, { text: qrPayload, width: 170, height: 170 });
            }
            if (typeof pollPhysicalAttendance === 'function') {
                pollPhysicalAttendance(<?= (int)$existingTcs['attendance_session_id'] ?>);
            }
        });
        </script>
        <?php endif; ?>
    <?php else: ?>
        <!-- Two Large Action Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card card-custom p-4 h-100 border-0 shadow-sm" style="border-top: 4px solid #0284c7 !important;">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-info-subtle text-info rounded-3 p-3"><i class="bi bi-qr-code-scan fs-3"></i></div>
                        <div>
                            <span class="badge bg-info-subtle text-info">Option A</span>
                            <h4 class="fw-bold text-dark mb-0">Physical Class</h4>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Conduct in-person classroom attendance with dynamic rotating QR code, 4-digit attendance PIN, and server-side Haversine GPS perimeter verification.</p>
                    <ul class="small text-secondary mb-4">
                        <li>Validates timetable &amp; classroom availability</li>
                        <li>Generates dynamic QR code + 4-digit PIN</li>
                        <li>Tracks student GPS &amp; attendance in real time</li>
                    </ul>
                    <button type="button" id="btnStartPhysicalClass" class="btn btn-info text-white fw-bold py-2 mt-auto" onclick="launchCommandConsoleAction('start_physical', <?= (int)$tt['id'] ?>)" <?= !$gpsReady ? 'disabled' : '' ?>>
                        <i class="bi bi-play-circle-fill me-1"></i>Start Physical Class
                    </button>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card card-custom p-4 h-100 border-0 shadow-sm" style="border-top: 4px solid #4f46e5 !important;">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-primary-subtle text-primary rounded-3 p-3"><i class="bi bi-broadcast-pin fs-3"></i></div>
                        <div>
                            <span class="badge bg-primary-subtle text-primary">Option B</span>
                            <h4 class="fw-bold text-dark mb-0">Live Classroom</h4>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Launch an interactive online/hybrid Live Classroom with 6-digit PIN, student entry approval, live presentation sync, GPS verification, and 3-strike monitoring.</p>
                    <ul class="small text-secondary mb-4">
                        <li>Generates unique 6-digit PIN &amp; entry approval queue</li>
                        <li>Enables PPT/PPTX/PDF presentation &amp; slide sync</li>
                        <li>Automatic participation &amp; attendance calculation on End</li>
                    </ul>
                    <button type="button" id="btnCreateLiveClassroom" class="btn btn-primary fw-bold py-2 mt-auto" onclick="launchCommandConsoleAction('create_live', <?= (int)$tt['id'] ?>)" <?= !$gpsReady ? 'disabled' : '' ?>>
                        <i class="bi bi-broadcast me-1"></i>Create Live Classroom
                    </button>
                </div>
            </div>
        </div>

        <!-- Physical Class Live Panel (Shown immediately after clicking Start Physical Class) -->
        <div id="physicalClassLivePanel" class="card card-custom p-4 mb-4 border-0 shadow-sm d-none">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                <div>
                    <span class="badge bg-success mb-1">PHYSICAL CLASS ACTIVE</span>
                    <h5 class="fw-bold text-dark mb-0">Dynamic QR &amp; 4-Digit Attendance PIN</h5>
                </div>
                <div class="d-flex gap-2">
                    <a href="/faculty/attendance.php?timetable_id=<?= (int)$tt['id'] ?>" class="btn btn-outline-primary btn-sm">Open Full Attendance Sheet</a>
                    <button type="button" id="btnEndPhysicalLive" class="btn btn-danger btn-sm fw-semibold d-none">
                        <i class="bi bi-stop-circle-fill me-1"></i>End Session
                    </button>
                </div>
            </div>
            <div class="row g-4 align-items-center">
                <div class="col-md-4 text-center">
                    <div id="physicalQrBox" class="d-inline-block p-3 bg-white border rounded-3 shadow-sm mb-2"></div>
                    <div class="small text-muted">Scan QR inside classroom perimeter</div>
                </div>
                <div class="col-md-4 text-center">
                    <div class="p-4 bg-dark text-white rounded-3">
                        <div class="small text-white-50 text-uppercase">4-Digit Attendance PIN</div>
                        <div id="physicalPinDisplay" class="display-3 fw-bold font-mono text-warning my-2">----</div>
                        <div class="small text-white-50">GPS Radius: <?= (int)$tt['allowed_radius'] ?>m</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <h6 class="fw-bold text-dark mb-2">Live Physical Attendance Feed</h6>
                    <div id="physicalLiveFeed" class="border rounded p-3 bg-light small text-muted" style="max-height: 220px; overflow-y: auto;">
                        Waiting for students to scan QR or enter 4-digit PIN...
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script>
    async function launchCommandConsoleAction(action, timetableId) {
        const btn = document.getElementById(action === 'start_physical' ? 'btnStartPhysicalClass' : 'btnCreateLiveClassroom');
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Starting...'; }
        try {
            const res = await EduSync.api('/api/classroom/command-console.php', 'POST', {
                action: action,
                timetable_id: timetableId
            });
            if (!res.success) {
                EduSync.toast(res.message || 'Action failed.', 'danger');
                if (btn) { btn.disabled = false; btn.textContent = action === 'start_physical' ? 'Start Physical Class' : 'Create Live Classroom'; }
                return;
            }
            if (action === 'create_live') {
                EduSync.toast('Live Classroom created! Opening Control Panel...', 'success');
                window.location.href = (window.APP_BASE || '') + '/faculty/start-classroom.php?session_id=' + res.data.session_id;
                return;
            }
            // Show Physical Class QR + 4-Digit PIN
            EduSync.toast('Physical class started! QR & 4-digit PIN active.', 'success');
            const panel = document.getElementById('physicalClassLivePanel');
            panel.classList.remove('d-none');
            document.getElementById('physicalPinDisplay').textContent = res.data.pin_code;
            const qrBox = document.getElementById('physicalQrBox');
            qrBox.innerHTML = '';
            if (typeof QRCode !== 'undefined') {
                new QRCode(qrBox, { text: res.data.qr_payload, width: 170, height: 170 });
            }
            const endBtn = document.getElementById('btnEndPhysicalLive');
            if (endBtn) {
                endBtn.classList.remove('d-none');
                endBtn.onclick = () => endPhysicalClassSession(res.data.attendance_session_id, timetableId);
            }
            pollPhysicalAttendance(res.data.attendance_session_id);
        } catch (e) {
            EduSync.toast('Request failed: ' + e.message, 'danger');
            if (btn) { btn.disabled = false; }
        }
    }

    async function endPhysicalClassSession(attSessionId, timetableId) {
        if (!confirm('Are you sure you want to end this physical class session?')) return;
        try {
            const res = await EduSync.api('/api/attendance/end-session.php', 'POST', { session_id: attSessionId });
            if (res.success) {
                EduSync.toast('Physical class session ended!', 'success');
                setTimeout(() => {
                    window.location.href = (window.APP_BASE || '') + '/faculty/attendance.php?timetable_id=' + timetableId;
                }, 600);
            } else {
                EduSync.toast(res.message || 'Could not end session.', 'danger');
            }
        } catch (e) {
            EduSync.toast('Error ending session: ' + e.message, 'danger');
        }
    }

    function pollPhysicalAttendance(attSessionId) {
        const load = async () => {
            try {
                const res = await EduSync.api('/api/attendance/status.php?session_id=' + attSessionId);
                const feed = document.getElementById('physicalLiveFeed');
                if (!feed) return;
                if (res.success && res.data) {
                    const list = Array.isArray(res.data.attendees) ? res.data.attendees : (Array.isArray(res.data.records) ? res.data.records : []);
                    if (list.length === 0) {
                        feed.innerHTML = '<span class="text-muted">No students marked yet.</span>';
                    } else {
                        feed.innerHTML = list.map(r => `
                            <div class="d-flex justify-content-between align-items-center border-bottom py-1">
                                <div>
                                    <strong class="text-dark">${r.student_name || r.register_number}</strong>
                                    ${r.marked_at_formatted ? `<small class="text-muted ms-1 font-mono">${r.marked_at_formatted}</small>` : ''}
                                </div>
                                <span class="badge bg-success">${r.attendance_status || 'Present'}</span>
                            </div>
                        `).join('');
                    }
                } else {
                    feed.innerHTML = '<span class="text-muted">No students marked yet.</span>';
                }
            } catch (e) {
                const feed = document.getElementById('physicalLiveFeed');
                if (feed) feed.innerHTML = '<span class="text-danger">Unable to load live attendance.</span>';
            }
        };
        load();
        setInterval(load, 5000);
    }
    </script>

<?php elseif (!$session && $moduleOverview): ?>
    <!-- Mode 1: Live Classroom Module Interface -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="fw-bold text-dark mb-1"><i class="bi bi-broadcast-pin text-primary me-2"></i>Live Classroom</h2>
            <p class="text-muted mb-0">Create online sessions, manage PINs, presentations and student entry.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!empty($moduleOverview['upcoming_periods'])): ?>
                <a href="/faculty/start-classroom.php?timetable_id=<?= (int)$moduleOverview['upcoming_periods'][0]['id'] ?>" class="btn btn-primary btn-sm fw-semibold px-3">
                    <i class="bi bi-play-circle-fill me-1"></i>Start Class
                </a>
            <?php endif; ?>
            <a href="<?= APP_BASE_PATH ?>/faculty/attendance.php" class="btn btn-outline-primary btn-sm fw-semibold px-3">
                <i class="bi bi-file-earmark-bar-graph me-1"></i>View Attendance Reports
            </a>
            <a href="<?= APP_BASE_PATH ?>/faculty/presentation.php" class="btn btn-outline-secondary btn-sm px-3">
                <i class="bi bi-file-slides me-1"></i>Presentations
            </a>
        </div>
    </div>

    <!-- Attendance Summary Strip -->
    <?php $attSum = $moduleOverview['attendance_summary']; ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 border-0 shadow-sm">
                <small class="text-muted">Today's Periods</small>
                <div class="fs-4 fw-bold text-dark"><?= count($moduleOverview['today_periods']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 border-0 shadow-sm">
                <small class="text-muted">Present Today</small>
                <div class="fs-4 fw-bold text-success"><?= (int)$attSum['present_count'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 border-0 shadow-sm">
                <small class="text-muted">Absent Today</small>
                <div class="fs-4 fw-bold text-danger"><?= (int)$attSum['absent_count'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 border-0 shadow-sm">
                <small class="text-muted">Pending Review</small>
                <div class="fs-4 fw-bold text-warning"><?= (int)$attSum['pending_count'] ?></div>
            </div>
        </div>
    </div>

    <!-- Active Live Classroom Sessions -->
    <?php if (!empty($moduleOverview['active_sessions'])): ?>
    <div class="card card-custom p-4 mb-4 border-0 shadow-sm" style="border-left: 4px solid #10b981 !important;">
        <h5 class="fw-bold text-dark mb-3"><i class="bi bi-record-circle-fill text-success me-2"></i>Active Live Classroom Sessions</h5>
        <div class="row g-3">
            <?php foreach ($moduleOverview['active_sessions'] as $as): ?>
            <div class="col-md-6">
                <div class="border rounded-3 p-3 d-flex justify-content-between align-items-center gap-2 bg-light">
                    <div>
                        <span class="badge bg-success mb-1"><?= strtoupper($as['status']) ?> &bull; PIN: <?= htmlspecialchars($as['session_code']) ?></span>
                        <div class="fw-bold text-dark"><?= htmlspecialchars($as['subject_name']) ?> (<?= htmlspecialchars($as['subject_code']) ?>)</div>
                        <small class="text-muted">Sec <?= htmlspecialchars($as['section_name']) ?> &bull; <?= htmlspecialchars($as['classroom_name'] ?: $as['room_number'] ?: 'Virtual') ?></small>
                    </div>
                    <a href="/faculty/start-classroom.php?session_id=<?= (int)$as['id'] ?>" class="btn btn-success btn-sm fw-semibold text-nowrap">Open Control Panel</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Today's Timetable Period Cards -->
    <h5 class="fw-bold text-dark mb-3"><i class="bi bi-calendar-day text-primary me-2"></i>Today's Timetable (<?= htmlspecialchars($moduleOverview['day_name']) ?>, <?= htmlspecialchars($moduleOverview['date']) ?>)</h5>
    <?php if (empty($moduleOverview['today_periods'])): ?>
        <div class="card card-custom p-4 text-center text-muted mb-4 border-0 shadow-sm">
            No timetable periods scheduled for today. You can still manage slides in <a href="<?= APP_BASE_PATH ?>/faculty/presentation.php">Presentations</a>.
        </div>
    <?php else: ?>
        <div class="row g-3 mb-4">
            <?php foreach ($moduleOverview['today_periods'] as $tp):
                $st = $tp['effective_status'];
                $badgeCls = match ($st) {
                    'ACTIVE', 'LIVE'       => 'bg-success',
                    'PAUSED'               => 'bg-warning text-dark',
                    'ATTENDANCE_FINALIZED' => 'bg-primary',
                    'ENDED'                => 'bg-secondary',
                    default                => 'bg-light text-dark border',
                };
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="card card-custom p-3 h-100 border-0 shadow-sm d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-primary-subtle text-primary fw-bold">Period <?= (int)$tp['period_number'] ?> &bull; <?= htmlspecialchars($moduleOverview['date']) ?></span>
                        <span class="badge <?= $badgeCls ?>"><?= htmlspecialchars($st) ?></span>
                    </div>
                    <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($tp['subject_name']) ?> <small class="text-muted">(<?= htmlspecialchars($tp['subject_code']) ?>)</small></h6>
                    <div class="small text-muted mb-2">
                        <div><i class="bi bi-clock me-1"></i><?= date('h:i A', strtotime($tp['start_time'])) ?> – <?= date('h:i A', strtotime($tp['end_time'])) ?></div>
                        <div><i class="bi bi-mortarboard me-1"></i><?= htmlspecialchars($tp['program_name']) ?> &bull; <?= htmlspecialchars($tp['academic_year_name'] ?? 'AY') ?> &bull; <?= htmlspecialchars($tp['semester_name'] ?? 'Sem') ?> &bull; Sec <?= htmlspecialchars($tp['section_name']) ?></div>
                        <div><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($tp['classroom_name'] ?: $tp['room_number']) ?> &bull; Staff: <?= htmlspecialchars($tp['staff_name']) ?></div>
                    </div>
                    <div class="mt-auto pt-2 border-top d-flex gap-2">
                        <?php if ($tp['class_type'] === 'LIVE_CLASSROOM' && !empty($tp['live_class_session_id']) && in_array($st, ['ACTIVE','PAUSED','ENDED','ATTENDANCE_FINALIZED'], true)): ?>
                            <a href="/faculty/start-classroom.php?session_id=<?= (int)$tp['live_class_session_id'] ?><?= in_array($st, ['ENDED','ATTENDANCE_FINALIZED'], true) ? '&attendance_summary=1' : '' ?>" class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                                <?= in_array($st, ['ENDED','ATTENDANCE_FINALIZED'], true) ? 'View Attendance Report' : 'Open Control Panel' ?>
                            </a>
                        <?php elseif ($tp['class_type'] === 'PHYSICAL' && in_array($st, ['ENDED','ATTENDANCE_FINALIZED'], true)): ?>
                            <a href="/faculty/attendance.php?timetable_id=<?= (int)$tp['id'] ?>" class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                                View Attendance Report
                            </a>
                        <?php else: ?>
                            <a href="/faculty/start-classroom.php?timetable_id=<?= (int)$tp['id'] ?>" class="btn btn-primary btn-sm w-100 fw-semibold">
                                <i class="bi bi-terminal me-1"></i>Open Class Command Console
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Upcoming & Completed Summary -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card card-custom p-3 border-0 shadow-sm h-100">
                <h6 class="fw-bold text-dark mb-2"><i class="bi bi-hourglass-split text-info me-1"></i>Upcoming Periods (<?= count($moduleOverview['upcoming_periods']) ?>)</h6>
                <?php if (empty($moduleOverview['upcoming_periods'])): ?>
                    <p class="small text-muted mb-0">No upcoming periods remaining today.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-0">
                        <?php foreach ($moduleOverview['upcoming_periods'] as $up): ?>
                            <li class="py-1 border-bottom d-flex justify-content-between">
                                <span>P<?= (int)$up['period_number'] ?>: <?= htmlspecialchars($up['subject_name']) ?> (Sec <?= htmlspecialchars($up['section_name']) ?>)</span>
                                <span class="font-mono text-muted"><?= date('h:i A', strtotime($up['start_time'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card card-custom p-3 border-0 shadow-sm h-100">
                <h6 class="fw-bold text-dark mb-2"><i class="bi bi-check2-circle text-success me-1"></i>Completed Classes (<?= count($moduleOverview['completed_classes']) ?>)</h6>
                <?php if (empty($moduleOverview['completed_classes'])): ?>
                    <p class="small text-muted mb-0">No classes completed yet today.</p>
                <?php else: ?>
                    <ul class="list-unstyled small mb-0">
                        <?php foreach ($moduleOverview['completed_classes'] as $cc): ?>
                            <li class="py-1 border-bottom d-flex justify-content-between">
                                <span>P<?= (int)$cc['period_number'] ?>: <?= htmlspecialchars($cc['subject_name']) ?> (<?= htmlspecialchars($cc['class_type'] ?? '') ?>)</span>
                                <span class="badge bg-success-subtle text-success"><?= htmlspecialchars($cc['effective_status']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>

<?php $isSessionEnded = (($session['status'] ?? '') === 'ended'); ?>
<!-- Top Bar: Subject, Class, Faculty, Telemetry & Joining Pin -->
<div class="card classroom-telemetry-bar p-3 p-md-4 mb-4 border-0">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <?php if ($isSessionEnded): ?>
                    <span class="badge bg-secondary d-inline-flex align-items-center gap-1" id="session-status-badge">
                        <i class="bi bi-stop-circle-fill"></i>Session Ended
                    </span>
                <?php else: ?>
                    <span class="badge bg-success d-inline-flex align-items-center gap-1" id="session-status-badge">
                        <span class="pulse-beacon pulse-beacon-success"></span>Live Broadcasting
                    </span>
                <?php endif; ?>
                <?php if (!empty($session['booking_id'])): ?>
                    <span class="badge bg-warning text-dark">
                        <i class="bi bi-calendar2-check-fill me-1"></i>Approved Booking (#BK-<?= (int)$session['booking_id'] ?>)
                    </span>
                <?php endif; ?>
                <span class="badge bg-white text-dark border">
                    <?= htmlspecialchars($session['subject_code'] ?? 'Class') ?> &bull; Section <?= htmlspecialchars($session['section_name'] ?? 'General') ?>
                </span>
                <span class="badge bg-white text-dark border">
                    <i class="bi bi-geo-alt-fill text-danger me-1"></i><?= htmlspecialchars($session['room_number'] ?: 'Virtual Room') ?>
                </span>
                <span class="badge bg-warning text-dark font-mono badge-hand" style="display:none;">
                    🙋 <span id="hands-raised-count">0</span> Hands Raised
                </span>
            </div>
            <h3 class="fw-bold text-white mb-0"><?= htmlspecialchars($session['title']) ?></h3>
            <?php if ($isSessionEnded): ?>
                <small class="text-white-50">Instructor: <?= htmlspecialchars($user['name'] ?? $user['username'] ?? 'Faculty Instructor') ?> &bull; Closed at <strong class="text-white font-mono"><?= !empty($session['ended_at']) ? date('h:i A', strtotime($session['ended_at'])) : date('h:i A') ?></strong></small>
            <?php else: ?>
                <small class="text-white-50">Instructor: <?= htmlspecialchars($user['name'] ?? $user['username'] ?? 'Faculty Instructor') ?> &bull; Session Duration: <strong class="text-white font-mono" id="session-duration-timer">00:00</strong></small>
            <?php endif; ?>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-3">
            <?php if ($isSessionEnded): ?>
                <span class="badge bg-white bg-opacity-10 text-white-50 border border-white border-opacity-25 font-mono px-3 py-2">
                    PIN: <?= htmlspecialchars($session['session_code']) ?> (Closed)
                </span>
                <a href="<?= APP_BASE_PATH ?>/faculty/presentation.php" class="btn btn-primary btn-sm py-2 px-3 fw-semibold">
                    <i class="bi bi-broadcast me-1"></i>Start New Classroom
                </a>
                <a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="btn btn-outline-light btn-sm py-2 px-3 fw-semibold">
                    <i class="bi bi-grid-1x2 me-1"></i>Dashboard
                </a>
            <?php else: ?>
                <!-- 6-Digit Join PIN Box -->
                <div class="bg-white bg-opacity-10 border border-white border-opacity-25 rounded-3 px-3 py-2 text-center">
                    <small class="text-white-50 d-block text-uppercase fw-bold" style="font-size:0.65rem; letter-spacing:0.05em;">Student Join PIN</small>
                    <div class="font-mono fw-extrabold fs-2 text-warning" id="session-code-display"><?= htmlspecialchars($session['session_code']) ?></div>
                    <button type="button" class="btn btn-link text-white-50 p-0 small text-decoration-none" style="font-size:0.7rem;" onclick="regenerateLivePin(<?= (int)$session['id'] ?>)">
                        <i class="bi bi-arrow-repeat me-1"></i>Regenerate PIN
                    </button>
                </div>

                <!-- Live Connected Viewers -->
                <div class="bg-white bg-opacity-10 border border-white border-opacity-25 rounded-3 px-3 py-2 text-center">
                    <small class="text-white-50 d-block text-uppercase fw-bold" style="font-size:0.65rem; letter-spacing:0.05em;">Connected</small>
                    <div class="font-mono fw-extrabold fs-2 text-success" id="connected-students-count">0</div>
                </div>
                <!-- Switch Slide Deck Modal Trigger -->
                <button class="btn btn-outline-warning btn-sm py-2 px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#switchDeckModal">
                    <i class="bi bi-collection-play me-1"></i>Switch Deck
                </button>

                <!-- Join QR Modal Trigger -->
                <button class="btn btn-outline-light btn-sm py-2 px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#joinQRModal">
                    <i class="bi bi-qr-code me-1"></i>Join QR
                </button>

                <!-- Quick Period Attendance Session Launcher -->
                <button class="btn btn-primary btn-sm py-2 px-3 fw-semibold" onclick="window.facultyClassroom.openPeriodAttendance()">
                    <i class="bi bi-calendar-check-fill me-1"></i>Launch Attendance
                </button>

                <!-- Pause / Resume & End Session Controls -->
                <button class="btn btn-outline-warning btn-sm py-2 px-3 fw-semibold" onclick="window.facultyClassroom.togglePause()" title="Pause/Resume Broadcast">
                    <i class="bi bi-pause-fill me-1"></i>Pause
                </button>
                <button class="btn btn-danger btn-sm py-2 px-3 fw-semibold" onclick="window.facultyClassroom.endSession()">
                    <i class="bi bi-stop-circle-fill me-1"></i>End Session
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Attendance Active Banner (Hidden when session ended) -->
<div id="classroom-attendance-banner" class="alert alert-primary border-0 shadow-sm p-3 mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2 <?= (!$isSessionEnded && !empty($session['attendance_session_id'])) ? '' : 'd-none' ?>" style="background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%);">
    <div class="d-flex align-items-center gap-3">
        <span class="p-2 bg-primary text-white rounded-circle"><i class="bi bi-qr-code-scan fs-5"></i></span>
        <div>
            <strong class="text-primary-emphasis d-block">Period Attendance Session Linked &amp; Active</strong>
            <small class="text-dark">Code: <strong class="font-mono text-primary" id="attendance-pin-badge"><?= $session['attendance_session_id'] ?></strong> &bull; Period attendance verified independently via Haversine Geo-Fencing &amp; QR/PIN.</small>
        </div>
    </div>
    <a href="<?= APP_BASE_PATH ?>/faculty/attendance.php" target="_blank" class="btn btn-outline-primary btn-sm fw-semibold">
        <i class="bi bi-box-arrow-up-right me-1"></i>Manage Attendance
    </a>
</div>

<!-- Session Ended Banner -->
<div id="session-ended-reopen-banner" class="alert alert-secondary border-0 shadow-sm p-3 mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2 <?= $isSessionEnded ? '' : 'd-none' ?>">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-check-circle-fill fs-4 text-success"></i>
        <div>
            <strong class="text-dark">This live classroom session has ended and is now closed.</strong>
            <small class="text-muted d-block">Presentation sync and location tracking have stopped. Review automated attendance and participation logs below.</small>
        </div>
    </div>
</div>

<?php if (!$isSessionEnded): ?>
<!-- Main Row: Presentation Stage (Left 8) + Tabbed Side Panel (Right 4) -->
<div class="row g-4">
    <!-- Center Left: Presentation & Whiteboard Theatre Stage -->
    <div class="col-lg-8">
        <div class="classroom-theatre-stage mb-3" id="presentation-theatre-wrapper">
            <!-- Stage Display Wrapper -->
            <div class="slide-display-wrapper <?= !empty($session['file_path']) ? 'has-doc-view' : '' ?>" id="slide-stage-card" style="<?= !empty($session['file_path']) ? 'padding: 1.25rem;' : '' ?>">
                <!-- Slide Header Pill -->
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom border-light border-opacity-10 pb-2 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary text-white fw-bold px-3 py-2" id="slide-counter-badge">Slide <?= $session['current_slide'] ?> / <?= $session['total_slides'] ?></span>
                        <span class="badge bg-dark bg-opacity-75 text-light border border-secondary border-opacity-25 px-2 py-2 text-truncate" id="active-deck-name-badge" style="max-width: 280px;" title="<?= htmlspecialchars($session['file_name'] ?? $session['title']) ?>">
                            <i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= htmlspecialchars($session['file_name'] ?? $session['title']) ?>
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <!-- Stage Mode Toggle -->
                        <div class="btn-group btn-group-sm" id="viewModeToggleGroup" style="display: <?= !empty($session['file_path']) ? 'inline-flex' : 'none' ?>;">
                            <button type="button" class="btn btn-outline-light active py-1 px-2 small" id="btn-mode-doc" onclick="window.facultyClassroom.setStageMode('document')">
                                <i class="bi bi-file-earmark-pdf me-1"></i>Document Slide
                            </button>
                            <button type="button" class="btn btn-outline-light py-1 px-2 small" id="btn-mode-notes" onclick="window.facultyClassroom.setStageMode('notes')">
                                <i class="bi bi-journal-text me-1"></i>Teaching Notes
                            </button>
                        </div>
                        <button class="btn btn-sm btn-outline-warning py-1 px-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#switchDeckModal" title="Switch to another uploaded deck">
                            <i class="bi bi-arrow-repeat me-1"></i>Switch
                        </button>
                        <a id="btn-open-doc-tab" href="/<?= htmlspecialchars($session['file_path'] ?? '') ?>" target="_blank" class="btn btn-sm btn-link text-white-50 p-0 text-decoration-none" title="Open Document in New Tab" style="display: <?= !empty($session['file_path']) ? 'inline-block' : 'none' ?>;">
                            <i class="bi bi-box-arrow-up-right"></i>
                        </a>
                        <button class="btn btn-sm btn-link text-white-50 p-0 text-decoration-none" onclick="window.facultyClassroom.toggleZoom('out')" title="Zoom Out"><i class="bi bi-zoom-out"></i></button>
                        <button class="btn btn-sm btn-link text-white-50 p-0 text-decoration-none" onclick="window.facultyClassroom.toggleZoom('in')" title="Zoom In"><i class="bi bi-zoom-in"></i></button>
                        <button class="btn btn-sm btn-link text-white-50 p-0 text-decoration-none ms-1" onclick="window.facultyClassroom.toggleFullscreen()" title="Fullscreen"><i class="bi bi-arrows-fullscreen"></i></button>
                    </div>
                </div>

                <!-- Synchronized Slide Progress Bar -->
                <div class="progress mb-3" style="height: 4px; background: rgba(255,255,255,0.1);">
                    <div id="slide-progress-bar" class="progress-bar bg-primary" role="progressbar" style="width: <?= round(($session['current_slide'] / max(1, $session['total_slides'])) * 100) ?>%;"></div>
                </div>

                <!-- Real Presentation Slide Stage (Animated Slide Movement) -->
                <div id="classroom-doc-wrapper" class="slide-deck-wrapper position-relative" style="display: <?= !empty($session['file_path']) ? 'flex' : 'none' ?>;">
                    <div class="slide-deck-stage" id="slide-deck-stage">
                        <div class="slide-frame-container" id="slide-frame-container">
                            <canvas id="classroom-slide-canvas" class="slide-canvas-card"></canvas>
                            <!-- Overlay Whiteboard Canvas placed directly on top of the slide -->
                            <canvas id="whiteboardCanvas" class="slide-canvas-overlay" style="pointer-events: none;"></canvas>
                        </div>
                        <!-- Slide Loading Spinner -->
                        <div id="slide-render-loading" class="slide-render-loading" style="display:none;">
                            <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                            <span class="text-light small font-mono">Rendering slide...</span>
                        </div>
                    </div>
                </div>

                <!-- Slide Card Content Text (Shown when Notes mode is selected or no PDF) -->
                <div id="classroom-text-slide-wrapper" style="display: <?= !empty($session['file_path']) ? 'none' : 'block' ?>;">
                    <h1 class="slide-card-heading" id="active-slide-title">Loading slide content...</h1>
                    <div class="slide-card-body" id="active-slide-content">Synchronizing presentation deck...</div>
                </div>

                <!-- Slide Notes -->
                <div class="slide-notes-card mt-auto" id="classroom-notes-card" style="display: <?= !empty($session['file_path']) ? 'none' : 'block' ?>;">
                    <strong class="text-warning small d-block mb-1"><i class="bi bi-journal-text me-1"></i>Instructor Notes:</strong>
                    <div class="small text-light text-opacity-80" id="active-slide-notes">Notes for current slide appear here.</div>
                </div>
            </div>

            <!-- Screen Share Video Player (Active when Screen Sharing) -->
            <video id="screenShareVideo" class="screen-share-video" autoplay playsinline muted style="display:none;"></video>

            <!-- Floating Reactions Container -->
            <div id="floating-reactions-box" class="floating-reaction-container"></div>

            <!-- Digital Whiteboard Toolbox (Shown when Whiteboard Mode is on) -->
            <div id="whiteboard-toolbox-panel" class="whiteboard-toolbox m-2 position-absolute top-0 start-50 translate-middle-x" style="display:none;">
                <button type="button" class="btn btn-sm btn-light wb-tool-btn active" id="tool-btn-pen" onclick="window.facultyClassroom.setWbTool('pen')" title="Pen"><i class="bi bi-pencil-fill"></i></button>
                <button type="button" class="btn btn-sm btn-light wb-tool-btn" id="tool-btn-highlighter" onclick="window.facultyClassroom.setWbTool('highlighter')" title="Highlighter"><i class="bi bi-pen-fill text-warning"></i></button>
                <button type="button" class="btn btn-sm btn-light wb-tool-btn" id="tool-btn-eraser" onclick="window.facultyClassroom.setWbTool('eraser')" title="Eraser"><i class="bi bi-eraser-fill"></i></button>
                <div class="vr mx-1"></div>
                <!-- Color Palette -->
                <div class="wb-color-dot active" style="background:#4f46e5;" onclick="window.facultyClassroom.setWbColor('#4f46e5', this)" title="Indigo"></div>
                <div class="wb-color-dot" style="background:#10b981;" onclick="window.facultyClassroom.setWbColor('#10b981', this)" title="Emerald"></div>
                <div class="wb-color-dot" style="background:#f59e0b;" onclick="window.facultyClassroom.setWbColor('#f59e0b', this)" title="Amber"></div>
                <div class="wb-color-dot" style="background:#f43f5e;" onclick="window.facultyClassroom.setWbColor('#f43f5e', this)" title="Rose"></div>
                <div class="wb-color-dot" style="background:#0f172a;" onclick="window.facultyClassroom.setWbColor('#0f172a', this)" title="Black"></div>
                <div class="vr mx-1"></div>
                <!-- Line Width -->
                <select class="form-select form-select-sm" style="width:70px;" onchange="window.facultyClassroom.setWbSize(this.value)">
                    <option value="2">2px</option>
                    <option value="4" selected>4px</option>
                    <option value="8">8px</option>
                    <option value="16">16px</option>
                </select>
                <button type="button" class="btn btn-sm btn-light" onclick="window.facultyClassroom.undoWhiteboard()" title="Undo"><i class="bi bi-arrow-counterclockwise"></i></button>
                <button type="button" class="btn btn-sm btn-light" onclick="window.facultyClassroom.redoWhiteboard()" title="Redo"><i class="bi bi-arrow-clockwise"></i></button>
                <button type="button" class="btn btn-sm btn-light text-danger" onclick="window.facultyClassroom.clearWhiteboardCanvas()" title="Clear Canvas"><i class="bi bi-trash-fill"></i></button>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.facultyClassroom.saveWhiteboardSnapshot()" title="Save Snapshot to Resources"><i class="bi bi-camera-fill me-1"></i>Save</button>
            </div>

            <!-- Slide Thumbnails Drawer (Horizontal Carousel) -->
            <div class="thumbnails-drawer" id="slides-thumbnails-drawer"></div>

            <!-- Theatre Bottom Controls Bar -->
            <div class="theatre-bottom-bar">
                <!-- Slide Nav Controls -->
                <div class="btn-group" role="group">
                    <button class="btn btn-outline-light btn-sm px-2" onclick="window.facultyClassroom.changeSlide('first')" title="First Slide"><i class="bi bi-skip-start-fill"></i></button>
                    <button class="btn btn-outline-light btn-sm px-3" onclick="window.facultyClassroom.changeSlide('prev')" title="Previous Slide"><i class="bi bi-chevron-left me-1"></i>Prev</button>
                    <button class="btn btn-outline-light btn-sm px-3" onclick="window.facultyClassroom.changeSlide('next')" title="Next Slide">Next<i class="bi bi-chevron-right ms-1"></i></button>
                    <button class="btn btn-outline-light btn-sm px-2" onclick="window.facultyClassroom.changeSlide('last')" title="Last Slide"><i class="bi bi-skip-end-fill"></i></button>
                </div>

                <!-- Jump to Slide Selector -->
                <select class="form-select form-select-sm text-bg-dark border-secondary" id="jump-slide-select" style="max-width: 170px;" onchange="window.facultyClassroom.changeSlide('goto', this.value)">
                    <option value="1">Slide 1</option>
                </select>

                <!-- Interactive Features Toggles -->
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-outline-light btn-sm px-3" id="toggle-wb-btn" onclick="window.facultyClassroom.toggleWhiteboardMode()">
                        <i class="bi bi-pen me-1"></i>Whiteboard
                    </button>
                    <button class="btn btn-outline-light btn-sm px-3" id="btn-screen-share" onclick="window.facultyClassroom.toggleScreenShare()">
                        <i class="bi bi-display me-1"></i>Share Screen
                    </button>
                </div>
            </div>
        </div>

        <!-- Active Poll Results Bar Chart (Dynamic) -->
        <div class="card card-custom p-4 mb-4" id="active-poll-card" style="display:none;">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <span class="badge bg-primary-subtle text-primary fw-bold mb-1">Live In-Class Poll Running</span>
                    <h5 class="fw-bold text-dark mb-0" id="poll-display-question">Poll Question</h5>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-secondary font-mono" id="poll-total-votes">0 Responses</span>
                    <button class="btn btn-sm btn-outline-danger" onclick="window.facultyClassroom.closeActivePoll(window.facultyClassroom.currentPollId)">
                        <i class="bi bi-stop-circle me-1"></i>Close Poll
                    </button>
                </div>
            </div>

            <!-- Countdown Bar -->
            <div class="progress mb-3" style="height: 6px;">
                <div id="poll-timer-progress" class="progress-bar bg-warning" role="progressbar" style="width: 100%;"></div>
            </div>

            <!-- Options Breakdown -->
            <div id="poll-options-breakdown"></div>
        </div>
    </div>

    <!-- Right Side: Interactive Tabbed Panel (Doubts, Polls, Chat, Participants, Resources) -->
    <div class="col-lg-4">
        <div class="classroom-side-card shadow-sm">
            <!-- Navigation Tabs -->
            <ul class="nav classroom-nav-tabs" id="classroomTabs" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" id="tab-doubts" data-bs-toggle="tab" data-bs-target="#panel-doubts" type="button">
                        <i class="bi bi-question-circle me-1"></i>Doubts <span class="badge bg-danger rounded-pill ms-1" id="unanswered-questions-badge">0</span>
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" id="tab-polls" data-bs-toggle="tab" data-bs-target="#panel-polls" type="button">
                        <i class="bi bi-pie-chart me-1"></i>Polls
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" id="tab-chat" data-bs-toggle="tab" data-bs-target="#panel-chat" type="button">
                        <i class="bi bi-chat-dots me-1"></i>Chat
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" id="tab-participants" data-bs-toggle="tab" data-bs-target="#panel-participants" type="button">
                        <i class="bi bi-people me-1"></i>Students
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" id="tab-resources" data-bs-toggle="tab" data-bs-target="#panel-resources" type="button">
                        <i class="bi bi-folder2-open me-1"></i>Notes
                    </button>
                </li>
            </ul>

            <!-- Tab Content Panes -->
            <div class="tab-content classroom-tab-content">
                <!-- Pane 1: Doubts & Questions -->
                <div class="tab-pane fade show active" id="panel-doubts">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold text-dark mb-0">Student Doubts Feed</h6>
                        <button class="btn btn-sm btn-link p-0 text-decoration-none" onclick="window.facultyClassroom.loadQuestions()">
                            <i class="bi bi-arrow-repeat me-1"></i>Refresh
                        </button>
                    </div>
                    <div id="faculty-questions-list">
                        <div class="text-center py-4 text-muted small">Loading doubts...</div>
                    </div>
                </div>

                <!-- Pane 2: Live Polls & Quizzes Creator -->
                <div class="tab-pane fade" id="panel-polls">
                    <h6 class="fw-bold text-dark mb-2">Broadcast Interactive Activity</h6>
                    <p class="text-muted small mb-3">Create multiple-choice polls, true/false checks, or scored quiz questions.</p>

                    <form id="createPollForm" onsubmit="event.preventDefault(); handleCreatePollSubmit();">
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Question / Quiz Prompt *</label>
                            <input type="text" class="form-control form-control-sm" name="poll_question" placeholder="e.g. Which algorithm guarantees O(n log n) worst-case time?" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-dark">Activity Type</label>
                                <select class="form-select form-select-sm" name="poll_type">
                                    <option value="single_choice">Single Choice</option>
                                    <option value="true_false">True / False</option>
                                    <option value="quiz">Scored Quiz Question</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-dark">Timer</label>
                                <select class="form-select form-select-sm" name="timer_seconds">
                                    <option value="15">15 Seconds</option>
                                    <option value="30">30 Seconds</option>
                                    <option value="60" selected>60 Seconds</option>
                                    <option value="120">2 Minutes</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Options (Min 2)</label>
                            <input type="text" class="form-control form-control-sm mb-1" name="opt_1" placeholder="Option 1" required>
                            <input type="text" class="form-control form-control-sm mb-1" name="opt_2" placeholder="Option 2" required>
                            <input type="text" class="form-control form-control-sm mb-1" name="opt_3" placeholder="Option 3 (Optional)">
                            <input type="text" class="form-control form-control-sm" name="opt_4" placeholder="Option 4 (Optional)">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Correct Option Index (For Quizzes)</label>
                            <select class="form-select form-select-sm" name="correct_opt_idx">
                                <option value="">None (Survey Poll)</option>
                                <option value="0">Option 1 is Correct</option>
                                <option value="1">Option 2 is Correct</option>
                                <option value="2">Option 3 is Correct</option>
                                <option value="3">Option 4 is Correct</option>
                            </select>
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="is_anonymous" id="poll-anon-check">
                            <label class="form-check-label small" for="poll-anon-check">Anonymous Responses</label>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold py-2">
                            <i class="bi bi-broadcast me-1"></i>Launch Poll to Students
                        </button>
                    </form>
                </div>

                <!-- Pane 3: Class Chat & Moderation -->
                <div class="tab-pane fade" id="panel-chat">
                    <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                        <h6 class="fw-bold text-dark mb-0">Class Discussion</h6>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="chat-enable-toggle" checked onchange="handleChatToggle(this.checked)">
                            <label class="form-check-label small" for="chat-enable-toggle">Chat Enabled</label>
                        </div>
                    </div>

                    <div id="classroom-chat-feed" style="height: 380px; overflow-y: auto;" class="mb-2 p-2 bg-light rounded"></div>

                    <form id="chatForm" onsubmit="window.facultyClassroom.sendChatMessage(event)">
                        <div class="input-group">
                            <input type="text" id="chat-message-input" class="form-control form-control-sm" placeholder="Type a message to class..." required>
                            <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-send-fill"></i></button>
                        </div>
                    </form>
                </div>

                <!-- Pane 4: Participants, Entry Approvals & Hands Raised Queue -->
                <div class="tab-pane fade" id="panel-participants">
                    <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                        <h6 class="fw-bold text-dark mb-0">Classroom Controls</h6>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="student-slide-control-toggle" <?= !empty($session['student_slide_control_enabled']) ? 'checked' : '' ?> onchange="toggleStudentSlideControl(this.checked)">
                            <label class="form-check-label small" for="student-slide-control-toggle">Allow Student Slide Nav</label>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom small">
                        <label class="fw-semibold text-dark mb-0" for="reentry-max-violations-select">Post Re-entry Strikes:</label>
                        <div class="d-flex align-items-center gap-1">
                            <select id="reentry-max-violations-select" class="form-select form-select-sm" style="width: 72px;" onchange="updateLiveReentryPolicy()">
                                <?php $curReentryLimit = (int)($session['reentry_max_violations'] ?? 3); ?>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?= $i ?>" <?= $curReentryLimit === $i ? 'selected' : '' ?>><?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                            <div class="form-check form-switch ms-1 mb-0" title="Allow Re-entry Requests">
                                <input class="form-check-input" type="checkbox" id="allow-reentry-toggle" <?= !isset($session['allow_student_reentry']) || !empty($session['allow_student_reentry']) ? 'checked' : '' ?> onchange="updateLiveReentryPolicy()">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-dark mb-0"><i class="bi bi-person-check-fill text-primary me-1"></i>Entry &amp; Re-entry Queue</h6>
                        <span class="badge bg-warning text-dark d-none" id="live-pending-approvals-badge">0</span>
                    </div>
                    <div id="live-entry-approvals-list" class="mb-3" style="max-height: 200px; overflow-y: auto;">
                        <div class="text-muted small py-2">No pending entry requests.</div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-dark mb-0">Raised Hands Queue</h6>
                        <button class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="window.facultyClassroom.lowerAllHands()">
                            <i class="bi bi-hand-thumbs-down me-1"></i>Lower All
                        </button>
                    </div>
                    <div id="raised-hands-queue" class="mb-3"></div>

                    <h6 class="fw-bold text-dark mb-2">Connected Students</h6>
                    <div id="participants-list-body" style="max-height: 260px; overflow-y: auto;"></div>
                </div>

                <!-- Pane 5: Resources, Materials & Snapshots -->
                <div class="tab-pane fade" id="panel-resources">
                    <h6 class="fw-bold text-dark mb-1">Share Downloadable Notes & Materials</h6>
                    <p class="text-muted small mb-3">Upload reference PDFs/files for students to download. <span class="d-block text-primary">To change the slide deck on the live stage, click <a href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#switchDeckModal" class="fw-bold text-decoration-underline">Switch Deck</a>.</span></p>
                    <form id="uploadResourceForm" onsubmit="handleResourceUpload(event)" class="mb-3">
                        <input type="hidden" name="session_id" value="<?= $session['id'] ?>">
                        <div class="mb-2">
                            <input type="text" class="form-control form-control-sm" name="title" placeholder="Material Title (e.g. Unit 3 PDF Handout)" required>
                        </div>
                        <div class="mb-2">
                            <input type="file" class="form-control form-control-sm" name="resource_file" required>
                        </div>
                        <button type="submit" class="btn btn-outline-primary btn-sm w-100"><i class="bi bi-cloud-arrow-up-fill me-1"></i>Share Handout with Students</button>
                    </form>

                    <h6 class="fw-bold text-dark mb-2">Shared Materials</h6>
                    <div id="classroom-resources-list"></div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Join Classroom QR Code -->
<div class="modal fade" id="joinQRModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content text-center p-4 border-0 shadow-lg">
            <h5 class="fw-bold text-dark mb-1">Student Join Code</h5>
            <p class="text-muted small mb-3">Scan with mobile browser camera or enter PIN on student dashboard</p>
            <div id="classroom-join-qr-code" class="d-inline-flex p-3 bg-white rounded border mb-3 mx-auto shadow-sm"></div>
            <div class="font-mono fs-1 fw-bold text-primary mb-1"><?= $session['session_code'] ?></div>
            <small class="text-muted">Section <?= htmlspecialchars($session['section_name']) ?> Authorized</small>
            <div class="mt-3">
                <button type="button" class="btn btn-secondary btn-sm w-100" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Answer Doubt -->
<div class="modal fade" id="answerQuestionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-reply-fill me-1"></i>Answer Student Doubt</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="answer_question_id">
                <div class="p-3 bg-light rounded border mb-3">
                    <strong class="text-dark small d-block mb-1">Doubt Prompt:</strong>
                    <div id="answer_question_prompt" class="small text-muted fst-italic"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Your Answer *</label>
                    <textarea class="form-control" id="answer_text_input" rows="4" placeholder="Provide explanation or clarification..." required></textarea>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="answer_is_private">
                    <label class="form-check-label small" for="answer_is_private">Private Reply (Visible only to asking student)</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" onclick="window.facultyClassroom.submitAnswer()">
                    <i class="bi bi-send-fill me-1"></i>Publish Answer
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Switch Presentation Slide Deck -->
<div class="modal fade" id="switchDeckModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-collection-play me-2 text-warning"></i>Switch Slide Deck / Upload New</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="nav nav-tabs nav-fill bg-light px-3 pt-2" id="switchDeckTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active fw-semibold" id="tab-choose-deck" data-bs-toggle="tab" data-bs-target="#chooseDeckPane" type="button">
                            <i class="bi bi-folder2-open me-1"></i>Uploaded Decks Catalog
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-semibold" id="tab-upload-deck" data-bs-toggle="tab" data-bs-target="#uploadDeckPane" type="button">
                            <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload & Present New File
                        </button>
                    </li>
                </ul>
                <div class="tab-content p-3 p-md-4">
                    <!-- Tab 1: Choose from Catalog -->
                    <div class="tab-pane fade show active" id="chooseDeckPane">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="small text-muted">Select an uploaded slide deck to broadcast live to students immediately:</span>
                            <span class="badge bg-light text-dark border"><?= count($availableDecks) ?> Decks Available</span>
                        </div>
                        <div class="list-group" style="max-height: 400px; overflow-y: auto;">
                            <?php if (empty($availableDecks)): ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="bi bi-folder-x fs-1 d-block mb-2 text-secondary"></i>
                                    No slide decks uploaded yet. Switch to the <strong>Upload & Present</strong> tab above to upload your PDF/PPT.
                                </div>
                            <?php else: ?>
                                <?php foreach ($availableDecks as $d): 
                                    $isCurrent = ((int)$d['id'] === (int)$session['presentation_id']);
                                    $ext = strtolower(pathinfo($d['file_name'] ?: $d['file_path'], PATHINFO_EXTENSION));
                                    $badgeClass = ($ext === 'pdf') ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning';
                                ?>
                                <div class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-3 mb-2 rounded border <?= $isCurrent ? 'border-primary bg-primary-subtle bg-opacity-25' : '' ?>">
                                    <div class="me-3">
                                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                            <h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($d['title']) ?></h6>
                                            <?php if ($isCurrent): ?>
                                                <span class="badge bg-success"><i class="bi bi-broadcast me-1"></i>Currently Active</span>
                                            <?php endif; ?>
                                            <span class="badge <?= $badgeClass ?> text-uppercase"><?= htmlspecialchars($ext) ?></span>
                                        </div>
                                        <div class="small text-muted">
                                            <i class="bi bi-file-earmark me-1"></i><?= htmlspecialchars($d['file_name']) ?> &bull;
                                            <span class="fw-semibold text-dark"><?= (int)$d['total_slides'] ?> <?= $d['total_slides'] == 1 ? 'slide/page' : 'slides/pages' ?></span>
                                            <?php if (!empty($d['subject_code'])): ?>
                                                &bull; <?= htmlspecialchars($d['subject_code']) ?>
                                            <?php endif; ?>
                                            &bull; Uploaded: <?= date('M d, Y', strtotime($d['created_at'])) ?>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <?php if ($isCurrent): ?>
                                            <button class="btn btn-outline-secondary btn-sm px-3" disabled>Active</button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold text-nowrap" onclick="handleSwitchDeck(<?= (int)$d['id'] ?>, '<?= htmlspecialchars(addslashes($d['title'])) ?>')">
                                                <i class="bi bi-check2-circle me-1"></i>Switch to Deck
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Tab 2: Upload & Present Immediately -->
                    <div class="tab-pane fade" id="uploadDeckPane">
                        <form id="liveDeckUploadForm" onsubmit="handleLiveDeckUpload(event)">
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Presentation Deck Title *</label>
                                <input type="text" class="form-control" name="title" id="live_upload_title" placeholder="e.g. Distributed Database Transactions" required>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Subject / Course *</label>
                                    <select class="form-select" name="subject_id" required>
                                        <?php foreach ($facultySubjects as $sub): ?>
                                            <option value="<?= $sub['id'] ?>" <?= ((int)$sub['id'] === (int)$session['subject_id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Select File (PDF / PPT / PPTX) *</label>
                                    <input type="file" class="form-control" name="presentation_file" accept=".pdf,.ppt,.pptx" required onchange="handleLiveUploadFileSelected(this)">
                                </div>
                            </div>
                            <div class="alert alert-info py-2 small mb-3">
                                <i class="bi bi-info-circle-fill me-1"></i>Uploading will automatically detect pages/slides, switch your active classroom session to the new file, and broadcast it to all connected students.
                            </div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-success btn-sm px-4 fw-semibold" id="btnLiveUploadSubmit">
                                    <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload & Switch Immediately
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= APP_BASE_PATH ?>/assets/js/faculty-classroom.js?v=<?= time() ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    window.facultyClassroom = new FacultyInteractiveClassroom(
        <?= (int)$session['id'] ?>,
        '<?= htmlspecialchars($session['session_code']) ?>'
    );
    window.facultyClassroom.init();
});

function handleSwitchDeck(presId, title) {
    if (window.facultyClassroom) {
        window.facultyClassroom.switchDeck(presId);
        const modalEl = document.getElementById('switchDeckModal');
        const modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) modalInstance.hide();
    }
}

function handleLiveUploadFileSelected(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const titleInput = document.getElementById('live_upload_title');
        if (!titleInput.value.trim()) {
            const nameWithoutExt = file.name.replace(/\.[^/.]+$/, "");
            titleInput.value = nameWithoutExt;
        }
    }
}

async function handleLiveDeckUpload(e) {
    e.preventDefault();
    const form = document.getElementById('liveDeckUploadForm');
    const submitBtn = document.getElementById('btnLiveUploadSubmit');
    const origHtml = submitBtn.innerHTML;

    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Uploading & Processing...';

    const formData = new FormData(form);
    try {
        const res = await EduSync.api('/api/presentation/upload.php', 'POST', formData);
        if (res.success && res.data && res.data.presentation_id) {
            EduSync.toast('File uploaded! Switching live deck now...', 'success');
            await window.facultyClassroom.switchDeck(res.data.presentation_id);
            const modalEl = document.getElementById('switchDeckModal');
            const modalInstance = bootstrap.Modal.getInstance(modalEl);
            if (modalInstance) modalInstance.hide();
            form.reset();
        } else {
            EduSync.toast(res.message || 'Error uploading presentation file', 'danger');
        }
    } catch (err) {
        EduSync.toast('Upload error: ' + err.message, 'danger');
    } finally {
        submitBtn.disabled = false;
        submitBtn.innerHTML = origHtml;
    }
}

function handleCreatePollSubmit() {
    const form = document.getElementById('createPollForm');
    const q = form.poll_question.value.trim();
    const opts = [
        form.opt_1.value.trim(),
        form.opt_2.value.trim(),
        form.opt_3.value.trim(),
        form.opt_4.value.trim()
    ].filter(o => o.length > 0);

    const cIdx = form.correct_opt_idx.value !== '' ? parseInt(form.correct_opt_idx.value, 10) : null;

    window.facultyClassroom.createPoll({
        question: q,
        options: opts,
        poll_type: form.poll_type.value,
        timer_seconds: parseInt(form.timer_seconds.value, 10),
        is_anonymous: form.is_anonymous.checked,
        correct_option_index: cIdx,
        points: 1
    });

    form.reset();
}

function handleChatToggle(enabled) {
    EduSync.api('/api/classroom/permission.php', 'POST', {
        session_id: <?= (int)$session['id'] ?>,
        action: 'chat',
        value: enabled
    });
    EduSync.toast(`Chat ${enabled ? 'enabled' : 'disabled'} for students`, 'info');
}

async function toggleStudentSlideControl(enabled) {
    const res = await EduSync.api('/api/classroom/permission.php', 'POST', {
        session_id: <?= (int)($session['id'] ?? 0) ?>,
        action: 'student_slide_control',
        value: enabled
    });
    if (res && res.success) {
        EduSync.toast(enabled ? 'Students can now navigate slides.' : 'Slide navigation locked to instructor.', 'info');
    }
}

async function updateLiveReentryPolicy() {
    const limit = parseInt(document.getElementById('reentry-max-violations-select')?.value || '3', 10);
    const allow = !!document.getElementById('allow-reentry-toggle')?.checked;
    try {
        const res = await EduSync.api('/api/classroom/reentry-policy.php', 'POST', {
            session_id: <?= (int)($session['id'] ?? 0) ?>,
            reentry_max_violations: limit,
            allow_student_reentry: allow
        });
        if (res.success) {
            EduSync.toast(`Re-entry policy updated (${allow ? 'Enabled' : 'Disabled'}, Max ${limit} violations).`, 'info');
        }
    } catch (e) {}
}

async function loadLiveSessionApprovals() {
    const listEl = document.getElementById('live-entry-approvals-list');
    const badgeEl = document.getElementById('live-pending-approvals-badge');
    const sid = <?= (int)($session['id'] ?? 0) ?>;
    if (!listEl || !sid) return;

    try {
        const res = await EduSync.api(`/api/classroom/monitoring.php?session_id=${sid}&request_status=PENDING`);
        if (!res.success || !res.data) return;
        const pending = res.data.entry_requests || [];
        if (badgeEl) {
            badgeEl.textContent = pending.length;
            badgeEl.classList.toggle('d-none', pending.length === 0);
        }
        if (!pending.length) {
            listEl.innerHTML = '<div class="text-muted small py-1">No pending entry or re-entry requests.</div>';
            return;
        }
        listEl.innerHTML = pending.map(rq => `
            <div class="p-2 mb-2 rounded border bg-light d-flex justify-content-between align-items-center gap-2">
                <div style="min-width:0;">
                    <div class="fw-bold text-dark small text-truncate">${rq.student_name} (${rq.register_number})</div>
                    <div class="d-flex flex-wrap gap-1 align-items-center">
                        <span class="badge ${rq.request_type === 'REENTRY' ? 'bg-danger' : 'bg-primary'}" style="font-size:0.65rem;">${rq.request_type}</span>
                        <span class="badge bg-dark font-mono" style="font-size:0.65rem;">${rq.violation_count}/${rq.max_violations}</span>
                    </div>
                </div>
                <div class="btn-group btn-group-sm flex-shrink-0">
                    <button type="button" class="btn btn-success py-1 px-2" onclick="reviewLiveRequest(${rq.request_id}, 'approve')" title="Approve"><i class="bi bi-check-lg"></i></button>
                    <button type="button" class="btn btn-outline-danger py-1 px-2" onclick="reviewLiveRequest(${rq.request_id}, 'reject')" title="Reject"><i class="bi bi-x-lg"></i></button>
                </div>
            </div>
        `).join('');
    } catch (e) {}
}

async function reviewLiveRequest(requestId, action) {
    let reason = '';
    if (action === 'reject') {
        const input = prompt('Optional reason for rejection:');
        if (input === null) return;
        reason = input.trim();
    }
    const url = action === 'approve' ? '/api/classroom/approve-request.php' : '/api/classroom/reject-request.php';
    const res = await EduSync.api(url, 'POST', { request_id: requestId, reason });
    if (res.success) {
        EduSync.toast(res.message || 'Updated request.', action === 'approve' ? 'success' : 'warning');
        loadLiveSessionApprovals();
    } else {
        EduSync.toast(res.message || 'Action failed.', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    loadLiveSessionApprovals();
    setInterval(() => { if (!document.hidden) loadLiveSessionApprovals(); }, 4000);
});

async function handleResourceUpload(e) {
    e.preventDefault();
    const form = document.getElementById('uploadResourceForm');
    const formData = new FormData(form);

    try {
        const res = await EduSync.api('/api/classroom/resources.php', 'POST', formData);
        if (res.success) {
            EduSync.toast('Resource uploaded and shared with students!', 'success');
            form.reset();
            window.facultyClassroom.loadResources();
        } else {
            EduSync.toast(res.message || 'Upload error', 'danger');
        }
    } catch (err) {
        EduSync.toast('Upload failed: ' + err.message, 'danger');
    }
}
</script>

<?php if (!$isSessionEnded): ?>
<!-- Live Classroom Student Log & Re-entry Approvals (Embedded in Broadcast Console) -->
<div class="card card-custom p-4 mt-4 mb-4 shadow-sm border-0" id="liveClassroomMonitoringSection">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-dark text-white fw-bold text-uppercase px-2 py-1" id="lcMonitorScopeBadge">Staff Approval &amp; Audit</span>
                <h5 class="fw-bold text-dark mb-0">Live Classroom Student Log &amp; Re-entry Approvals</h5>
            </div>
            <small class="text-muted">First 3 entries require no staff approval and every student is recorded in the log below. After 3 strikes or 3 entries, staff approval is required to re-enter.</small>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input type="text" id="lcMonitorStudentFilter" class="form-control form-control-sm" style="width: 190px;" placeholder="Filter student name / reg no..." oninput="renderFilteredMonitoringTables()">
            <select id="lcMonitorSessionFilter" class="form-select form-select-sm" style="min-width: 190px;" onchange="loadLiveClassroomMonitoring()">
                <option value="">All Live Classroom Sessions</option>
                <?php if (!empty($session['id'])): ?>
                    <option value="<?= (int)$session['id'] ?>" selected>[<?= htmlspecialchars($session['session_code'] ?? '') ?>] Current Session (#<?= (int)$session['id'] ?>)</option>
                <?php endif; ?>
            </select>
            <select id="lcMonitorStatusFilter" class="form-select form-select-sm" style="width: 195px;" onchange="loadLiveClassroomMonitoring()">
                <option value="">All Participation Statuses</option>
                <option value="ACTIVE">ACTIVE</option>
                <option value="REENTRY_APPROVAL_REQUIRED">REENTRY_APPROVAL_REQUIRED</option>
                <option value="BLOCKED">BLOCKED</option>
                <option value="ENDED">ENDED</option>
            </select>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadLiveClassroomMonitoring()">
                <i class="bi bi-arrow-clockwise me-1"></i>Refresh
            </button>
        </div>
    </div>

    <!-- Summary Pills -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-3 py-2">Pending Re-entry Approvals: <strong id="lcMonPending">0</strong></span>
        <span class="badge bg-success-subtle text-success border border-success px-3 py-2">Active Students: <strong id="lcMonActive">0</strong></span>
        <span class="badge bg-danger-subtle text-danger border border-danger px-3 py-2">Re-entry Required / Blocked: <strong id="lcMonTerminated">0</strong></span>
        <span class="badge bg-info-subtle text-info-emphasis border border-info px-3 py-2">With Violations: <strong id="lcMonFlagged">0</strong></span>
        <span class="badge bg-light text-dark border px-3 py-2">All Logged Entries: <strong id="lcMonTotal">0</strong></span>
    </div>

    <!-- All Students Live Classroom Log (Every Student & Entry/Exit Recorded) -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h6 class="fw-bold text-dark mb-0"><i class="bi bi-journal-check text-success me-1"></i>All Students Live Classroom Log (Entries, Exits &amp; Violations)</h6>
    </div>
    <div class="table-responsive mb-4">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student &amp; Reg No</th>
                    <th>Subject &amp; Class</th>
                    <th>1st / 2nd / 3rd Exit</th>
                    <th>Total Exits</th>
                    <th>Violations</th>
                    <th>Participation Status</th>
                    <th>Last Activity / Approval</th>
                    <th class="text-end">History</th>
                </tr>
            </thead>
            <tbody id="liveClassroomMonitoringBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Loading live classroom participation records...</td></tr>
            </tbody>
        </table>
    </div>

    <!-- Staff Re-entry Approval Queue (After 3 Strikes / Entries) -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h6 class="fw-bold text-dark mb-0"><i class="bi bi-person-check-fill text-primary me-1"></i>Re-entry Approval Requests (After 3 Exits / Strikes)</h6>
        <select id="lcRequestStatusFilter" class="form-select form-select-sm" style="width: 165px;" onchange="loadLiveClassroomMonitoring()">
            <option value="">All Requests</option>
            <option value="PENDING">Pending Only</option>
            <option value="APPROVED">Approved Only</option>
            <option value="REJECTED">Rejected Only</option>
        </select>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Register No.</th>
                    <th>Request Type</th>
                    <th>Violations</th>
                    <th>Last Exit Time</th>
                    <th>Request Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody id="liveClassroomRequestsBody">
                <tr><td colspan="7" class="text-center py-3 text-muted">No re-entry approval requests yet.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Read-Only Violation History -->
<div class="modal fade" id="violationHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-shield-exclamation text-warning me-2"></i>Complete Violation &amp; Exit History (Immutable)</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded border mb-3 small" id="vhModalStudentHeader"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Period &amp; Strike</th>
                                <th>Violation Type</th>
                                <th>Server Exit Timestamp</th>
                                <th>Device &amp; Browser</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody id="vhModalTableBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <span class="small text-muted me-auto"><i class="bi bi-lock-fill me-1"></i>Audit records are preserved permanently and cannot be modified or deleted.</span>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
let lcMonitoringCache = [];
let lcRequestsCache = [];

function lcEscape(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
}

function fmtExitShort(ts) {
    if (!ts) return '—';
    const d = new Date(ts.replace(' ', 'T'));
    return isNaN(d.getTime()) ? ts : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

let lcLastIsHod = false;

async function loadLiveClassroomMonitoring() {
    const tbody = document.getElementById('liveClassroomMonitoringBody');
    const sessFilter = document.getElementById('lcMonitorSessionFilter')?.value || '';
    const statusFilter = document.getElementById('lcMonitorStatusFilter')?.value || '';
    const reqStatusFilter = document.getElementById('lcRequestStatusFilter')?.value || '';

    const params = new URLSearchParams();
    if (sessFilter) params.set('session_id', sessFilter);
    if (statusFilter) params.set('status', statusFilter);
    if (reqStatusFilter) params.set('request_status', reqStatusFilter);

    try {
        const res = await EduSync.api(`/api/classroom/monitoring.php?${params.toString()}`);
        if (!res.success || !res.data) {
            if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">Unable to load monitoring records.</td></tr>`;
            return;
        }

        const d = res.data;
        lcLastIsHod = !!d.is_hod;
        lcMonitoringCache = d.records || [];
        lcRequestsCache = d.entry_requests || [];

        const scopeBadge = document.getElementById('lcMonitorScopeBadge');
        if (scopeBadge) {
            scopeBadge.textContent = d.is_hod ? 'HOD Scope (Monitor All Classes)' : 'Staff Scope (Assigned Classes)';
            scopeBadge.className = d.is_hod
                ? 'badge bg-primary text-white fw-bold text-uppercase px-2 py-1'
                : 'badge bg-dark text-white fw-bold text-uppercase px-2 py-1';
        }

        document.getElementById('lcMonPending').textContent = d.summary?.pending_requests_count ?? 0;
        document.getElementById('lcMonTotal').textContent = d.summary?.total_records ?? 0;
        document.getElementById('lcMonActive').textContent = d.summary?.active_count ?? 0;
        document.getElementById('lcMonFlagged').textContent = d.summary?.flagged_students ?? 0;
        document.getElementById('lcMonTerminated').textContent = d.summary?.terminated_count ?? 0;

        const sessSelect = document.getElementById('lcMonitorSessionFilter');
        if (sessSelect && !sessSelect.dataset.populated && Array.isArray(d.sessions)) {
            const existingVals = new Set(Array.from(sessSelect.options).map(o => o.value));
            d.sessions.forEach(s => {
                if (!existingVals.has(String(s.id))) {
                    const opt = document.createElement('option');
                    opt.value = s.id;
                    opt.textContent = `[${s.session_code}] ${s.subject_code} - ${s.title} (${s.section_name})`;
                    sessSelect.appendChild(opt);
                }
            });
            sessSelect.dataset.populated = '1';
        }

        renderFilteredMonitoringTables();
    } catch (err) {
        if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-danger">Error loading monitoring records.</td></tr>`;
    }
}

function renderFilteredMonitoringTables() {
    const reqBody = document.getElementById('liveClassroomRequestsBody');
    const tbody = document.getElementById('liveClassroomMonitoringBody');
    const q = (document.getElementById('lcMonitorStudentFilter')?.value || '').trim().toLowerCase();
    const matchesStudent = (item) => {
        if (!q) return true;
        return (item.student_name || '').toLowerCase().includes(q)
            || (item.register_number || '').toLowerCase().includes(q);
    };

    const filteredRecords = lcMonitoringCache
        .map((r, idx) => ({ r, idx }))
        .filter(({ r }) => matchesStudent(r));

    if (tbody) {
        if (!filteredRecords.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No matching live classroom participation records found.</td></tr>`;
        } else {
            tbody.innerHTML = filteredRecords.map(({ r, idx }) => {
                const vBadge = r.violation_count >= r.max_violations ? 'bg-danger text-white' : (r.violation_count > 0 ? 'bg-warning text-dark' : 'bg-success-subtle text-success');
                const statusMap = {
                    'ACTIVE': 'bg-success text-white',
                    'REENTRY_APPROVAL_REQUIRED': 'bg-warning text-dark',
                    'BLOCKED': 'bg-danger text-white',
                    'ENDED': 'bg-secondary text-white'
                };
                const statusBadge = statusMap[r.participation_status] || 'bg-secondary text-white';

                return `
                    <tr>
                        <td>
                            <div class="fw-bold text-dark">${lcEscape(r.student_name)}</div>
                            <small class="font-mono text-muted">${lcEscape(r.register_number)}</small>
                            <span class="badge bg-light text-dark border ms-1">P${r.period_number}</span>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">${lcEscape(r.subject_code)} - ${lcEscape(r.live_class_title)}</div>
                            <small class="text-muted">${lcEscape(r.classroom_name || 'Virtual Room')} &bull; PIN ${lcEscape(r.session_code)}${lcLastIsHod ? ' &bull; ' + lcEscape(r.faculty_name) : ''}</small>
                        </td>
                        <td class="font-mono small">
                            <div>1st: <strong>${lcEscape(fmtExitShort(r.first_exit_time))}</strong></div>
                            <div>2nd: <strong>${lcEscape(fmtExitShort(r.second_exit_time))}</strong></div>
                            <div>3rd: <strong>${lcEscape(fmtExitShort(r.third_exit_time))}</strong></div>
                        </td>
                        <td><span class="badge bg-light text-dark border font-mono">${r.total_violations_session ?? r.total_exit_count ?? 0}</span></td>
                        <td>
                            <span class="badge ${vBadge} font-mono">${r.violation_count}/${r.max_violations}</span>
                            ${r.last_violation_type ? `<small class="d-block font-mono text-danger mt-1" style="font-size:0.7rem;">${lcEscape(r.last_violation_type)}</small>` : ''}
                        </td>
                        <td><span class="badge ${statusBadge} font-mono">${lcEscape(r.participation_status)}</span></td>
                        <td class="small">
                            <div class="font-mono text-muted">${lcEscape(fmtExitShort(r.last_activity_time))}</div>
                            ${r.approved_by_name ? `<small class="text-success d-block">Approved: ${lcEscape(r.approved_by_name)}</small>` : ''}
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-dark py-1 px-2" onclick="viewViolationHistory(${idx})">
                                <i class="bi bi-eye me-1"></i>History (${r.violations.length})
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }
    }

    const filteredRequests = lcRequestsCache
        .map((rq, idx) => ({ rq, idx }))
        .filter(({ rq }) => matchesStudent(rq));

    if (reqBody) {
        if (!filteredRequests.length) {
            reqBody.innerHTML = `<tr><td colspan="7" class="text-center py-3 text-muted">No matching re-entry approval requests.</td></tr>`;
        } else {
            reqBody.innerHTML = filteredRequests.map(({ rq, idx }) => {
                const typeBadge = rq.request_type === 'REENTRY'
                    ? '<span class="badge bg-danger-subtle text-danger border border-danger">RE-ENTRY</span>'
                    : '<span class="badge bg-primary-subtle text-primary border border-primary">INITIAL ENTRY</span>';
                const statusBadge = rq.request_status === 'PENDING'
                    ? `<span class="badge bg-warning text-dark">${rq.request_type === 'REENTRY' ? 'Re-entry Pending' : 'Pending'}</span>`
                    : (rq.request_status === 'APPROVED'
                        ? '<span class="badge bg-success text-white">Approved</span>'
                        : '<span class="badge bg-danger text-white">Rejected</span>');
                const vBadge = rq.violation_count >= rq.max_violations ? 'bg-danger text-white' : (rq.violation_count > 0 ? 'bg-warning text-dark' : 'bg-light text-dark border');

                let actionHtml = '';
                if (rq.request_status === 'PENDING' && rq.can_approve) {
                    actionHtml = `
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-success py-1 px-2" onclick="handleReviewRequest(${rq.request_id}, 'approve')"><i class="bi bi-check-lg me-1"></i>Approve</button>
                            <button type="button" class="btn btn-outline-danger py-1 px-2" onclick="handleReviewRequest(${rq.request_id}, 'reject')"><i class="bi bi-x-lg me-1"></i>Reject</button>
                        </div>
                    `;
                } else if (rq.request_status === 'PENDING') {
                    actionHtml = '<span class="badge bg-light text-muted border">Assigned Staff Only</span>';
                } else {
                    actionHtml = `<small class="text-muted">${rq.reviewed_by_name ? lcEscape(rq.reviewed_by_name) : 'Reviewed'}</small>`;
                }

                return `
                    <tr>
                        <td>
                            <div class="fw-bold text-dark">${lcEscape(rq.student_name)}</div>
                            <small class="text-muted">${lcEscape(rq.subject_code)} &bull; ${lcEscape(rq.live_class_title)}${lcLastIsHod ? ' &bull; ' + lcEscape(rq.faculty_name) : ''}</small>
                        </td>
                        <td class="font-mono">${lcEscape(rq.register_number)}</td>
                        <td>${typeBadge}</td>
                        <td><span class="badge ${vBadge} font-mono">${rq.violation_count}/${rq.max_violations}</span></td>
                        <td><small class="font-mono text-muted">${lcEscape(fmtExitShort(rq.last_exit_time))}</small></td>
                        <td>${statusBadge}</td>
                        <td class="text-end">
                            ${actionHtml}
                            <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2 ms-1" onclick="viewRequestViolationHistory(${idx})" title="View Violation History">
                                <i class="bi bi-clock-history"></i>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }
    }
}

async function handleReviewRequest(requestId, action) {
    let reason = '';
    if (action === 'reject') {
        const input = prompt('Optional reason for rejecting this student request (leave blank if none):');
        if (input === null) return;
        reason = input.trim();
    }
    const endpoint = action === 'approve' ? '/api/classroom/approve-request.php' : '/api/classroom/reject-request.php';
    try {
        const res = await EduSync.api(endpoint, 'POST', { request_id: requestId, reason: reason });
        if (res.success) {
            EduSync.toast(res.message || `Request ${action}d.`, action === 'approve' ? 'success' : 'warning');
            loadLiveClassroomMonitoring();
            if (typeof loadLiveSessionApprovals === 'function') loadLiveSessionApprovals();
        } else {
            EduSync.toast(res.message || 'Action failed.', 'danger');
        }
    } catch (err) {
        EduSync.toast('Error updating request: ' + err.message, 'danger');
    }
}

function viewRequestViolationHistory(idx) {
    const rq = lcRequestsCache[idx];
    if (rq) renderViolationHistoryModal(rq);
}

function viewViolationHistory(idx) {
    const r = lcMonitoringCache[idx];
    if (r) renderViolationHistoryModal(r);
}

function renderViolationHistoryModal(r) {
    document.getElementById('vhModalStudentHeader').innerHTML = `
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <strong class="text-dark">${lcEscape(r.student_name)}</strong> (${lcEscape(r.register_number)}) &bull;
                ${lcEscape(r.subject_code)} - ${lcEscape(r.live_class_title)}
            </div>
            <div>
                <span class="badge bg-dark font-mono">Status: ${lcEscape(r.participation_status)}</span>
                <span class="badge bg-danger font-mono">Violations: ${r.violation_count}/${r.max_violations}</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 font-mono small">
            <span class="badge bg-white text-dark border">1st Exit: ${lcEscape(r.first_exit_time || '—')}</span>
            <span class="badge bg-white text-dark border">2nd Exit: ${lcEscape(r.second_exit_time || '—')}</span>
            <span class="badge bg-white text-dark border">3rd Exit: ${lcEscape(r.third_exit_time || '—')}</span>
        </div>
    `;

    const tbody = document.getElementById('vhModalTableBody');
    if (!r.violations || r.violations.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" class="text-center py-3 text-muted">No violations recorded for this student in this classroom.</td></tr>`;
    } else {
        tbody.innerHTML = r.violations.map(v => `
            <tr>
                <td class="font-mono fw-bold">P${v.period_number || 1} &bull; #${v.violation_count}</td>
                <td><span class="badge bg-danger-subtle text-danger font-mono">${lcEscape(v.violation_type)}</span></td>
                <td class="font-mono small">${lcEscape(v.exit_time || v.violation_time)}</td>
                <td class="small">${lcEscape(v.device_type || '—')} (${lcEscape(v.browser_name || '—')})</td>
                <td class="small text-muted">${lcEscape(v.details || '—')}</td>
            </tr>
        `).join('');
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('violationHistoryModal')).show();
}

document.addEventListener('DOMContentLoaded', () => {
    loadLiveClassroomMonitoring();
    setInterval(() => { if (!document.hidden) loadLiveClassroomMonitoring(); }, 6000);
    <?php if (!empty($session['id']) && ($session['status'] === 'ended' || !empty($_GET['attendance_summary']))): ?>
    loadLiveAttendanceSummary(<?= (int)$session['id'] ?>);
    <?php endif; ?>
});

async function loadLiveAttendanceSummary(sessionId) {
    const sec = document.getElementById('liveAttendanceSummarySection');
    const tbody = document.getElementById('attSummaryBody');
    if (!sec || !tbody || !sessionId) return;
    sec.classList.remove('d-none');
    try {
        const res = await EduSync.api(`/api/classroom/attendance-summary.php?session_id=${sessionId}`);
        if (!res.success || !res.data) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger">Unable to load attendance summary.</td></tr>';
            return;
        }
        const d = res.data;
        const s = d.summary || {};
        document.getElementById('attSumEnrolled').textContent = s.total_enrolled ?? 0;
        document.getElementById('attSumRequested').textContent = s.total_requested_entry ?? 0;
        document.getElementById('attSumApproved').textContent = s.total_approved ?? 0;
        document.getElementById('attSumJoined').textContent = s.total_joined ?? 0;
        document.getElementById('attSumVerified').textContent = s.total_location_verified ?? 0;
        document.getElementById('attSumPresent').textContent = s.total_present ?? 0;
        document.getElementById('attSumAbsent').textContent = s.total_absent ?? 0;
        document.getElementById('attSumPending').textContent = s.total_pending_review ?? 0;

        const pol = d.policy || {};
        document.getElementById('attPolicyBadge').textContent =
            `Required: ${pol.required_minutes ?? 45}m / ${pol.scheduled_duration_minutes ?? 60}m (${pol.minimum_attendance_percentage ?? 75}%) • GPS Radius: ${pol.allowed_radius_meters ?? 50}m`;

        const students = d.students || [];
        if (!students.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted">No enrolled students found.</td></tr>';
            return;
        }
        tbody.innerHTML = students.map(st => {
            const stBadge = st.attendance_status === 'PRESENT'
                ? '<span class="badge bg-success">PRESENT</span>'
                : (st.attendance_status === 'PENDING_REVIEW'
                    ? '<span class="badge bg-warning text-dark">PENDING REVIEW</span>'
                    : '<span class="badge bg-danger">ABSENT</span>');
            const gpsBadge = st.gps_status === 'LOCATION_VERIFIED'
                ? `<span class="badge bg-success-subtle text-success border border-success">${st.gps_status}</span>`
                : `<span class="badge bg-light text-dark border">${lcEscape(st.gps_status)}</span>`;

            return `
                <tr>
                    <td>
                        <div class="fw-bold text-dark">${lcEscape(st.student_name)}</div>
                        <small class="font-mono text-muted">${lcEscape(st.register_number)}</small>
                    </td>
                    <td class="small font-mono">
                        <div>In: ${lcEscape(fmtExitShort(st.entry_time))}</div>
                        <div>Out: ${lcEscape(fmtExitShort(st.exit_time))}</div>
                    </td>
                    <td class="font-mono small"><strong>${st.eligible_minutes} min</strong></td>
                    <td>
                        ${gpsBadge}
                        ${st.distance_meters !== null ? `<small class="d-block font-mono text-muted">${st.distance_meters}m away</small>` : ''}
                    </td>
                    <td>${stBadge}</td>
                    <td><small class="text-muted">${lcEscape(st.remarks || '—')}</small></td>
                    <td class="text-end">
                        ${st.attendance_id ? `
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-success py-0 px-2" onclick="reviewLiveAttendance(${sessionId}, ${st.student_id}, 'PRESENT')">Present</button>
                                <button type="button" class="btn btn-outline-danger py-0 px-2" onclick="reviewLiveAttendance(${sessionId}, ${st.student_id}, 'ABSENT')">Absent</button>
                            </div>
                        ` : '<span class="text-muted small">Pending End</span>'}
                    </td>
                </tr>
            `;
        }).join('');
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger">Error loading attendance summary.</td></tr>';
    }
}

async function reviewLiveAttendance(sessionId, studentId, decision) {
    const reason = prompt(`Enter audit reason for marking student ${decision}:`);
    if (reason === null || !reason.trim()) return;
    const res = await EduSync.api('/api/classroom/review-attendance.php', 'POST', {
        session_id: sessionId,
        student_id: studentId,
        decision: decision,
        reason: reason.trim()
    });
    if (res.success) {
        EduSync.toast(`Attendance updated to ${decision} (audit logged).`, 'success');
        loadLiveAttendanceSummary(sessionId);
    } else {
        EduSync.toast(res.message || 'Could not update attendance.', 'danger');
    }
}
</script>

<!-- Automated GPS Attendance Summary Card (Shown on Class End or Inspection) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0 <?= (!empty($session['id']) && ($session['status'] === 'ended' || !empty($_GET['attendance_summary']))) ? '' : 'd-none' ?>" id="liveAttendanceSummarySection">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="bi bi-geo-alt-fill text-primary me-2"></i>Automated Live Classroom Attendance Summary</h5>
            <small class="text-muted" id="attPolicyBadge">Calculated from approved participation duration &amp; server-side GPS verification.</small>
        </div>
        <?php if (!empty($session['id'])): ?>
            <div class="d-flex flex-wrap gap-2">
                <a href="/api/classroom/export-report.php?session_id=<?= (int)$session['id'] ?>&format=csv" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
                </a>
                <a href="/api/classroom/export-report.php?session_id=<?= (int)$session['id'] ?>&format=pdf" target="_blank" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-file-earmark-pdf me-1"></i>Export PDF
                </a>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadLiveAttendanceSummary(<?= (int)$session['id'] ?>)">
                    <i class="bi bi-arrow-clockwise me-1"></i>Refresh Summary
                </button>
            </div>
        <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <span class="badge bg-light text-dark border px-3 py-2">Enrolled: <strong id="attSumEnrolled">0</strong></span>
        <span class="badge bg-light text-dark border px-3 py-2">Requested: <strong id="attSumRequested">0</strong></span>
        <span class="badge bg-light text-dark border px-3 py-2">Approved: <strong id="attSumApproved">0</strong></span>
        <span class="badge bg-light text-dark border px-3 py-2">Joined: <strong id="attSumJoined">0</strong></span>
        <span class="badge bg-info-subtle text-info-emphasis border border-info px-3 py-2">GPS Verified: <strong id="attSumVerified">0</strong></span>
        <span class="badge bg-success-subtle text-success border border-success px-3 py-2">Present: <strong id="attSumPresent">0</strong></span>
        <span class="badge bg-danger-subtle text-danger border border-danger px-3 py-2">Absent: <strong id="attSumAbsent">0</strong></span>
        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-3 py-2">Pending Review: <strong id="attSumPending">0</strong></span>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Entry / Exit</th>
                    <th>Eligible Time</th>
                    <th>GPS Status</th>
                    <th>Attendance</th>
                    <th>Remarks</th>
                    <th class="text-end">Staff Review</th>
                </tr>
            </thead>
            <tbody id="attSummaryBody">
                <tr><td colspan="7" class="text-center py-3 text-muted">Loading attendance summary...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Real-Time Staff Live Attendance Dashboard (During Active Class) -->
<?php if (!empty($session['id']) && !$isSessionEnded): ?>
<div class="card card-custom p-4 mb-4 shadow-sm border-0" id="liveAttendanceDashboardSection">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="bi bi-people-fill text-primary me-2"></i>Real-Time Live Attendance Dashboard</h5>
            <small class="text-muted">Authoritative server-side participation duration, GPS verification &amp; 3-strike monitoring.</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadRealtimeLiveAttendance(<?= (int)$session['id'] ?>)">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="d-flex flex-wrap gap-1 mb-3" id="liveAttFilterGroup">
        <button type="button" class="btn btn-sm btn-primary" data-filter="all" onclick="setLiveAttFilter('all', this)">All Students</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="joined" onclick="setLiveAttFilter('joined', this)">Joined</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="waiting" onclick="setLiveAttFilter('waiting', this)">Waiting for Approval</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="rejected" onclick="setLiveAttFilter('rejected', this)">Rejected</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="location_failed" onclick="setLiveAttFilter('location_failed', this)">Location Failed</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="pending_review" onclick="setLiveAttFilter('pending_review', this)">Pending Review</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="reentry_required" onclick="setLiveAttFilter('reentry_required', this)">Re-entry Required</button>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Register No</th>
                    <th>Student Name</th>
                    <th>Entry Status</th>
                    <th>Entry Time</th>
                    <th>Participation</th>
                    <th>GPS Status</th>
                    <th>Violations</th>
                    <th>Eligibility</th>
                    <th>Current Status</th>
                </tr>
            </thead>
            <tbody id="liveAttDashboardBody">
                <tr><td colspan="9" class="text-center py-3 text-muted">Loading live attendance...</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Next Period / Daily Class Summary (Shown when Session Ended) -->
<?php if (!empty($session['id']) && $isSessionEnded): ?>
<div class="card card-custom p-4 mb-4 shadow-sm border-0 d-none" id="nextPeriodOrDailySummaryCard">
    <div id="nextPeriodOrDailySummaryBody"></div>
</div>
<?php endif; ?>

<script>
let currentLiveAttFilter = 'all';

async function regenerateLivePin(sessionId) {
    if (!confirm('Regenerate the 6-digit Join PIN? This only works if no student has requested entry or joined yet.')) return;
    const res = await EduSync.api('/api/classroom/regenerate-pin.php', 'POST', { session_id: sessionId });
    if (res.success && res.data && res.data.session_code) {
        const el = document.getElementById('session-code-display');
        if (el) el.textContent = res.data.session_code;
        EduSync.toast('New 6-digit PIN generated: ' + res.data.session_code, 'success');
    } else {
        EduSync.toast(res.message || 'Could not regenerate PIN.', 'danger');
    }
}

function setLiveAttFilter(filter, btn) {
    currentLiveAttFilter = filter;
    document.querySelectorAll('#liveAttFilterGroup button').forEach(b => {
        b.classList.remove('btn-primary');
        b.classList.add('btn-outline-secondary');
    });
    if (btn) {
        btn.classList.remove('btn-outline-secondary');
        btn.classList.add('btn-primary');
    }
    <?php if (!empty($session['id'])): ?>
    loadRealtimeLiveAttendance(<?= (int)$session['id'] ?>);
    <?php endif; ?>
}

async function loadRealtimeLiveAttendance(sessionId) {
    const tbody = document.getElementById('liveAttDashboardBody');
    if (!tbody) return;
    try {
        const res = await EduSync.api(`/api/classroom/live-attendance.php?session_id=${sessionId}&filter=${encodeURIComponent(currentLiveAttFilter)}`);
        if (!res.success || !res.data) return;
        const students = res.data.students || [];
        if (students.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-muted">No students match this filter.</td></tr>';
            return;
        }
        tbody.innerHTML = students.map(s => {
            const mins = (s.participation_seconds / 60).toFixed(1);
            return `
                <tr>
                    <td class="font-mono small">${lcEscape(s.register_number)}</td>
                    <td class="fw-semibold">${lcEscape(s.student_name)}</td>
                    <td><span class="badge bg-light text-dark border">${lcEscape(s.entry_status)}</span></td>
                    <td class="small font-mono">${s.entry_time ? lcEscape(fmtExitShort(s.entry_time)) : '—'}</td>
                    <td class="font-mono small">${mins}m (${s.participation_pct}%)</td>
                    <td><span class="badge ${s.gps_status === 'LOCATION_VERIFIED' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark'}">${lcEscape(s.gps_status)}</span></td>
                    <td class="font-mono">${s.violation_count}</td>
                    <td><span class="badge ${s.attendance_eligibility === 'ELIGIBLE' ? 'bg-success' : 'bg-secondary'}">${lcEscape(s.attendance_eligibility)}</span></td>
                    <td><small>${lcEscape(s.current_status)}</small></td>
                </tr>
            `;
        }).join('');
    } catch (e) {}
}

async function loadNextPeriodOrDailySummary() {
    const card = document.getElementById('nextPeriodOrDailySummaryCard');
    const body = document.getElementById('nextPeriodOrDailySummaryBody');
    if (!card || !body) return;
    try {
        const res = await EduSync.api('/api/classroom/next-period.php');
        if (!res.success || !res.data) return;
        card.classList.remove('d-none');
        if (res.data.has_next_period && res.data.next_period) {
            const np = res.data.next_period;
            body.innerHTML = `
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
                    <div>
                        <span class="badge bg-primary-subtle text-primary mb-1">Next Scheduled Period Today</span>
                        <h5 class="fw-bold text-dark mb-1">Period ${np.period_number}: ${lcEscape(np.subject_name)} (${lcEscape(np.subject_code)})</h5>
                        <div class="small text-muted">
                            ${lcEscape(np.start_time)} – ${lcEscape(np.end_time)} &bull; ${lcEscape(np.program_name)} Sec ${lcEscape(np.section_name)}
                            &bull; Room: ${lcEscape(np.classroom_name || np.room_number)} &bull; Staff: ${lcEscape(np.staff_name)}
                        </div>
                    </div>
                    <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php?timetable_id=${np.id}" class="btn btn-primary fw-semibold text-nowrap">
                        <i class="bi bi-terminal me-1"></i>Open Next Class Command Console
                    </a>
                </div>
            `;
        } else {
            const ds = res.data.daily_summary || {};
            const periodsHtml = (ds.periods || []).map(p => `
                <tr>
                    <td>P${p.period_number}</td>
                    <td>${lcEscape(p.subject_name)} (${lcEscape(p.subject_code)})</td>
                    <td>${lcEscape(p.section_name)}</td>
                    <td>${lcEscape(p.class_type)}</td>
                    <td><span class="badge bg-light text-dark border">${lcEscape(p.session_status)}</span></td>
                    <td class="text-success fw-bold">${p.present}</td>
                    <td class="text-danger fw-bold">${p.absent}</td>
                    <td class="text-warning fw-bold">${p.pending_review}</td>
                </tr>
            `).join('');
            body.innerHTML = `
                <h5 class="fw-bold text-dark mb-3"><i class="bi bi-calendar-check-fill text-success me-2"></i>Daily Class Summary (${lcEscape(res.data.date)})</h5>
                <div class="row g-2 mb-3 text-center">
                    <div class="col-6 col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Scheduled</small><strong>${ds.total_scheduled_periods || 0}</strong></div></div>
                    <div class="col-6 col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Physical</small><strong>${ds.physical_classes_completed || 0}</strong></div></div>
                    <div class="col-6 col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Live Class</small><strong>${ds.live_classrooms_completed || 0}</strong></div></div>
                    <div class="col-6 col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Finalized</small><strong>${ds.attendance_finalized || 0}</strong></div></div>
                    <div class="col-6 col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Total Present</small><strong class="text-success">${ds.total_present || 0}</strong></div></div>
                    <div class="col-6 col-md-2"><div class="border rounded p-2"><small class="text-muted d-block">Total Absent</small><strong class="text-danger">${ds.total_absent || 0}</strong></div></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light"><tr><th>Period</th><th>Subject</th><th>Section</th><th>Type</th><th>Status</th><th>Present</th><th>Absent</th><th>Pending</th></tr></thead>
                        <tbody>${periodsHtml}</tbody>
                    </table>
                </div>
            `;
        }
    } catch (e) {}
}

<?php if (!empty($session['id'])): ?>
document.addEventListener('DOMContentLoaded', () => {
    <?php if (!$isSessionEnded): ?>
    loadRealtimeLiveAttendance(<?= (int)$session['id'] ?>);
    setInterval(() => loadRealtimeLiveAttendance(<?= (int)$session['id'] ?>), 7000);
    <?php else: ?>
    loadNextPeriodOrDailySummary();
    <?php endif; ?>
});
<?php endif; ?>
</script>

<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
