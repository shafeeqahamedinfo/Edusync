<?php
/**
 * EduSync Student Attendance Interface
 * Supports 3 Secure Attendance Methods:
 * 1. Dynamic QR Code Scanning (Camera + Geolocation)
 * 2. 6-Digit Temporary PIN Code Entry (PIN + Geolocation)
 * 3. Combined QR + PIN Attendance (QR + PIN + Geolocation)
 * 
 * Complies with Sections 3, 6, 7, 8, 16 of the Specification
 */
$pageTitle = 'Mark Attendance';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$secId = (int)($user['profile']['section_id'] ?? 0);
$db = getDBConnection();

// 1. Fetch Today's Classes for Student's Section
$dayOfWeek = date('l');
$timeStmt = $db->prepare("SELECT t.*, sub.subject_name, sub.subject_code, fac.name as faculty_name,
                                 COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                 COALESCE(c.building_name, c.building) as building_name,
                                 DATE_FORMAT(t.start_time, '%h:%i %p') as start_formatted,
                                 DATE_FORMAT(t.end_time, '%h:%i %p') as end_formatted
                          FROM timetables t
                          JOIN subjects sub ON t.subject_id = sub.id
                          JOIN faculty fac ON t.faculty_id = fac.id
                          JOIN classrooms c ON t.classroom_id = c.id
                          WHERE t.section_id = ? AND t.day_of_week = ?
                          ORDER BY t.start_time ASC");
$timeStmt->execute([$secId, $dayOfWeek]);
$todaysClasses = $timeStmt->fetchAll();

// If no timetable entries for today, fallback to general section classes
if (empty($todaysClasses)) {
    $timeStmt = $db->prepare("SELECT t.*, sub.subject_name, sub.subject_code, fac.name as faculty_name,
                                     COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                     COALESCE(c.building_name, c.building) as building_name,
                                     DATE_FORMAT(t.start_time, '%h:%i %p') as start_formatted,
                                     DATE_FORMAT(t.end_time, '%h:%i %p') as end_formatted
                              FROM timetables t
                              JOIN subjects sub ON t.subject_id = sub.id
                              JOIN faculty fac ON t.faculty_id = fac.id
                              JOIN classrooms c ON t.classroom_id = c.id
                              WHERE t.section_id = ?
                              ORDER BY t.start_time ASC LIMIT 3");
    $timeStmt->execute([$secId]);
    $todaysClasses = $timeStmt->fetchAll();
}

// 2. Check Active Attendance Session for Student's Section
$sessStmt = $db->prepare("SELECT att.*, sub.subject_name, sub.subject_code, fac.name as faculty_name, 
                                 COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                 COALESCE(c.building_name, c.building) as building_name,
                                 c.room_number, 
                                 COALESCE(att.geo_latitude, c.latitude) as room_lat, 
                                 COALESCE(att.geo_longitude, c.longitude) as room_lng, 
                                 COALESCE(att.geo_radius, c.allowed_radius, c.allowed_radius_meters, 50) as allowed_radius,
                                 COALESCE(c.max_gps_accuracy, 100) as max_gps_accuracy,
                                 DATE_FORMAT(att.start_time, '%h:%i %p') as start_time_formatted,
                                 DATE_FORMAT(att.end_time, '%h:%i %p') as end_time_formatted
                          FROM attendance_sessions att
                          JOIN subjects sub ON att.subject_id = sub.id
                          JOIN faculty fac ON att.faculty_id = fac.id
                          JOIN classrooms c ON att.classroom_id = c.id
                          WHERE att.section_id = ? AND att.status = 'active'
                          ORDER BY att.started_at DESC LIMIT 1");
$sessStmt->execute([$secId]);
$activeSession = $sessStmt->fetch();

$sessionMethod = $activeSession ? ($activeSession['attendance_method'] ?? 'QR') : 'QR';
$expectedPinLength = ($activeSession && strlen(trim((string)($activeSession['pin_code'] ?? ''))) === 4) ? 4 : 6;

// 3. Check if already marked for this active session
$alreadyMarked = false;
$markedRecord = null;
if ($activeSession) {
    $chkStmt = $db->prepare("SELECT * FROM attendance WHERE session_id = ? AND student_id = ?");
    $chkStmt->execute([$activeSession['id'], $studentId]);
    $markedRecord = $chkStmt->fetch();
    if ($markedRecord) {
        $alreadyMarked = true;
    }
}
?>

<!-- HTML5-QRCode Scanner Library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<style>
/* PIN Input Boxes Styling */
.student-pin-inputs {
    display: flex;
    justify-content: center;
    gap: 0.6rem;
    margin: 1.5rem 0;
}

.pin-digit-input {
    width: 48px;
    height: 58px;
    font-size: 1.8rem;
    font-weight: 700;
    text-align: center;
    border: 2px solid #cbd5e1;
    border-radius: 10px;
    background: #f8fafc;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    transition: all 0.2s ease;
}

.pin-digit-input:focus {
    border-color: #2563eb;
    background: #fff;
    outline: none;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
}

.nav-attendance-mode .nav-link {
    font-weight: 600;
    color: #475569;
    border-radius: 8px;
    padding: 0.5rem 1rem;
}

.nav-attendance-mode .nav-link.active {
    background-color: #2563eb;
    color: #fff;
}
</style>

<div class="row justify-content-center">
    <div class="col-12 col-md-10 col-lg-8 col-xl-7">

        <!-- Top Header Card (Section 16 Format) -->
        <div class="card card-custom p-4 mb-3 text-center shadow-sm">
            <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle mx-auto mb-2 shadow" style="width: 58px; height: 58px;">
                <i class="bi bi-person-check-fill fs-2"></i>
            </div>
            <h2 class="fw-bold text-dark mb-1">ATTENDANCE</h2>
            <p class="text-muted small mb-0">Dynamic QR Code &amp; 6-Digit PIN Attendance with Classroom Geo-Fencing</p>
        </div>

        <!-- Today's Classes List (Section 16 Requirement) -->
        <div class="card card-custom p-3 mb-3 shadow-sm">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-bold text-uppercase text-muted"><i class="bi bi-calendar3 me-1"></i>Today's Classes</span>
                <span class="badge bg-light text-secondary border font-mono"><?= date('l, M d, Y') ?></span>
            </div>

            <?php if (empty($todaysClasses)): ?>
                <div class="text-muted small py-2">No scheduled classes found for today.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($todaysClasses as $tc): 
                        $isThisClassActive = ($activeSession && (int)$activeSession['subject_id'] === (int)$tc['subject_id']);
                    ?>
                        <div class="p-2 rounded-3 border d-flex justify-content-between align-items-center <?= $isThisClassActive ? 'border-primary bg-primary-subtle' : 'bg-light' ?>">
                            <div>
                                <strong class="text-dark d-block" style="font-size:0.95rem;">
                                    <?= htmlspecialchars($tc['subject_name']) ?>
                                </strong>
                                <small class="text-muted">
                                    <i class="bi bi-clock me-1"></i><?= $tc['start_formatted'] ?? substr($tc['start_time'], 0, 5) ?> - <?= $tc['end_formatted'] ?? substr($tc['end_time'], 0, 5) ?> &bull; 
                                    <i class="bi bi-building me-1"></i><?= htmlspecialchars($tc['classroom_name']) ?>
                                </small>
                            </div>
                            <div>
                                <?php if ($isThisClassActive): ?>
                                    <span class="badge bg-success"><span class="pulse-indicator me-1"></span>Session Open</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary">Scheduled</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($alreadyMarked): ?>
            <!-- Already Marked Notification (Section 12 Requirement) -->
            <div class="card card-custom border-success p-4 mb-4 text-center shadow-sm">
                <div class="text-success mb-2">
                    <i class="bi bi-patch-check-fill fs-1"></i>
                </div>
                <h4 class="fw-bold text-success mb-1">✓ Attendance Marked Successfully</h4>
                <p class="text-muted small mb-3">
                    Your attendance for <strong><?= htmlspecialchars($activeSession['subject_name']) ?></strong> has already been recorded for this session.
                </p>
                <div class="d-inline-flex flex-wrap gap-2 justify-content-center">
                    <span class="badge bg-primary fs-6">Status: PRESENT</span>
                    <span class="badge bg-light text-dark border fs-6">Method: <?= htmlspecialchars($markedRecord['attendance_method'] ?? $sessionMethod) ?></span>
                    <span class="badge bg-success-subtle text-success fs-6"><i class="bi bi-geo-alt-fill me-1"></i><?= $markedRecord['calculated_distance'] ?? $markedRecord['distance_meters'] ?? 'Verified' ?>m from classroom</span>
                </div>
            </div>
        <?php else: ?>

            <?php if ($activeSession): ?>
                <!-- Active Attendance Session Details Banner -->
                <div class="card card-custom p-3 mb-3 border-primary shadow-sm" style="background: linear-gradient(135deg, #eff6ff 0%, #ffffff 100%);">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <div class="d-flex align-items-center gap-2">
                            <span class="pulse-indicator"></span>
                            <strong class="text-dark fs-5"><?= htmlspecialchars($activeSession['subject_name']) ?></strong>
                        </div>
                        <span class="badge bg-primary font-mono"><?= $activeSession['session_code'] ?></span>
                    </div>
                    <div class="text-muted small mb-2">
                        <i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($activeSession['faculty_name']) ?> &bull; 
                        <i class="bi bi-building me-1"></i><?= htmlspecialchars($activeSession['classroom_name']) ?> (Geo-Fence Limit: <?= $activeSession['allowed_radius'] ?>m)
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                            Attendance Method: <?= ($sessionMethod === 'QR') ? 'QR Code' : (($sessionMethod === 'PIN') ? 'PIN Code' : 'QR + PIN (Dual Security)') ?>
                        </span>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-secondary border-0 shadow-sm p-3 mb-3 d-flex align-items-center gap-2 small">
                    <i class="bi bi-info-circle text-primary fs-5"></i>
                    <div>
                        No attendance session is currently open for your section. You can scan or enter a PIN as soon as your instructor begins.
                    </div>
                </div>
            <?php endif; ?>

            <!-- Verification Mode Switcher Tabs -->
            <ul class="nav nav-pills nav-attendance-mode mb-3 justify-content-center gap-2" id="attendanceMethodTabs" role="tablist">
                <li class="nav-item">
                    <button class="nav-link <?= ($sessionMethod === 'QR' || $sessionMethod === 'QR_PIN') ? 'active' : '' ?>" id="tab-qr-btn" data-bs-toggle="pill" data-bs-target="#tab-qr-mode" type="button">
                        <i class="bi bi-qr-code-scan me-1"></i>Scan QR Code
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link <?= ($sessionMethod === 'PIN') ? 'active' : '' ?>" id="tab-pin-btn" data-bs-toggle="pill" data-bs-target="#tab-pin-mode" type="button">
                        <i class="bi bi-key-fill me-1"></i>Enter PIN Code
                    </button>
                </li>
            </ul>

            <div class="tab-content mb-4" id="attendanceMethodTabContent">
                
                <!-- ============================================== -->
                <!-- METHOD A: QR CODE SCANNER (Sections 2 & 3)     -->
                <!-- ============================================== -->
                <div class="tab-pane fade <?= ($sessionMethod === 'QR' || $sessionMethod === 'QR_PIN') ? 'show active' : '' ?>" id="tab-qr-mode">
                    <div class="card card-custom p-4 shadow-sm">
                        
                        <div class="text-center mb-3">
                            <h5 class="fw-bold text-dark mb-1">Scan Attendance QR Code</h5>
                            <p class="text-muted small mb-0">Point your camera at the dynamic rotating QR code displayed by the instructor.</p>
                        </div>

                        <!-- Open Camera Button -->
                        <div class="d-grid gap-2 mb-3">
                            <button type="button" id="btn-open-camera" class="btn btn-primary py-3 fw-bold fs-5 shadow-sm">
                                <i class="bi bi-camera-fill me-2"></i>[ Open Camera ]
                            </button>
                            <button type="button" id="btn-stop-camera" class="btn btn-outline-danger py-2 fw-semibold" style="display:none;">
                                <i class="bi bi-camera-video-off me-2"></i>Close Camera
                            </button>
                        </div>

                        <div id="scanner-status" class="text-center mb-3">
                            <span class="text-muted small">Click <strong>[ Open Camera ]</strong> to scan the dynamic QR code.</span>
                        </div>

                        <!-- Camera Viewport Holder -->
                        <div class="scanner-container position-relative mb-3 shadow-inner" style="min-height: 280px; background: #0f172a; border-radius: 12px; overflow: hidden; display: flex; align-items: center; justify-content: center;">
                            <div id="reader" style="width: 100%; min-height: 280px;"></div>
                        </div>

                        <!-- Step 2 Container for QR + PIN Mode (Section 8) -->
                        <div id="qr-pin-step-container" class="border rounded-3 p-3 bg-light mt-3" style="display:none;">
                            <div class="d-flex align-items-center gap-2 mb-2 text-primary fw-bold">
                                <i class="bi bi-shield-lock-fill"></i>
                                <span>Step 2: Enter 6-Digit PIN (QR + PIN Mode)</span>
                            </div>
                            <p class="text-muted small mb-2">QR Code verified! Now enter the 6-digit PIN displayed on screen:</p>
                            
                            <div class="input-group mb-2">
                                <input type="text" id="qr-pin-code-input" maxlength="6" class="form-control form-control-lg font-mono text-center fw-bold" placeholder="______" style="letter-spacing: 6px;">
                                <button type="button" class="btn btn-primary px-4 fw-bold" onclick="submitQRPinStep()">
                                    Submit QR + PIN
                                </button>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ============================================== -->
                <!-- METHOD B: PIN CODE ATTENDANCE (Sections 6 & 7) -->
                <!-- ============================================== -->
                <div class="tab-pane fade <?= ($sessionMethod === 'PIN') ? 'show active' : '' ?>" id="tab-pin-mode">
                    <div class="card card-custom p-4 shadow-sm text-center">
                        
                        <div class="mb-3">
                            <span class="p-3 bg-warning-subtle text-warning-emphasis rounded-circle d-inline-block mb-2">
                                <i class="bi bi-key-fill fs-3"></i>
                            </span>
                            <h5 class="fw-bold text-dark mb-1">Enter Attendance PIN</h5>
                            <p class="text-muted small mb-2">Enter the 4-digit (Physical Class) or 6-digit PIN displayed by your instructor.</p>
                            <div class="btn-group btn-group-sm" role="group" aria-label="PIN Length">
                                <button type="button" class="btn <?= $expectedPinLength === 4 ? 'btn-primary' : 'btn-outline-secondary' ?>" id="btn-pin-len-4" onclick="setPinLength(4)">4-Digit PIN</button>
                                <button type="button" class="btn <?= $expectedPinLength === 6 ? 'btn-primary' : 'btn-outline-secondary' ?>" id="btn-pin-len-6" onclick="setPinLength(6)">6-Digit PIN</button>
                            </div>
                        </div>

                        <!-- 4-Digit / 6-Digit PIN Input Group -->
                        <div class="student-pin-inputs justify-content-center">
                            <input type="text" class="pin-digit-input" maxlength="1" inputmode="numeric" id="pin-d1" oninput="onPinDigitInput(1, event)" onkeydown="onPinKeyDown(1, event)">
                            <input type="text" class="pin-digit-input" maxlength="1" inputmode="numeric" id="pin-d2" oninput="onPinDigitInput(2, event)" onkeydown="onPinKeyDown(2, event)">
                            <input type="text" class="pin-digit-input" maxlength="1" inputmode="numeric" id="pin-d3" oninput="onPinDigitInput(3, event)" onkeydown="onPinKeyDown(3, event)">
                            <input type="text" class="pin-digit-input" maxlength="1" inputmode="numeric" id="pin-d4" oninput="onPinDigitInput(4, event)" onkeydown="onPinKeyDown(4, event)">
                            <input type="text" class="pin-digit-input <?= $expectedPinLength === 4 ? 'd-none' : '' ?>" maxlength="1" inputmode="numeric" id="pin-d5" oninput="onPinDigitInput(5, event)" onkeydown="onPinKeyDown(5, event)">
                            <input type="text" class="pin-digit-input <?= $expectedPinLength === 4 ? 'd-none' : '' ?>" maxlength="1" inputmode="numeric" id="pin-d6" oninput="onPinDigitInput(6, event)" onkeydown="onPinKeyDown(6, event)">
                        </div>

                        <div class="d-grid gap-2 mb-3">
                            <button type="button" id="btn-submit-pin" class="btn btn-primary py-3 fw-bold fs-5 shadow-sm" onclick="submitDirectPin()">
                                <i class="bi bi-send-check me-2"></i>[ Submit Attendance ]
                            </button>
                        </div>

                        <!-- PIN + Geo-Fencing Explanatory Note (Section 7) -->
                        <div class="alert alert-light border small text-start p-3 mb-0 rounded-3 text-secondary">
                            <div class="fw-bold text-dark mb-1"><i class="bi bi-geo-alt-fill text-primary me-1"></i>PIN + Geo-Fence Verification</div>
                            Entering the correct PIN alone will not mark attendance until browser GPS verifies you are inside the classroom boundary.
                        </div>

                    </div>
                </div>

            </div>

            <!-- Diagnostics / Test Coordinates Simulator (Section 15 Testing Helper) -->
            <div class="card card-custom p-3 mb-4 shadow-sm bg-light">
                <button class="btn btn-link text-decoration-none btn-sm text-secondary p-0 w-100 text-center" type="button" data-bs-toggle="collapse" data-bs-target="#simulatorCollapse">
                    <i class="bi bi-sliders me-1"></i>Developer / Examiner Test Simulator (GPS Coordinates &amp; Payloads)
                </button>

                <div class="collapse mt-3" id="simulatorCollapse">
                    <div class="p-3 bg-white rounded-3 small border">
                        <div class="fw-bold text-dark mb-2 d-flex justify-content-between align-items-center">
                            <span>Simulate Student Coordinates</span>
                            <span class="badge bg-secondary-subtle text-secondary">Test Preset Helper</span>
                        </div>
                        
                        <p class="text-muted mb-2" style="font-size:0.8rem;">
                            Allows examiner testing inside vs outside classroom geo-fence without walking:
                        </p>

                        <div class="row g-2 mb-2">
                            <div class="col-5">
                                <label class="form-label text-muted x-small mb-1">Latitude</label>
                                <input type="number" step="0.00000001" id="test-lat" class="form-control form-control-sm font-mono" value="<?= $activeSession['room_lat'] ?? '12.97159870' ?>">
                            </div>
                            <div class="col-5">
                                <label class="form-label text-muted x-small mb-1">Longitude</label>
                                <input type="number" step="0.00000001" id="test-lon" class="form-control form-control-sm font-mono" value="<?= $activeSession['room_lng'] ?? '77.59456270' ?>">
                            </div>
                            <div class="col-2">
                                <label class="form-label text-muted x-small mb-1">Acc (m)</label>
                                <input type="number" id="test-acc" class="form-control form-control-sm font-mono" value="8">
                            </div>
                        </div>

                        <!-- Quick Preset Buttons -->
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <button type="button" class="btn btn-xs btn-outline-success py-1 px-2" onclick="setPreset('inside')">
                                <i class="bi bi-geo-fill me-1"></i>Inside Classroom (~10m)
                            </button>
                            <button type="button" class="btn btn-xs btn-outline-danger py-1 px-2" onclick="setPreset('outside')">
                                <i class="bi bi-sign-turn-right me-1"></i>Outside Classroom (~180m)
                            </button>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-muted x-small mb-1">Paste QR Payload Text or JSON (Alternative to Camera)</label>
                            <textarea id="manual-qr-text" class="form-control form-control-sm font-mono" rows="2" placeholder="EDUSYNC&#10;SESSION: ATD-20261008-001&#10;TOKEN: ...&#10;EXPIRES: ..."></textarea>
                        </div>

                        <button type="button" id="btn-manual-submit" class="btn btn-sm btn-primary w-100" onclick="submitSimulatedQR()">
                            <i class="bi bi-send-check me-1"></i>Process Simulated QR Scan
                        </button>
                    </div>
                </div>
            </div>

            <!-- Verification Results Container -->
            <div id="scan-result-container" class="mb-4" style="display: none;"></div>

        <?php endif; ?>

    </div>
</div>

<script src="/edu/assets/js/geolocation.js?v=<?= filemtime(__DIR__ . '/../assets/js/geolocation.js') ?>"></script>
<script src="/edu/assets/js/qr-scanner.js?v=<?= filemtime(__DIR__ . '/../assets/js/qr-scanner.js') ?>"></script>

<script>
window.activeSessionMethod = "<?= $sessionMethod ?>";
window.activeSessionId = <?= (int)($activeSession['id'] ?? 0) ?>;

let studentScanner = null;

document.addEventListener('DOMContentLoaded', function() {
    studentScanner = new StudentQRScanner({
        readerElementId: 'reader',
        statusElementId: 'scanner-status',
        resultContainerId: 'scan-result-container'
    });

    const btnOpen = document.getElementById('btn-open-camera');
    const btnStop = document.getElementById('btn-stop-camera');

    if (btnOpen) {
        btnOpen.addEventListener('click', async () => {
            btnOpen.style.display = 'none';
            btnStop.style.display = 'block';
            await studentScanner.startCamera();
        });
    }

    if (btnStop) {
        btnStop.addEventListener('click', async () => {
            await studentScanner.stopCamera();
            btnStop.style.display = 'none';
            btnOpen.style.display = 'block';
            document.getElementById('scanner-status').innerHTML = '<span class="text-muted small">Camera stopped. Click [ Open Camera ] to scan.</span>';
        });
    }

    // Auto-focus first PIN input if PIN tab active
    const pinD1 = document.getElementById('pin-d1');
    if (pinD1 && window.activeSessionMethod === 'PIN') {
        pinD1.focus();
    }
});

let activePinLength = <?= (int)$expectedPinLength ?>;

function setPinLength(len) {
    activePinLength = len;
    const b4 = document.getElementById('btn-pin-len-4');
    const b6 = document.getElementById('btn-pin-len-6');
    if (b4 && b6) {
        b4.className = len === 4 ? 'btn btn-primary' : 'btn btn-outline-secondary';
        b6.className = len === 6 ? 'btn btn-primary' : 'btn btn-outline-secondary';
    }
    const d5 = document.getElementById('pin-d5');
    const d6 = document.getElementById('pin-d6');
    if (d5) { d5.classList.toggle('d-none', len === 4); if (len === 4) d5.value = ''; }
    if (d6) { d6.classList.toggle('d-none', len === 4); if (len === 4) d6.value = ''; }
    const d1 = document.getElementById('pin-d1');
    if (d1) d1.focus();
}

// PIN Input digit handling
function onPinDigitInput(index, event) {
    const val = event.target.value;
    if (val.length === 1 && index < activePinLength) {
        document.getElementById(`pin-d${index + 1}`).focus();
    }
}

function onPinKeyDown(index, event) {
    if (event.key === 'Backspace' && !event.target.value && index > 1) {
        document.getElementById(`pin-d${index - 1}`).focus();
    }
}

function getEnteredPin() {
    let pin = '';
    for (let i = 1; i <= activePinLength; i++) {
        pin += (document.getElementById(`pin-d${i}`)?.value || '');
    }
    return pin.trim();
}

async function submitDirectPin() {
    const pin = getEnteredPin();
    if (pin.length !== 4 && pin.length !== 6) {
        EduSync.toast('Please enter the 4-digit or 6-digit attendance PIN.', 'warning');
        return;
    }
    await studentScanner.submitPinAttendance(pin, window.activeSessionId);
}

async function submitQRPinStep() {
    const pin = document.getElementById('qr-pin-code-input').value.trim();
    if (pin.length !== 4 && pin.length !== 6) {
        EduSync.toast('Please enter the 4-digit or 6-digit attendance PIN.', 'warning');
        return;
    }
    await studentScanner.submitQRPinAttendance(pin);
}

async function submitSimulatedQR() {
    const raw = document.getElementById('manual-qr-text').value.trim();
    if (!raw) {
        EduSync.toast('Please paste the QR payload text or JSON', 'warning');
        return;
    }
    await studentScanner.onScanSuccess(raw);
}

// Helper for test simulator presets
function setPreset(type) {
    const classLat = <?= (float)($activeSession['room_lat'] ?? 12.97159870) ?>;
    const classLng = <?= (float)($activeSession['room_lng'] ?? 77.59456270) ?>;

    const latInput = document.getElementById('test-lat');
    const lonInput = document.getElementById('test-lon');
    const accInput = document.getElementById('test-acc');

    if (type === 'inside') {
        // ~10 meters offset
        latInput.value = (classLat + 0.00008).toFixed(8);
        lonInput.value = (classLng + 0.00005).toFixed(8);
        accInput.value = "8";
        EduSync.toast("Coordinates set ~10m from classroom (Inside allowed radius).", "success");
    } else {
        // ~180 meters offset
        latInput.value = (classLat + 0.00160).toFixed(8);
        lonInput.value = (classLng + 0.00110).toFixed(8);
        accInput.value = "12";
        EduSync.toast("Coordinates set ~180m from classroom (Outside perimeter).", "warning");
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
