<?php
/**
 * EduSync Faculty: Enhanced Multi-Mode Attendance Setup & Live Session
 * Supports 3 Secure Attendance Modes:
 * 1. Dynamic QR Code Attendance (QR)
 * 2. 6-Digit PIN Code Attendance (PIN)
 * 3. Combined QR + PIN Attendance (QR_PIN)
 * 
 * Features:
 * - Dynamic Rotating QR Code with anti-replay protection
 * - 6-Digit Time-Limited PIN with live countdown timer
 * - Geo-fence Haversine perimeter verification
 * - Real-time Live Attendance Dashboard with attendee feed and Leaflet map
 */
$pageTitle = 'Faculty Attendance Setup & Live Session';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();

// Fetch subjects assigned to this faculty
$subStmt = $db->prepare("SELECT sub.* FROM subjects sub 
                         JOIN faculty_subjects fs ON sub.id = fs.subject_id 
                         WHERE fs.faculty_id = ?
                         UNION
                         SELECT * FROM subjects WHERE status='active'
                         ORDER BY subject_name");
$subStmt->execute([$facultyId]);
$subjects = $subStmt->fetchAll();

$sections = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
$classrooms = $db->query("SELECT id, 
                                 COALESCE(classroom_name, room_number) as classroom_name,
                                 COALESCE(building_name, building) as building_name,
                                 room_number, building, latitude, longitude,
                                 COALESCE(allowed_radius, allowed_radius_meters, 50) as allowed_radius,
                                 COALESCE(max_gps_accuracy, 100) as max_gps_accuracy
                          FROM classrooms WHERE status = 'active' ORDER BY classroom_name ASC")->fetchAll();

require_once __DIR__ . '/../services/TimetableService.php';

$timetableId = (int)($_GET['timetable_id'] ?? 0);
$timetableEntry = null;
$scheduleError = null;
$gpsError = null;

$preSubjectId = (int)($_GET['subject_id'] ?? 0);
$preSectionId = (int)($_GET['section_id'] ?? 0);
$preClassroomId = (int)($_GET['classroom_id'] ?? 0);
$preMethod = trim($_GET['method'] ?? 'QR');

if ($timetableId > 0) {
    $timetableEntry = TimetableService::getEntryById($timetableId);
    if (!$timetableEntry) {
        $scheduleError = "Referenced timetable entry #{$timetableId} was not found.";
    } elseif ((int)$timetableEntry['faculty_id'] !== $facultyId) {
        $scheduleError = "Unauthorized: You are not assigned to instruct this timetable class.";
        $timetableEntry = null;
    } else {
        $preSubjectId = (int)$timetableEntry['subject_id'];
        $preSectionId = (int)$timetableEntry['section_id'];
        $preClassroomId = (int)$timetableEntry['classroom_id'];

        if (empty($timetableEntry['latitude']) || empty($timetableEntry['longitude']) || ((float)$timetableEntry['latitude'] == 0.0 && (float)$timetableEntry['longitude'] == 0.0)) {
            $gpsError = "Geo-Fencing Configuration Error: Classroom '{$timetableEntry['room_number']}' has no valid geographical coordinates configured. An administrator must configure classroom coordinates before location-based attendance can begin.";
        }
    }
}
?>

<!-- Leaflet.js for Geo-Fence Map -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<style>
/* Enhanced PIN Display Styling */
.pin-display-container {
    background: linear-gradient(145deg, #0f172a, #1e293b);
    border-radius: 16px;
    padding: 2.2rem 1.8rem;
    color: #fff;
    box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.4), 0 8px 10px -6px rgba(15, 23, 42, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.1);
    position: relative;
    overflow: hidden;
}

.pin-display-container::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; height: 4px;
    background: linear-gradient(90deg, #3b82f6, #10b981, #f59e0b);
}

.pin-digit-group {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 0.6rem;
    margin: 1.2rem 0;
}

.pin-digit-box {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    width: 52px;
    height: 64px;
    font-size: 2.4rem;
    font-weight: 800;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    background: rgba(255, 255, 255, 0.08);
    border: 2px solid rgba(255, 255, 255, 0.2);
    border-radius: 12px;
    color: #38bdf8;
    text-shadow: 0 0 16px rgba(56, 189, 248, 0.5);
    transition: all 0.2s ease;
}

.method-choice-card {
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 1rem;
    cursor: pointer;
    transition: all 0.2s ease;
}

.method-choice-card:hover {
    border-color: #3b82f6;
    background: #f8fafc;
}

.form-check-input:checked ~ .method-choice-label .method-choice-card {
    border-color: #2563eb;
    background: #eff6ff;
}

.pulse-indicator {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background-color: #10b981;
    box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
    animation: pulse 1.6s infinite;
}

@keyframes pulse {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}
</style>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Enhanced Attendance Module</h2>
        <p class="text-muted mb-0">Multi-factor security: Dynamic QR Codes, 6-Digit PINs, and GPS Geo-Fencing.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/edu/faculty/attendance.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-clock-history me-1"></i>Attendance History
        </a>
    </div>
</div>

<?php if ($scheduleError): ?>
    <div class="alert alert-danger border-0 shadow-sm p-3 mb-4 d-flex align-items-center gap-2">
        <i class="bi bi-shield-x fs-4"></i>
        <div><strong>Schedule Error:</strong> <?= htmlspecialchars($scheduleError) ?></div>
    </div>
<?php endif; ?>

<?php if ($gpsError): ?>
    <div class="alert alert-warning border-0 shadow-sm p-3 mb-4 d-flex align-items-center gap-2">
        <i class="bi bi-geo-alt-fill fs-4 text-warning"></i>
        <div>
            <strong class="text-danger">Geo-Fencing Error:</strong> <?= htmlspecialchars($gpsError) ?>
            <div class="small mt-1 text-muted">Students cannot be verified by GPS without classroom coordinates. Please contact the administrator.</div>
        </div>
    </div>
<?php endif; ?>

<?php if ($timetableEntry && !$gpsError): ?>
    <div class="alert alert-success border-0 shadow-sm p-3 mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
        <div class="d-flex align-items-center gap-3">
            <span class="p-2 bg-success text-white rounded-circle"><i class="bi bi-calendar-check-fill fs-5"></i></span>
            <div>
                <strong class="text-success-emphasis d-block">Timetable Schedule Verified &bull; Active Instruction Slot</strong>
                <div class="small text-dark">
                    <b><?= htmlspecialchars($timetableEntry['subject_code']) ?></b> (<?= htmlspecialchars($timetableEntry['subject_name']) ?>) 
                    &bull; Section: <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($timetableEntry['section_name']) ?></span>
                    &bull; Classroom: <span class="badge bg-light text-dark border"><?= htmlspecialchars($timetableEntry['room_number']) ?></span>
                    &bull; Scheduled Time: <span class="font-mono text-dark fw-bold"><?= substr($timetableEntry['start_time'], 0, 5) ?> - <?= substr($timetableEntry['end_time'], 0, 5) ?></span>
                </div>
            </div>
        </div>
        <span class="badge bg-success px-3 py-2"><i class="bi bi-shield-check me-1"></i>Approved Session</span>
    </div>
<?php endif; ?>

<!-- ============================================================== -->
<!-- 1. SETUP FORM CARD (Sections 1, 2, 4, 8 Configuration Workflow)-->
<!-- ============================================================== -->
<div id="sessionSetupCard" class="card card-custom p-4 mb-4 shadow-sm">
    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-3">
        <div class="d-flex align-items-center gap-2">
            <span class="d-inline-flex p-2 bg-primary-subtle text-primary rounded-circle"><i class="bi bi-sliders fs-5"></i></span>
            <h5 class="fw-bold text-dark mb-0">Start Attendance Session</h5>
        </div>
        <span class="badge bg-light text-secondary border">Step 1: Session Parameters</span>
    </div>

    <form id="startAttendanceForm" onsubmit="startSession(event)">
        <input type="hidden" name="timetable_id" value="<?= $timetableId ?>">
        <div class="row g-3">
            
            <!-- Subject Selection -->
            <div class="col-md-4">
                <label class="form-label small fw-bold">Select Subject *</label>
                <select class="form-select" name="subject_id" id="subject_id" required>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= $sub['id'] ?>" <?= ($sub['id'] == $preSubjectId) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sub['subject_code']) ?> - <?= htmlspecialchars($sub['subject_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Section Selection -->
            <div class="col-md-4">
                <label class="form-label small fw-bold">Select Section *</label>
                <select class="form-select" name="section_id" id="section_id" required>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?= $sec['id'] ?>" <?= ($sec['id'] == $preSectionId) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sec['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Classroom Selection -->
            <div class="col-md-4">
                <label class="form-label small fw-bold">Select Classroom *</label>
                <select class="form-select" name="classroom_id" id="classroom_id" onchange="onClassroomChange()" required>
                    <?php foreach ($classrooms as $c): ?>
                        <option value="<?= $c['id'] ?>" 
                                data-name="<?= htmlspecialchars($c['classroom_name']) ?>"
                                data-building="<?= htmlspecialchars($c['building_name']) ?>"
                                data-lat="<?= $c['latitude'] ?>"
                                data-lon="<?= $c['longitude'] ?>"
                                data-radius="<?= $c['allowed_radius'] ?>"
                                <?= ($c['id'] == $preClassroomId) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['classroom_name']) ?> (<?= htmlspecialchars($c['building_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Classroom Location Details Preview -->
            <div class="col-12">
                <div class="card bg-light border-0 p-3 rounded-3" id="classroomDetailsPreview">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <div class="bg-primary text-white p-2 rounded-3">
                                <i class="bi bi-geo-alt fs-4"></i>
                            </div>
                            <div>
                                <strong class="text-dark" id="prev-name">Classroom</strong>
                                <div class="text-muted small">
                                    <span id="prev-bldg">Building</span> &bull; 
                                    GPS Coordinates: <code class="text-primary font-mono" id="prev-coords">0.000000, 0.000000</code>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6" id="prev-radius-badge">
                                Default Geo-Fence: 50m
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Attendance Method Selection (Section 1 Requirement) -->
            <div class="col-12">
                <label class="form-label small fw-bold d-block mb-2">Attendance Method *</label>
                <div class="row g-3">
                    <div class="col-md-4">
                        <input class="form-check-input visually-hidden" type="radio" name="attendance_method" id="method_qr" value="QR" <?= ($preMethod === 'QR' || !$preMethod) ? 'checked' : '' ?> onchange="onMethodChange()">
                        <label class="form-check-label w-100 method-choice-label" for="method_qr">
                            <div class="method-choice-card h-100">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="p-2 bg-primary-subtle text-primary rounded-circle"><i class="bi bi-qr-code fs-4"></i></span>
                                    <div>
                                        <div class="fw-bold text-dark">QR Code Attendance</div>
                                        <small class="text-muted">Dynamic rotating QR token + GPS geofence</small>
                                    </div>
                                </div>
                            </div>
                        </label>
                    </div>

                    <div class="col-md-4">
                        <input class="form-check-input visually-hidden" type="radio" name="attendance_method" id="method_pin" value="PIN" <?= ($preMethod === 'PIN') ? 'checked' : '' ?> onchange="onMethodChange()">
                        <label class="form-check-label w-100 method-choice-label" for="method_pin">
                            <div class="method-choice-card h-100">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="p-2 bg-warning-subtle text-warning-emphasis rounded-circle"><i class="bi bi-key-fill fs-4"></i></span>
                                    <div>
                                        <div class="fw-bold text-dark">PIN Code Attendance</div>
                                        <small class="text-muted">6-digit time-limited random PIN + GPS geofence</small>
                                    </div>
                                </div>
                            </div>
                        </label>
                    </div>

                    <div class="col-md-4">
                        <input class="form-check-input visually-hidden" type="radio" name="attendance_method" id="method_qr_pin" value="QR_PIN" <?= ($preMethod === 'QR_PIN') ? 'checked' : '' ?> onchange="onMethodChange()">
                        <label class="form-check-label w-100 method-choice-label" for="method_qr_pin">
                            <div class="method-choice-card h-100">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="p-2 bg-info-subtle text-info-emphasis rounded-circle"><i class="bi bi-shield-lock-fill fs-4"></i></span>
                                    <div>
                                        <div class="fw-bold text-dark">QR + PIN Attendance</div>
                                        <small class="text-muted">Dual factor: Scan QR + Enter PIN + GPS geofence</small>
                                    </div>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Parameters: Duration, Radius, Start Time, End Time, Expiration -->
            <div class="col-md-3">
                <label class="form-label small fw-bold">Attendance Duration</label>
                <select class="form-select" name="session_duration" id="session_duration" onchange="recalculateEndTime()">
                    <option value="15">15 minutes</option>
                    <option value="30" selected>30 minutes</option>
                    <option value="45">45 minutes</option>
                    <option value="60">60 minutes</option>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold">Attendance Start Time</label>
                <input type="time" class="form-control" name="start_time" id="start_time" value="<?= date('H:i') ?>" onchange="recalculateEndTime()" required>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold">Attendance End Time</label>
                <input type="time" class="form-control" name="end_time" id="end_time" value="<?= date('H:i', time() + 1800) ?>" required>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold">Geo-Fence Radius</label>
                <div class="input-group">
                    <input type="number" class="form-control font-mono" name="geo_fence_radius" id="geo_fence_radius" value="50" min="10" max="300" required>
                    <span class="input-group-text">meters</span>
                </div>
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-bold" id="expiration-label">Token / PIN Expiration Time *</label>
                <select class="form-select" name="expiration_seconds" id="expiration_seconds">
                    <option value="30">30 seconds (High Security)</option>
                    <option value="60" selected>60 seconds (Standard Recommended)</option>
                    <option value="120">120 seconds (Large Hall)</option>
                </select>
                <div class="form-text small text-muted" id="expiration-help">Code automatically rotates when timer expires.</div>
            </div>

            <div class="col-12 mt-4 pt-2 border-top">
                <button type="submit" class="btn btn-primary px-4 py-2 fw-bold shadow-sm">
                    <i class="bi bi-play-circle-fill me-2"></i>Start Attendance
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ============================================================== -->
<!-- 2. FACULTY LIVE ATTENDANCE SCREEN (Sections 5 & 17 Displays)   -->
<!-- ============================================================== -->
<div id="activeSessionDisplay" style="display:none;">

    <!-- Live Session Header Banner -->
    <div class="alert alert-success border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between p-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="pulse-indicator"></span>
            <div>
                <strong class="text-success fs-5">Active Attendance Session Broadcasting</strong>
                <div class="text-muted small">Real-time attendance tracking active with server-side GPS geofence enforcement.</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-white text-dark border font-mono px-3 py-2 fs-6" id="live-session-code">ATD-00000000-000</span>
            <span class="badge bg-primary px-3 py-2 fs-6" id="live-method-badge">QR Code</span>
            <button class="btn btn-danger btn-sm px-3" onclick="endSession()">
                <i class="bi bi-stop-circle me-1"></i>End Attendance
            </button>
        </div>
    </div>

    <!-- Live Metrics Counters Row -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 text-center border-start border-4 border-secondary shadow-sm">
                <span class="text-muted small text-uppercase fw-bold">Total Students</span>
                <h3 class="fw-bold text-dark mt-1 mb-0" id="total-students">0</h3>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 text-center border-start border-4 border-success shadow-sm">
                <span class="text-muted small text-uppercase fw-bold">Students Present</span>
                <h3 class="fw-bold text-success mt-1 mb-0" id="attendee-count">0</h3>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 text-center border-start border-4 border-warning shadow-sm">
                <span class="text-muted small text-uppercase fw-bold">Students Pending</span>
                <h3 class="fw-bold text-warning-emphasis mt-1 mb-0" id="pending-count">0</h3>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 text-center border-start border-4 border-danger shadow-sm">
                <span class="text-muted small text-uppercase fw-bold">Failed Attempts</span>
                <h3 class="fw-bold text-danger mt-1 mb-0" id="failed-count">0</h3>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">

        <!-- Left Column: Attendance Verification Console (Dynamic QR and/or PIN Box) -->
        <div class="col-lg-5" id="verificationConsoleCol">
            
            <!-- A. QR CODE DISPLAY BOX (for QR & QR_PIN modes) -->
            <div class="card card-custom p-4 text-center mb-3 shadow-sm border-primary" id="qrDisplayCard" style="display:none;">
                <div class="border-bottom pb-2 mb-3 text-start d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">Dynamic QR Code</h5>
                        <div class="text-muted small" id="live-subject-name">Subject</div>
                    </div>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Anti-Replay</span>
                </div>

                <!-- Dynamic QR Holder -->
                <div class="qr-canvas-holder mx-auto my-2 p-3 bg-white rounded-3 shadow-inner border" style="display:inline-block;">
                    <div id="qr-canvas"></div>
                </div>

                <!-- QR Countdown Timer -->
                <div class="my-3">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fs-6 font-mono" id="qr-timer">
                        Expires in: 60 seconds
                    </span>
                    <small class="text-muted d-block mt-1">Refreshes dynamically to prevent photo sharing</small>
                </div>

                <div class="d-flex justify-content-center gap-2 mt-2">
                    <button type="button" class="btn btn-outline-primary btn-sm px-3" onclick="window.activeAttendance.refreshToken()">
                        <i class="bi bi-arrow-repeat me-1"></i>[ Refresh QR ]
                    </button>
                </div>
            </div>

            <!-- B. PIN CODE DISPLAY BOX (for PIN & QR_PIN modes - Section 5 Requirement) -->
            <div class="pin-display-container text-center mb-3 shadow" id="pinDisplayCard" style="display:none;">
                <div class="text-uppercase tracking-wider small fw-bold text-light opacity-75 mb-1">
                    <i class="bi bi-shield-check me-1"></i>ATTENDANCE SESSION PIN
                </div>

                <!-- 6-Digit PIN Display -->
                <div class="pin-digit-group" id="pin-display">
                    <span class="pin-digit-box">-</span>
                    <span class="pin-digit-box">-</span>
                    <span class="pin-digit-box">-</span>
                    <span class="pin-digit-box">-</span>
                    <span class="pin-digit-box">-</span>
                    <span class="pin-digit-box">-</span>
                </div>

                <div class="my-2">
                    <span class="badge bg-light text-dark font-mono px-3 py-2 fs-6 shadow-sm" id="pin-timer">
                        PIN expires in: 00:60
                    </span>
                </div>

                <div class="d-flex justify-content-center gap-3 mt-3">
                    <button type="button" class="btn btn-outline-light btn-sm px-3" onclick="window.activeAttendance.rotatePIN()">
                        <i class="bi bi-arrow-clockwise me-1"></i>[ Rotate PIN ]
                    </button>
                </div>

                <div class="text-white-50 x-small mt-3">
                    Students must enter this PIN and be physically inside classroom radius.
                </div>
            </div>

        </div>

        <!-- Right Column: Verified Attendees Live Feed & Leaflet Geo-Fence Map -->
        <div class="col-lg-7">
            <div class="card card-custom h-100 shadow-sm overflow-hidden">
                <div class="card-header bg-white border-bottom p-3">
                    <ul class="nav nav-pills card-header-pills" id="liveViewTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active py-1 px-3" id="tab-list-btn" data-bs-toggle="pill" data-bs-target="#tab-list">
                                <i class="bi bi-people-fill me-1"></i>Verified Students
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-1 px-3" id="tab-map-btn" data-bs-toggle="pill" data-bs-target="#tab-map" onclick="invalidateMapSize()">
                                <i class="bi bi-map-fill me-1"></i>Geo-Fence Map
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="card-body p-0">
                    <div class="tab-content h-100">
                        
                        <!-- Tab 1: Live Attendees List -->
                        <div class="tab-pane fade show active p-3" id="tab-list">
                            <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                                <table class="table-custom mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Student Details</th>
                                            <th>Method</th>
                                            <th>Distance</th>
                                            <th>Marked Time</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="attendee-list-body">
                                        <tr><td colspan="6" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2 text-primary"></div>Waiting for students to check in...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Tab 2: Leaflet Attendance Geo-Fence Map -->
                        <div class="tab-pane fade p-3" id="tab-map">
                            <div id="attendance-map" style="width: 100%; height: 420px; border-radius: 8px;" class="border"></div>
                            <div class="small text-muted mt-2 d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-info-circle me-1"></i>Blue circle shows configured classroom geo-fence radius. Green markers show verified student GPS positions.</span>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="/edu/assets/js/attendance.js"></script>
<script>
let activeSessionId = null;

function onClassroomChange() {
    const sel = document.getElementById('classroom_id');
    const opt = sel.options[sel.selectedIndex];
    if (!opt) return;

    const name = opt.getAttribute('data-name');
    const bldg = opt.getAttribute('data-building');
    const lat = opt.getAttribute('data-lat');
    const lon = opt.getAttribute('data-lon');
    const radius = opt.getAttribute('data-radius');

    document.getElementById('prev-name').textContent = name;
    document.getElementById('prev-bldg').textContent = bldg;
    document.getElementById('prev-coords').textContent = `${lat}, ${lon}`;
    document.getElementById('prev-radius-badge').textContent = `Default Geo-Fence: ${radius}m`;
    document.getElementById('geo_fence_radius').value = radius;
}

function onMethodChange() {
    const method = document.querySelector('input[name="attendance_method"]:checked')?.value || 'QR';
    const expLabel = document.getElementById('expiration-label');
    const expHelp = document.getElementById('expiration-help');

    if (method === 'QR') {
        expLabel.textContent = 'QR Code Expiration Time *';
        expHelp.textContent = 'Dynamic QR rotates automatically on this interval.';
    } else if (method === 'PIN') {
        expLabel.textContent = 'PIN Code Expiration Time *';
        expHelp.textContent = 'Temporary PIN rotates automatically on this interval.';
    } else {
        expLabel.textContent = 'QR & PIN Expiration Time *';
        expHelp.textContent = 'Both QR code and PIN rotate automatically on this interval.';
    }
}

function recalculateEndTime() {
    const startTimeStr = document.getElementById('start_time').value;
    const durationMins = parseInt(document.getElementById('session_duration').value, 10) || 30;

    if (!startTimeStr) return;
    const [h, m] = startTimeStr.split(':').map(Number);
    const date = new Date();
    date.setHours(h);
    date.setMinutes(m + durationMins);

    const endH = String(date.getHours()).padStart(2, '0');
    const endM = String(date.getMinutes()).padStart(2, '0');
    document.getElementById('end_time').value = `${endH}:${endM}`;
}

document.addEventListener('DOMContentLoaded', () => {
    onClassroomChange();
    onMethodChange();
    recalculateEndTime();
});

function invalidateMapSize() {
    setTimeout(() => {
        if (window.activeAttendance && window.activeAttendance.map) {
            window.activeAttendance.map.invalidateSize();
        }
    }, 200);
}

async function startSession(e) {
    e.preventDefault();
    const form = document.getElementById('startAttendanceForm');
    const formData = new FormData(form);

    const res = await EduSync.api('/edu/api/attendance/create-session.php', 'POST', formData);
    if (res.success && res.data) {
        EduSync.toast(res.message, 'success');
        activeSessionId = res.data.session_id;

        document.getElementById('sessionSetupCard').style.display = 'none';
        document.getElementById('activeSessionDisplay').style.display = 'block';

        document.getElementById('live-session-code').textContent = res.data.session_code;
        const method = res.data.attendance_method || 'QR';
        
        const methodBadgeEl = document.getElementById('live-method-badge');
        if (method === 'QR') {
            methodBadgeEl.textContent = 'QR Code Attendance';
            methodBadgeEl.className = 'badge bg-primary px-3 py-2 fs-6';
            document.getElementById('qrDisplayCard').style.display = 'block';
            document.getElementById('pinDisplayCard').style.display = 'none';
        } else if (method === 'PIN') {
            methodBadgeEl.textContent = 'PIN Code Attendance';
            methodBadgeEl.className = 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 fs-6';
            document.getElementById('qrDisplayCard').style.display = 'none';
            document.getElementById('pinDisplayCard').style.display = 'block';
        } else {
            methodBadgeEl.textContent = 'QR + PIN Attendance';
            methodBadgeEl.className = 'badge bg-info-subtle text-info-emphasis border border-info-subtle px-3 py-2 fs-6';
            document.getElementById('qrDisplayCard').style.display = 'block';
            document.getElementById('pinDisplayCard').style.display = 'block';
        }

        const subjText = document.getElementById('subject_id').selectedOptions[0].text;
        const secText = document.getElementById('section_id').selectedOptions[0].text;
        const roomText = document.getElementById('classroom_id').selectedOptions[0].text;

        document.getElementById('live-subject-name').textContent = `${subjText} (${secText} • ${roomText})`;

        // Initialize Dynamic Attendance Controller
        window.activeAttendance = new DynamicQRAttendance({
            sessionId: activeSessionId,
            attendanceMethod: method,
            expirationSeconds: res.data.expiration_seconds || 60,
            initialPin: res.data.pin_code || '------',
            qrContainerId: 'qr-canvas',
            qrTimerElementId: 'qr-timer',
            pinElementId: 'pin-display',
            pinTimerElementId: 'pin-timer',
            totalStudentsElementId: 'total-students',
            presentCountElementId: 'attendee-count',
            pendingCountElementId: 'pending-count',
            failedCountElementId: 'failed-count',
            attendeeTableBodyId: 'attendee-list-body',
            classroom: res.data.classroom
        });

        if (res.data.qr_payload && (method === 'QR' || method === 'QR_PIN')) {
            window.activeAttendance.renderQR(res.data.qr_payload);
        }

        window.activeAttendance.init();
    } else {
        EduSync.toast(res.message || 'Failed to start session', 'danger');
    }
}

async function endSession() {
    if (!confirm('Are you sure you want to conclude this attendance session? All credentials (QR and PIN) will immediately become invalid.')) return;
    
    const res = await EduSync.api('/edu/api/attendance/end-session.php', 'POST', {
        session_id: activeSessionId
    });

    if (res.success) {
        EduSync.toast('Attendance session closed successfully.', 'success');
        if (window.activeAttendance) window.activeAttendance.destroy();
        setTimeout(() => {
            window.location.href = '/edu/faculty/attendance.php';
        }, 1000);
    } else {
        EduSync.toast(res.message || 'Error closing session', 'danger');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
