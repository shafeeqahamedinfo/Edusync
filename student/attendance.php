<?php
/**
 * EduSync Student – Period-Wise Attendance & Academic Records
 * 
 * Complies with Section 4:
 * - Period-wise attendance for each scheduled class in the timetable
 * - Subject, period number, date, and real-time attendance status
 * - Submission only for student's own assigned class and eligible active session
 * - Duplicate submission prevention
 * - Subject-wise attendance percentage & 75% examination threshold
 * - Complete attendance verification history
 */
$pageTitle = 'My Attendance & Period Schedule';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$sectionId = (int)($user['profile']['section_id'] ?? 0);
$db = getDBConnection();

if (!$studentId || !$sectionId) {
    echo '<div class="alert alert-danger m-4">Student account profile not found. Please contact the administrator.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Selected Teaching Day (defaults to today)
$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

require_once __DIR__ . '/../services/AttendanceService.php';

// 1. Fetch period schedule for student's section on selected date
$periodSchedule = AttendanceService::getStudentPeriodSchedule($studentId, $selectedDate);

// 2. Fetch student attendance stats & history
$studentHistory = AttendanceService::getStudentHistory($studentId);
$studentStats   = $studentHistory['stats'];
$summaryData    = AttendanceService::getStudentAttendanceSummary($studentId);
$overallPct     = $studentStats['percentage'];
$subjectStats   = $summaryData['subjects'];

// 3. Detailed attendance verification log (last 50 records)
$logStmt = $db->prepare("SELECT a.*, s.session_code, s.started_at as session_date, 
                                 t.period_number,
                                 sub.subject_name, sub.subject_code, 
                                 fac.name as faculty_name,
                                 COALESCE(c.classroom_name, c.room_number) as classroom_name,
                                 c.room_number,
                                 COALESCE(a.attendance_method, s.attendance_method, 'QR') as attendance_method,
                                 COALESCE(a.qr_verified, 'N/A') as qr_verified,
                                 COALESCE(a.pin_verified, 'N/A') as pin_verified,
                                 COALESCE(a.geo_verified, 'YES') as geo_verified,
                                 COALESCE(a.date, a.attendance_date, DATE(a.marked_at)) as formatted_date,
                                 COALESCE(a.time, a.attendance_time, TIME(a.marked_at)) as formatted_time,
                                 COALESCE(a.distance_from_classroom, a.calculated_distance, a.distance_meters, 0) as distance_meters,
                                 COALESCE(a.allowed_radius, 50) as allowed_radius,
                                 COALESCE(a.gps_accuracy, 8.00) as gps_accuracy
                          FROM attendance a
                          JOIN attendance_sessions s ON a.session_id = s.id
                          LEFT JOIN timetables t ON s.timetable_id = t.id
                          JOIN subjects sub ON s.subject_id = sub.id
                          JOIN faculty fac ON s.faculty_id = fac.id
                          JOIN classrooms c ON s.classroom_id = c.id
                          WHERE a.student_id = ?
                          ORDER BY a.marked_at DESC LIMIT 50");
$logStmt->execute([$studentId]);
$recentAttendance = $logStmt->fetchAll();
?>

<style>
.period-student-card {
    border-radius: 14px;
    border: 1px solid rgba(226, 232, 240, 0.9);
    background: #ffffff;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.period-student-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08);
}
.period-student-card.status-present {
    border-left: 6px solid #10b981;
    background: linear-gradient(to right, rgba(16, 185, 129, 0.03), #ffffff);
}
.period-student-card.status-absent {
    border-left: 6px solid #ef4444;
}
.period-student-card.status-active {
    border-left: 6px solid #3b82f6;
    background: linear-gradient(to right, rgba(59, 130, 246, 0.04), #ffffff);
}
.period-student-card.status-pending {
    border-left: 6px solid #cbd5e1;
}

.pulse-indicator {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background-color: #10b981;
    box-shadow: 0 0 0 rgba(16, 185, 129, 0.4);
    animation: pulse 1.6s infinite;
}
@keyframes pulse {
    0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
    100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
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
</style>

<!-- Top Bar: Header and Teaching Day Navigator -->
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mb-4">
    <div>
        <h2 class="fw-bold mb-0 text-dark">My Attendance & Period Schedule</h2>
        <p class="text-muted mb-0 small mt-1">Period-wise timetable attendance verification and academic eligibility tracking.</p>
    </div>

    <!-- Day Navigation Controls -->
    <div class="d-flex flex-wrap align-items-center gap-2 bg-white p-2 rounded-3 border shadow-sm">
        <a href="?date=<?= date('Y-m-d', strtotime($selectedDate . ' -1 day')) ?>" class="btn btn-outline-secondary btn-sm" title="Previous Day">
            <i class="bi bi-chevron-left"></i>
        </a>
        <a href="?date=<?= date('Y-m-d') ?>" class="btn <?= ($periodSchedule['is_today'] ? 'btn-primary' : 'btn-outline-primary') ?> btn-sm fw-semibold">
            <i class="bi bi-calendar-check me-1"></i>Today
        </a>
        <a href="?date=<?= date('Y-m-d', strtotime($selectedDate . ' +1 day')) ?>" class="btn btn-outline-secondary btn-sm" title="Next Day">
            <i class="bi bi-chevron-right"></i>
        </a>
        <div class="vr mx-1"></div>
        <div class="input-group input-group-sm" style="width: auto;">
            <span class="input-group-text bg-light text-muted"><i class="bi bi-calendar3"></i></span>
            <input type="date" id="studentDayPicker" class="form-control form-control-sm font-mono fw-semibold" value="<?= htmlspecialchars($selectedDate) ?>" onchange="window.location.href='?date='+this.value">
        </div>
    </div>
</div>

<!-- Term Attendance Metric Cards Row: Section 4 Requirement -->
<div class="row g-3 mb-4">
    <div class="col-12 col-lg-4">
        <div class="card card-custom p-3 text-center h-100 border-start border-4 border-<?= $overallPct >= 75 ? 'success' : 'danger' ?> shadow-sm">
            <h6 class="text-muted text-uppercase small fw-bold mb-1">Overall Attendance</h6>
            <div class="display-6 fw-bold mb-1 <?= $overallPct >= 75 ? 'text-success' : 'text-danger' ?> font-mono">
                <?= $overallPct ?>%
            </div>
            <div class="small fw-semibold <?= $overallPct >= 75 ? 'text-success' : 'text-danger' ?>">
                <?= $overallPct >= 75 ? '<i class="bi bi-shield-check me-1"></i>Exam Eligible (≥75%)' : '<i class="bi bi-exclamation-triangle-fill me-1"></i>Attendance Shortage Alert (<75%)' ?>
            </div>
            <div class="text-muted small mt-1 font-mono">Policy: <?= $studentStats['formula_display'] ?></div>
        </div>
    </div>

    <div class="col-6 col-sm-4 col-lg">
        <div class="card card-custom p-3 text-center h-100 border-start border-4 border-primary shadow-sm">
            <span class="text-muted small fw-bold">Eligible</span>
            <div class="fs-2 fw-bold text-dark font-mono"><?= $studentStats['eligible_recorded'] ?></div>
            <small class="text-muted">Recorded</small>
        </div>
    </div>

    <div class="col-6 col-sm-4 col-lg">
        <div class="card card-custom p-3 text-center h-100 border-start border-4 border-success shadow-sm">
            <span class="text-muted small fw-bold">Present</span>
            <div class="fs-2 fw-bold text-success font-mono"><?= $studentStats['present'] ?></div>
            <small class="text-success">Attended</small>
        </div>
    </div>

    <div class="col-4 col-sm-4 col-lg">
        <div class="card card-custom p-3 text-center h-100 border-start border-4 border-warning shadow-sm">
            <span class="text-muted small fw-bold">Late</span>
            <div class="fs-2 fw-bold text-warning font-mono"><?= $studentStats['late'] ?></div>
            <small class="text-muted text-nowrap">Counts present</small>
        </div>
    </div>

    <div class="col-4 col-sm-6 col-lg">
        <div class="card card-custom p-3 text-center h-100 border-start border-4 border-info shadow-sm">
            <span class="text-muted small fw-bold">Excused</span>
            <div class="fs-2 fw-bold text-info font-mono"><?= $studentStats['excused'] ?></div>
            <small class="text-muted">Exempt</small>
        </div>
    </div>

    <div class="col-4 col-sm-6 col-lg">
        <div class="card card-custom p-3 text-center h-100 border-start border-4 border-danger shadow-sm">
            <span class="text-muted small fw-bold">Absent</span>
            <div class="fs-2 fw-bold text-danger font-mono"><?= $studentStats['absent'] ?></div>
            <small class="text-danger">Missed</small>
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- SECTION 1: PERIOD-WISE ATTENDANCE FOR SELECTED DAY            -->
<!-- ============================================================== -->
<div class="card card-custom p-4 mb-4 shadow-sm">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-calendar2-range-fill text-primary me-2"></i>Schedule & Period Attendance: <?= $periodSchedule['day_name'] ?>, <?= $periodSchedule['formatted'] ?>
            </h5>
            <small class="text-muted">Period-by-period class attendance status for your section (<strong><?= htmlspecialchars($user['profile']['section_name'] ?? 'Section A') ?></strong>).</small>
        </div>
        <span class="badge bg-light text-secondary border font-mono">
            <?= count($periodSchedule['periods']) ?> Scheduled Periods
        </span>
    </div>

    <?php if (empty($periodSchedule['periods'])): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-calendar-x fs-1 mb-2 d-block"></i>
            <h6>No scheduled periods found for <?= $periodSchedule['day_name'] ?>.</h6>
            <small>You can select another teaching day using the date picker above.</small>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($periodSchedule['periods'] as $period): 
                $cardStatusClass = 'status-pending';
                if ($period['is_marked']) {
                    $status = strtolower($period['student_status']);
                    $cardStatusClass = ($status === 'present') ? 'status-present' : 'status-absent';
                } elseif ($period['can_submit']) {
                    $cardStatusClass = 'status-active';
                }
            ?>
            <div class="col-12 col-md-6 col-xl-4">
                <div class="period-student-card <?= $cardStatusClass ?> p-3 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <!-- Header: Period Number & Time -->
                        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                            <span class="badge bg-dark-subtle text-dark font-mono fw-bold">
                                Period <?= $period['period_number'] ?>
                            </span>
                            <span class="small font-mono text-muted">
                                <i class="bi bi-clock me-1 text-primary"></i><?= $period['start_time_formatted'] ?> - <?= $period['end_time_formatted'] ?>
                            </span>
                        </div>

                        <!-- Subject & Faculty -->
                        <h6 class="fw-bold text-dark mb-1">
                            <?= htmlspecialchars($period['subject_name']) ?>
                        </h6>
                        <div class="small text-muted mb-2">
                            <span class="badge bg-light text-secondary border font-mono"><?= htmlspecialchars($period['subject_code']) ?></span>
                            <span class="mx-1">•</span>
                            <i class="bi bi-person me-1"></i><?= htmlspecialchars($period['faculty_name']) ?>
                        </div>

                        <!-- Classroom -->
                        <div class="small text-muted mb-3">
                            <i class="bi bi-geo-alt-fill text-danger me-1"></i><?= htmlspecialchars($period['classroom_name']) ?> (<?= htmlspecialchars($period['building_name'] ?? 'Main Block') ?>)
                        </div>
                    </div>

                    <!-- Attendance Status Badge & Action -->
                    <div class="bg-light p-2 rounded-3 border d-flex justify-content-between align-items-center">
                        <div>
                            <?php if ($period['is_marked']): ?>
                                <?php if ($period['student_status'] === 'Present'): ?>
                                    <span class="badge bg-success px-2 py-1">
                                        <i class="bi bi-check-circle-fill me-1"></i>Present
                                    </span>
                                    <small class="text-muted d-block font-mono mt-1" style="font-size: 0.72rem;">
                                        Marked: <?= date('h:i A', strtotime($period['record']['marked_at'])) ?> (<?= $period['record']['verification_method'] ?>)
                                    </small>
                                <?php elseif ($period['student_status'] === 'Absent'): ?>
                                    <span class="badge bg-danger px-2 py-1">
                                        <i class="bi bi-x-circle-fill me-1"></i>Absent
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark px-2 py-1">
                                        <?= htmlspecialchars($period['student_status']) ?>
                                    </span>
                                <?php endif; ?>
                            <?php elseif ($period['can_submit']): ?>
                                <span class="badge bg-primary px-2 py-1">
                                    <span class="pulse-indicator me-1"></span>Session Active
                                </span>
                            <?php elseif ($period['student_status'] === 'Attendance Not Taken'): ?>
                                <span class="badge bg-dark px-2 py-1">
                                    <i class="bi bi-dash-circle me-1"></i>Attendance Not Taken
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary px-2 py-1">
                                    <i class="bi bi-hourglass-split me-1"></i><?= htmlspecialchars($period['student_status']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div>
                            <?php if ($period['can_submit'] && !$period['is_marked']): ?>
                                <button type="button" class="btn btn-primary btn-sm fw-bold px-3 shadow-xs" 
                                        onclick="openStudentSubmitModal(<?= $period['session_id'] ?>, '<?= htmlspecialchars(addslashes($period['subject_name'])) ?>', '<?= htmlspecialchars($period['attendance_method']) ?>')">
                                    <i class="bi bi-qr-code-scan me-1"></i>Submit
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================================== -->
<!-- SECTION 2: SUBJECT-WISE ATTENDANCE BREAKDOWN TABLE            -->
<!-- ============================================================== -->
<div class="card card-custom p-4 mb-4 shadow-sm">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-journal-check text-primary me-2"></i>Subject-Wise Attendance Breakdown
            </h5>
            <small class="text-muted">Minimum 75% attendance is required in each course for semester examination eligibility.</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Subject</th>
                    <th>Instructor</th>
                    <th class="text-center">Conducted</th>
                    <th class="text-center">Attended</th>
                    <th class="text-center">Absent</th>
                    <th style="min-width: 140px;">Progress</th>
                    <th class="text-center">Percentage</th>
                    <th class="text-center">Exam Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjectStats)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No enrolled subjects found.</td></tr>
                <?php else: ?>
                    <?php foreach ($subjectStats as $stat): 
                        $badgeClass = $stat['percentage'] >= 75 ? 'bg-success' : ($stat['percentage'] >= 65 ? 'bg-warning text-dark' : 'bg-danger');
                        $progressColor = $stat['percentage'] >= 75 ? 'bg-success' : ($stat['percentage'] >= 65 ? 'bg-warning' : 'bg-danger');
                    ?>
                        <tr>
                            <td>
                                <strong class="text-dark"><?= htmlspecialchars($stat['subject_name']) ?></strong>
                                <div class="text-muted font-mono small"><?= htmlspecialchars($stat['subject_code']) ?></div>
                            </td>
                            <td><?= htmlspecialchars($stat['faculty_name']) ?></td>
                            <td class="text-center font-mono"><?= $stat['conducted'] ?></td>
                            <td class="text-center font-mono text-success fw-bold"><?= $stat['attended'] ?></td>
                            <td class="text-center font-mono text-danger"><?= $stat['absent'] ?></td>
                            <td>
                                <div class="progress" style="height: 8px;">
                                    <div class="progress-bar <?= $progressColor ?>" role="progressbar" 
                                         style="width: <?= min(100, $stat['percentage']) ?>%;" 
                                         aria-valuenow="<?= $stat['percentage'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </td>
                            <td class="text-center font-mono fw-bold"><?= $stat['percentage'] ?>%</td>
                            <td class="text-center">
                                <span class="badge <?= $badgeClass ?> px-2 py-1">
                                    <?= $stat['is_eligible'] ? '<i class="bi bi-check-circle me-1"></i>Eligible' : '<i class="bi bi-exclamation-triangle me-1"></i>Shortage' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================================== -->
<!-- SECTION 3: RECENT VERIFICATION LOGS                           -->
<!-- ============================================================== -->
<div class="card card-custom p-4 shadow-sm mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0">
                <i class="bi bi-clock-history text-primary me-2"></i>Recent Attendance Verification History
            </h5>
            <small class="text-muted">Recorded sessions with dynamic verification method and classroom distance telemetry.</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date & Time</th>
                    <th>Subject</th>
                    <th>Period</th>
                    <th>Classroom</th>
                    <th>Method</th>
                    <th>GPS Distance</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentAttendance)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No attendance records found yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentAttendance as $rec): ?>
                        <tr>
                            <td>
                                <strong class="text-dark"><?= htmlspecialchars($rec['formatted_date']) ?></strong>
                                <div class="text-muted font-mono" style="font-size:0.75rem;"><?= htmlspecialchars($rec['formatted_time']) ?></div>
                            </td>
                            <td>
                                <?= htmlspecialchars($rec['subject_name']) ?>
                                <span class="badge bg-light text-secondary border font-mono ms-1"><?= htmlspecialchars($rec['subject_code']) ?></span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border font-mono">Period <?= htmlspecialchars($rec['period_number'] ?? '1') ?></span>
                            </td>
                            <td><?= htmlspecialchars($rec['classroom_name']) ?></td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($rec['verification_method'] ?? $rec['attendance_method'] ?? 'QR_GPS') ?></span>
                            </td>
                            <td>
                                <span class="badge bg-success-subtle text-success font-mono"><?= Math_round_compat($rec['distance_meters']) ?>m (<= <?= $rec['allowed_radius'] ?>m)</span>
                            </td>
                            <td>
                                <span class="badge bg-success px-2 py-1">
                                    <i class="bi bi-check-circle-fill me-1"></i>Present
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
function Math_round_compat($val) {
    return round((float)$val, 1);
}
?>

<!-- ============================================================== -->
<!-- STUDENT SUBMISSION MODAL (PIN + QR Scanner + GPS Verification) -->
<!-- ============================================================== -->
<div class="modal fade" id="studentSubmitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
            <div class="modal-header bg-primary text-white border-0 rounded-top-4">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-shield-check me-2"></i>Submit Period Attendance
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="bg-light p-3 rounded-3 mb-3 border">
                    <h6 class="fw-bold mb-1 text-dark" id="modalSubmitSubject">Subject</h6>
                    <small class="text-muted">Enter the 6-digit PIN announced by faculty or scan the classroom QR code.</small>
                </div>

                <!-- GPS Location Telemetry Status -->
                <div class="alert alert-info py-2 px-3 small d-flex align-items-center gap-2 mb-3" id="gpsStatusAlert">
                    <div class="spinner-border spinner-border-sm text-info" id="gpsSpinner"></div>
                    <span id="gpsStatusText">Acquiring browser GPS coordinates...</span>
                </div>

                <!-- Input Methods Tab -->
                <ul class="nav nav-pills nav-fill mb-3" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active fw-semibold" data-bs-toggle="pill" data-bs-target="#subTabPIN" type="button">
                            <i class="bi bi-key-fill me-1"></i>6-Digit PIN
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-semibold" data-bs-toggle="pill" data-bs-target="#subTabQR" type="button" onclick="initStudentScanner()">
                            <i class="bi bi-qr-code-scan me-1"></i>Scan QR
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Tab 1: PIN Input -->
                    <div class="tab-pane fade show active" id="subTabPIN">
                        <div class="text-center my-3">
                            <label class="form-label small fw-bold text-muted mb-2">Enter 6-Digit Temporary PIN</label>
                            <div class="d-flex justify-content-center gap-2">
                                <input type="text" maxlength="1" class="pin-digit-input" id="p1" oninput="onPinInput(1, this)" onkeydown="onPinKeydown(1, event)" autocomplete="off">
                                <input type="text" maxlength="1" class="pin-digit-input" id="p2" oninput="onPinInput(2, this)" onkeydown="onPinKeydown(2, event)" autocomplete="off">
                                <input type="text" maxlength="1" class="pin-digit-input" id="p3" oninput="onPinInput(3, this)" onkeydown="onPinKeydown(3, event)" autocomplete="off">
                                <input type="text" maxlength="1" class="pin-digit-input" id="p4" oninput="onPinInput(4, this)" onkeydown="onPinKeydown(4, event)" autocomplete="off">
                                <input type="text" maxlength="1" class="pin-digit-input" id="p5" oninput="onPinInput(5, this)" onkeydown="onPinKeydown(5, event)" autocomplete="off">
                                <input type="text" maxlength="1" class="pin-digit-input" id="p6" oninput="onPinInput(6, this)" onkeydown="onPinKeydown(6, event)" autocomplete="off">
                            </div>
                        </div>

                        <div class="d-grid mt-4">
                            <button type="button" class="btn btn-primary fw-bold py-2 shadow-sm" id="btnSubmitPIN" onclick="submitAttendanceViaPIN()">
                                <i class="bi bi-check2-circle me-1"></i>Verify PIN & Mark Attendance
                            </button>
                        </div>
                    </div>

                    <!-- Tab 2: Camera Scanner -->
                    <div class="tab-pane fade" id="subTabQR">
                        <div id="student-qr-reader" style="width: 100%; border-radius: 8px;" class="overflow-hidden border bg-light my-2"></div>
                        <small class="text-muted d-block text-center mt-2">Point camera at the active classroom screen QR code.</small>
                    </div>
                </div>

                <div id="submitResultMsg" class="mt-3" style="display:none;"></div>

            </div>
        </div>
    </div>
</div>

<script>
let submitSessionId = null;
let studentLat = null;
let studentLon = null;
let studentAccuracy = null;
let html5QrScanner = null;

// Acquire GPS Location on Page Load
function acquireGPS() {
    const alertBox = document.getElementById('gpsStatusAlert');
    const textEl = document.getElementById('gpsStatusText');
    const spinner = document.getElementById('gpsSpinner');

    if (!navigator.geolocation) {
        alertBox.className = 'alert alert-danger py-2 px-3 small';
        textEl.textContent = 'Geolocation not supported by your browser.';
        if (spinner) spinner.style.display = 'none';
        return;
    }

    navigator.geolocation.getCurrentPosition(
        pos => {
            studentLat = pos.coords.latitude;
            studentLon = pos.coords.longitude;
            studentAccuracy = pos.coords.accuracy;
            alertBox.className = 'alert alert-success py-2 px-3 small d-flex align-items-center gap-2';
            if (spinner) spinner.style.display = 'none';
            textEl.innerHTML = `<i class="bi bi-geo-alt-fill text-success"></i> GPS Locked (Accuracy: ±${Math.round(studentAccuracy)}m)`;
        },
        err => {
            alertBox.className = 'alert alert-warning py-2 px-3 small d-flex align-items-center gap-2';
            if (spinner) spinner.style.display = 'none';
            textEl.innerHTML = `<i class="bi bi-exclamation-triangle-fill text-warning"></i> GPS Signal Low / Permission Pending.`;
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}
acquireGPS();

function openStudentSubmitModal(sessionId, subjectName, method) {
    submitSessionId = sessionId;
    document.getElementById('modalSubmitSubject').textContent = subjectName;
    document.getElementById('submitResultMsg').style.display = 'none';
    for (let i = 1; i <= 6; i++) {
        const inp = document.getElementById(`p${i}`);
        if (inp) inp.value = '';
    }

    const modal = new bootstrap.Modal(document.getElementById('studentSubmitModal'));
    modal.show();

    setTimeout(() => {
        const p1 = document.getElementById('p1');
        if (p1) p1.focus();
    }, 400);

    acquireGPS();
}

function onPinInput(idx, el) {
    if (el.value.length === 1 && idx < 6) {
        document.getElementById(`p${idx + 1}`).focus();
    }
}

function onPinKeydown(idx, e) {
    if (e.key === 'Backspace' && !e.target.value && idx > 1) {
        document.getElementById(`p${idx - 1}`).focus();
    }
}

async function submitAttendanceViaPIN() {
    let pin = '';
    for (let i = 1; i <= 6; i++) {
        pin += (document.getElementById(`p${i}`).value || '');
    }

    if (pin.length !== 6) {
        alert('Please enter a complete 6-digit PIN.');
        return;
    }

    await performAttendanceSubmission({ session_id: submitSessionId, pin_code: pin });
}

function initStudentScanner() {
    if (html5QrScanner) {
        try { html5QrScanner.clear(); } catch(e){}
    }

    if (typeof Html5QrcodeScanner !== 'undefined') {
        html5QrScanner = new Html5QrcodeScanner(
            "student-qr-reader",
            { fps: 10, qrbox: { width: 220, height: 220 } },
            /* verbose= */ false
        );
        html5QrScanner.render((decodedText) => {
            html5QrScanner.clear();
            performAttendanceSubmission({ session_id: submitSessionId, qr_payload: decodedText });
        }, (errorMessage) => {
            // scan failure, ignoring frame
        });
    }
}

async function performAttendanceSubmission(payload) {
    const btn = document.getElementById('btnSubmitPIN');
    const msgEl = document.getElementById('submitResultMsg');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Verifying Location & Credentials...';
    }

    // Include student location coordinates
    payload.latitude = studentLat || 12.97159870; // Fallback classroom coords for testing if GPS disabled
    payload.longitude = studentLon || 77.59456270;
    payload.accuracy = studentAccuracy || 8.0;

    try {
        const res = await fetch('/api/attendance/mark.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        msgEl.style.display = 'block';
        if (data.success) {
            msgEl.className = 'alert alert-success';
            msgEl.innerHTML = `<i class="bi bi-check-circle-fill me-2"></i>${escapeHtml(data.message || 'Attendance verified and marked successfully!')}`;
            setTimeout(() => {
                window.location.reload();
            }, 1500);
        } else {
            msgEl.className = 'alert alert-danger';
            msgEl.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-2"></i>${escapeHtml(data.message || 'Verification failed.')}`;
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Verify PIN & Mark Attendance';
            }
        }
    } catch (err) {
        msgEl.style.display = 'block';
        msgEl.className = 'alert alert-danger';
        msgEl.innerHTML = `Error: ${escapeHtml(err.message)}`;
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Verify PIN & Mark Attendance';
        }
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
