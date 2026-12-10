<?php
/**
 * EduSync 2.0 – Faculty / Staff Dashboard: Authorized Academic Intelligence
 * Scoped strictly to the logged-in faculty member's authorized subjects and classes.
 */
$pageTitle = 'Faculty Dashboard';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);
require_once __DIR__ . '/../services/ClassroomBookingAuthorityService.php';
$isBookingApprover = ClassroomBookingAuthorityService::isDesignatedApprover($facultyId);

$db = getDBConnection();

// Today's timetable for this faculty
$todayName = date('l');
$tStmt = $db->prepare("SELECT t.*, sub.subject_name, sub.subject_code, sec.name as section_name, c.room_number 
                      FROM timetables t
                      JOIN subjects sub ON t.subject_id = sub.id
                      JOIN sections sec ON t.section_id = sec.id
                      JOIN classrooms c ON t.classroom_id = c.id
                      WHERE t.faculty_id = ? AND t.day_of_week = ?
                      ORDER BY t.start_time ASC");
$tStmt->execute([$facultyId, $todayName]);
$todaySchedule = $tStmt->fetchAll();

// Upcoming approved classroom bookings
$bkStmt = $db->prepare("SELECT b.*, c.classroom_name, c.room_number 
                        FROM classroom_bookings b 
                        JOIN classrooms c ON b.classroom_id = c.id 
                        WHERE b.requested_by = ? AND b.status = 'approved' AND b.booking_date >= CURDATE() 
                        ORDER BY b.booking_date ASC, b.start_time ASC LIMIT 1");
$bkStmt->execute([$facultyId]);
$nextApprovedBooking = $bkStmt->fetch(PDO::FETCH_ASSOC);

// Authorized courses taught by faculty
$authStmt = $db->prepare("SELECT fs.*, sub.subject_code, sub.subject_name, sec.name as section_name
                          FROM faculty_subjects fs
                          JOIN subjects sub ON fs.subject_id = sub.id
                          JOIN sections sec ON fs.section_id = sec.id
                          WHERE fs.faculty_id = ?");
$authStmt->execute([$facultyId]);
$authorizedCourses = $authStmt->fetchAll();
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-subtle text-primary fw-bold text-uppercase px-2 py-1" style="letter-spacing: 0.05em;">Staff Portal</span>
            <h2 class="fw-bold mb-0 text-dark">Welcome back, <?= htmlspecialchars($user['profile']['name'] ?? 'Professor') ?></h2>
        </div>
        <p class="text-muted mb-0 small">Department of <?= htmlspecialchars($user['profile']['department_name'] ?? 'Computing') ?> &bull; Authorized Course Analytics &amp; Student Support Desk</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/faculty/academic-reports.php" class="btn btn-primary btn-sm shadow-sm">
            <i class="bi bi-file-earmark-bar-graph me-1"></i>Course Reports
        </a>
        <a href="<?= APP_BASE_PATH ?>/faculty/start-attendance.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-qr-code me-1"></i>Start Attendance
        </a>
        <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php" class="btn btn-outline-dark btn-sm">
            <i class="bi bi-broadcast me-1"></i>Live Classroom
        </a>
        <a href="<?= APP_BASE_PATH ?>/faculty/mentor.php" class="btn btn-outline-success btn-sm">
            <i class="bi bi-person-heart me-1"></i>Mentor &amp; Mentee
        </a>
        <a href="<?= APP_BASE_PATH ?>/faculty/bookings.php" class="btn btn-outline-info btn-sm">
            <i class="bi bi-building-check me-1"></i>Classroom Booking
        </a>
        <?php if ($isBookingApprover): ?>
        <a href="<?= APP_BASE_PATH ?>/faculty/booking-approvals.php" class="btn btn-warning btn-sm text-dark fw-semibold">
            <i class="bi bi-shield-check me-1"></i>Booking Approvals
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- Classroom Booking & Designated Approval Cards -->
<div class="row g-3 mb-4">
    <div class="<?= $isBookingApprover ? 'col-lg-6' : 'col-12' ?>">
        <div class="card card-custom p-3 h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #f0f9ff 0%, #ffffff 100%); border-left: 4px solid #0284c7 !important;">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-info-subtle text-info rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                        <i class="bi bi-building-check fs-5"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">Classroom Booking &amp; Availability</h6>
                        <div class="small text-muted">Find timetable-free classrooms, submit booking requests, and view the live room calendar.</div>
                    </div>
                </div>
                <a href="<?= APP_BASE_PATH ?>/faculty/bookings.php" class="btn btn-info text-white btn-sm px-3 text-nowrap">Open Booking &rarr;</a>
            </div>
        </div>
    </div>
    <?php if ($isBookingApprover): ?>
    <div class="col-lg-6">
        <div class="card card-custom p-3 h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #fffbeb 0%, #ffffff 100%); border-left: 4px solid #d97706 !important;">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-warning-subtle text-warning rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                        <i class="bi bi-shield-check fs-5"></i>
                    </div>
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">Classroom Booking Approval <span class="badge bg-warning-subtle text-warning border ms-1">Designated Authority</span></h6>
                        <div class="small text-muted">Review pending staff classroom booking requests, recheck timetable conflicts, and approve or reject.</div>
                    </div>
                </div>
                <a href="<?= APP_BASE_PATH ?>/faculty/booking-approvals.php" class="btn btn-warning text-dark fw-semibold btn-sm px-3 text-nowrap">Review Approvals &rarr;</a>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Mentor & Mentee Card -->
<div class="card card-custom p-3 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #eef2ff 0%, #ffffff 100%); border-left: 4px solid #4f46e5 !important;">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-primary-subtle text-primary rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                <i class="bi bi-person-heart fs-5"></i>
            </div>
            <div>
                <h6 class="fw-bold mb-0 text-dark">Mentor &amp; Mentee Management</h6>
                <div class="small text-muted">Manage your assigned mentees (5–20 capacity), meeting requests, progress tracking, and private notes.</div>
            </div>
        </div>
        <a href="<?= APP_BASE_PATH ?>/faculty/mentor.php" class="btn btn-primary btn-sm px-3">Open Mentor Dashboard &rarr;</a>
    </div>
</div>

<!-- Section 1: Period-Wise Attendance Completion Status Today (Requirement 2) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Scheduled Periods</span>
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-calendar-event"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-scheduled-today"><?= count($todaySchedule) ?></div>
            <small class="text-muted"><a href="<?= APP_BASE_PATH ?>/faculty/timetable.php" class="text-decoration-none text-muted"><?= $todayName ?> Timetable &rarr;</a></small>
        </div>
    </div>

    <div class="col-6 col-md-3">
        <div class="stat-card stat-success">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Sessions Completed</span>
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-completed-today">--</div>
            <small class="text-success"><i class="bi bi-shield-check me-1"></i>Attendance Taken</small>
        </div>
    </div>

    <div class="col-6 col-md-3">
        <div class="stat-card stat-warning">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Not Taken Periods</span>
                <div class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-exclamation-circle-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-nottaken-today">--</div>
            <small class="text-warning">Overdue sessions</small>
        </div>
    </div>

    <div class="col-6 col-md-3">
        <div class="stat-card stat-info">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Assigned Courses</span>
                <div class="stat-icon bg-info-subtle text-info"><i class="bi bi-journal-bookmark-fill"></i></div>
            </div>
            <div class="stat-value font-mono"><?= count($authorizedCourses) ?></div>
            <small class="text-muted">Active Teaching Scope</small>
        </div>
    </div>
</div>

<!-- Section 2: Subject-Wise Attendance Percentages for Authorized Classes (Requirement 2) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-calendar2-check text-primary"></i> Authorized Course Attendance Percentages
            </h5>
            <small class="text-muted">Compliance across faculty's authorized classes against the 75% institutional policy</small>
        </div>
        <a href="<?= APP_BASE_PATH ?>/faculty/attendance.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-qr-code-scan me-1"></i>Manage Period Attendance
        </a>
    </div>

    <div class="row g-3" id="subjectAttendanceCardsContainer">
        <div class="col-12 text-center py-4 text-muted">
            <div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading course attendance percentages...
        </div>
    </div>
</div>

<!-- Section 3: Students with Attendance Shortages (< 75%) (Requirement 2) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-danger-subtle text-danger fw-bold text-uppercase px-2 py-1">Shortage Advisory</span>
                <h5 class="fw-bold text-dark mb-0">Students with Attendance Shortages (&lt; 75%)</h5>
            </div>
            <small class="text-muted">Students in your classes at risk of exam hall ticket ineligibility with recovery targets</small>
        </div>
        <a href="<?= APP_BASE_PATH ?>/faculty/academic-reports.php?type=attendance_shortage" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-printer me-1"></i>Print Shortage Register
        </a>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student Name &amp; Reg No</th>
                    <th>Section</th>
                    <th>Course Subject</th>
                    <th>Attendance %</th>
                    <th>Conducted / Attended</th>
                    <th>Deficit %</th>
                    <th>Periods Needed to Reach 75%</th>
                    <th class="text-end">Support Action</th>
                </tr>
            </thead>
            <tbody id="shortageTableBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Loading attendance shortage data...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 4: Assignment Progress & Exam / CIE Results Row (Requirement 2) -->
<div class="row g-4 mb-4">
    <!-- Assignment Submission & Evaluation Progress -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                <div>
                    <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-check text-primary"></i> Assignment Submission &amp; Grading
                    </h5>
                    <small class="text-muted">Evaluation progress for your active coursework tasks</small>
                </div>
                <a href="<?= APP_BASE_PATH ?>/faculty/assignments.php" class="btn btn-outline-primary btn-sm">Assignments</a>
            </div>

            <div class="table-responsive">
                <table class="table-custom mb-0">
                    <thead>
                        <tr>
                            <th>Assignment Title</th>
                            <th>Course</th>
                            <th>Deadline</th>
                            <th>Submitted</th>
                            <th>Graded</th>
                            <th>Pending</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="assignmentProgressBody">
                        <tr><td colspan="7" class="text-center py-3 text-muted">Loading assignment metrics...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Exam and Internal Assessment Results -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                <div>
                    <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-award text-indigo"></i> Continuous Evaluation (CIE) Results
                    </h5>
                    <small class="text-muted">Class averages and pass rates for authorized courses</small>
                </div>
                <a href="<?= APP_BASE_PATH ?>/faculty/marks.php" class="btn btn-outline-primary btn-sm">Enter Marks</a>
            </div>

            <div class="table-responsive">
                <table class="table-custom mb-0">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Evaluated</th>
                            <th>Class Avg</th>
                            <th>Highest</th>
                            <th>Lowest</th>
                            <th>Pass %</th>
                            <th class="text-end">Mark Sheet</th>
                        </tr>
                    </thead>
                    <tbody id="assessmentResultsBody">
                        <tr><td colspan="7" class="text-center py-3 text-muted">Loading CIE results...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Section 5: Students with Missing Assignments or Declining Marks (Requirement 2) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-warning-subtle text-warning-emphasis fw-bold text-uppercase px-2 py-1">Early Intervention</span>
                <h5 class="fw-bold text-dark mb-0">Students with Missing Assignments or Declining Marks</h5>
            </div>
            <small class="text-muted">Rule-based signals for students requiring individual counseling or makeup submission windows</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student &amp; Reg No</th>
                    <th>Section</th>
                    <th>Course</th>
                    <th>Diagnostic Rule</th>
                    <th>Reason / Findings</th>
                    <th>Recommended Action</th>
                    <th>Status</th>
                    <th class="text-end">Record Follow-Up</th>
                </tr>
            </thead>
            <tbody id="decliningMissingBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Loading student alert list...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 5.5: Live Classroom Entry & Re-entry Approvals + Exit Monitoring Audit -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0" id="liveClassroomMonitoringSection">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-dark text-white fw-bold text-uppercase px-2 py-1" id="lcMonitorScopeBadge">Staff Approval &amp; Audit</span>
                <h5 class="fw-bold text-dark mb-0">Live Classroom Student Log &amp; Re-entry Approvals</h5>
            </div>
            <small class="text-muted">First 3 entries require no staff approval and every student is recorded in the log below. After 3 strikes or 3 entries, staff approval is required to re-enter.</small>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input type="text" id="lcMonitorStudentFilter" class="form-control form-control-sm" style="width: 190px;" placeholder="Filter student name / reg no..." oninput="renderFilteredDashboardTables()">
            <select id="lcMonitorSessionFilter" class="form-select form-select-sm" style="min-width: 190px;" onchange="loadLiveClassroomMonitoring()">
                <option value="">All Live Classroom Sessions</option>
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

<!-- Section 6: Class Performance Charts (Requirement 2) -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card card-custom p-4 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Authorized Course Performance Comparison</h5>
                    <small class="text-muted">Comparison of attendance compliance versus CIE test scores across your classes</small>
                </div>
                <span class="badge bg-light text-secondary border">Class Standing</span>
            </div>
            <div style="height: 300px; position: relative;">
                <canvas id="facultyPerformanceChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Record Faculty Support Action & Follow-Up Notes (Requirement 2) -->
<div class="modal fade" id="facultyFollowupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark">
                    <i class="bi bi-person-check text-primary me-1"></i>Record Academic Support Action
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="fModalAlertId" value="">
                <input type="hidden" id="fModalStudentId" value="">

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Student</label>
                    <div class="p-2 bg-light rounded border text-dark fw-semibold" id="fModalStudentInfo">Student Name (REG)</div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Issue / Alert Reason</label>
                    <div class="p-2 bg-light rounded border text-secondary small" id="fModalReason">Reason text</div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted mb-1">Support Action Type</label>
                        <select class="form-select form-select-sm" id="fModalActionType">
                            <option value="counseling">1-on-1 Mentoring Session</option>
                            <option value="remedial_class">Remedial Tutorial Scheduled</option>
                            <option value="assignment_extension">Approved Makeup Submission Window</option>
                            <option value="parent_contact">Parent / Guardian Contact</option>
                            <option value="peer_tutoring">Assigned Peer Study Partner</option>
                            <option value="attendance_waiver_review">Medical Certificate Verification</option>
                            <option value="note">General Faculty Note</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted mb-1">Update Alert Status</label>
                        <select class="form-select form-select-sm" id="fModalNewStatus">
                            <option value="Reviewed">Reviewed</option>
                            <option value="Follow-up Required" selected>Follow-up Required</option>
                            <option value="Resolved">Resolved</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Specific Plan / Action Taken</label>
                    <input type="text" class="form-control form-control-sm" id="fModalSupportAction" placeholder="e.g. Scheduled doubt review session for Friday 4pm.">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Observations &amp; Discussion Notes *</label>
                    <textarea class="form-control form-control-sm" id="fModalNotes" rows="3" placeholder="Record student explanation, concepts revised, and agreed next steps..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary px-3" onclick="submitFacultyFollowup()">
                    <i class="bi bi-save me-1"></i>Save Follow-Up Action
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let chartFacultyPerf = null;
let facultyFollowupModalInstance = null;

document.addEventListener('DOMContentLoaded', function() {
    facultyFollowupModalInstance = new bootstrap.Modal(document.getElementById('facultyFollowupModal'));
    loadFacultyAcademicDashboard();
    loadLiveClassroomMonitoring();
});

async function loadFacultyAcademicDashboard() {
    try {
        const res = await EduSync.api('/api/academic/dashboard.php');
        if (!res.success || !res.data) {
            EduSync.toast(res.message || 'Error loading faculty academic analytics', 'danger');
            return;
        }

        const d = res.data;
        const comp = d.period_completion || {};

        // Section 1: Period completion
        document.getElementById('stat-scheduled-today').textContent = comp.scheduled ?? <?= count($todaySchedule) ?>;
        document.getElementById('stat-completed-today').textContent = comp.completed ?? 0;
        document.getElementById('stat-nottaken-today').textContent  = comp.not_taken ?? 0;

        // Section 2: Subject-wise attendance cards
        renderSubjectAttendanceCards(d.subject_attendance || []);

        // Section 3: Shortage students
        renderShortageTable(d.shortage_students || []);

        // Section 4: Assignment progress & CIE results
        renderAssignmentProgress(d.assignment_progress || []);
        renderAssessmentResults(d.assessment_results || []);

        // Section 5: Declining or missing students
        renderDecliningMissingTable(d.declining_or_missing_students || []);

        // Section 6: Chart
        renderFacultyPerformanceChart(d.subject_attendance || [], d.assessment_results || []);

    } catch (e) {
        console.error('Faculty Dashboard Error:', e);
    }
}

// 1. Render Subject Attendance Cards
function renderSubjectAttendanceCards(subjects) {
    const container = document.getElementById('subjectAttendanceCardsContainer');
    if (!subjects.length) {
        container.innerHTML = `<div class="col-12 text-center py-3 text-muted">No course sections currently assigned.</div>`;
        return;
    }

    container.innerHTML = subjects.map(s => {
        const isSafe = s.percentage >= 75;
        const colorClass = isSafe ? 'text-success' : 'text-danger';
        const bgClass = isSafe ? 'bg-success' : 'bg-danger';
        const badgeText = isSafe ? 'Good Standing' : 'Shortage Alert';

        return `
            <div class="col-12 col-md-6 col-lg-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <span class="badge bg-white text-dark border font-mono small">${escapeHtml(s.subject_code)}</span>
                            <strong class="d-block text-dark mt-1">${escapeHtml(s.subject_name)}</strong>
                            <small class="text-muted">Section: ${escapeHtml(s.section_name)}</small>
                        </div>
                        <span class="badge ${isSafe ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${badgeText}</span>
                    </div>

                    <div class="d-flex justify-content-between align-items-end mt-3">
                        <div>
                            <span class="display-6 fw-bold font-mono ${colorClass}">${s.percentage}%</span>
                            <small class="text-muted d-block">${s.conducted_sessions} conducted periods</small>
                        </div>
                        <a href="<?= APP_BASE_PATH ?>/faculty/attendance.php?subject_id=${s.subject_id}" class="btn btn-sm btn-outline-primary py-1 px-2">
                            Take Attendance &rarr;
                        </a>
                    </div>
                    <div class="progress mt-2" style="height: 6px;">
                        <div class="progress-bar ${bgClass}" style="width: ${s.percentage}%;"></div>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

// 2. Render Students with Attendance Shortages Table
function renderShortageTable(students) {
    const tbody = document.getElementById('shortageTableBody');
    if (!students.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted"><i class="bi bi-check-circle-fill text-success fs-4 d-block mb-1"></i>All enrolled students currently meet the 75% attendance threshold in your classes!</td></tr>`;
        return;
    }

    tbody.innerHTML = students.map(st => {
        const deficit = (st.threshold - st.percentage).toFixed(1);
        const dataSafe = encodeURIComponent(JSON.stringify({
            student_id: st.student_id,
            student_name: st.student_name,
            register_number: st.register_number,
            reason: `Attendance is at ${st.percentage}% in ${st.subject_code} (deficit of ${deficit}%). Needs ${st.periods_needed} consecutive attended periods.`
        }));

        return `
            <tr>
                <td>
                    <div class="fw-bold text-dark">${escapeHtml(st.student_name)}</div>
                    <small class="font-mono text-muted">${escapeHtml(st.register_number)}</small>
                </td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(st.section_name)}</span></td>
                <td>
                    <span class="fw-semibold text-dark">${escapeHtml(st.subject_code)}</span>
                    <small class="text-muted d-block">${escapeHtml(st.subject_name)}</small>
                </td>
                <td>
                    <span class="badge bg-danger-subtle text-danger fw-bold font-mono fs-6">${st.percentage}%</span>
                </td>
                <td>
                    <span class="font-mono">${st.attended} / ${st.conducted}</span>
                    <small class="text-muted d-block">Absent: ${st.absent}</small>
                </td>
                <td><span class="text-danger fw-semibold">-${deficit}%</span></td>
                <td>
                    <span class="badge bg-warning-subtle text-warning-emphasis font-mono">
                        ${st.periods_needed} period(s)
                    </span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-danger py-1 px-2" onclick="openFacultyFollowupModal('${dataSafe}')">
                        <i class="bi bi-pencil-square me-1"></i>Record Action
                    </button>
                </td>
            </tr>
        `;
    }).join('');
}

// 3. Render Assignment Progress Table
function renderAssignmentProgress(assignments) {
    const tbody = document.getElementById('assignmentProgressBody');
    if (!assignments.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-3 text-muted">No active assignments created.</td></tr>`;
        return;
    }

    tbody.innerHTML = assignments.map(a => `
        <tr>
            <td>
                <strong class="text-dark d-block">${escapeHtml(a.title)}</strong>
                <small class="text-muted font-mono">Max Marks: ${a.max_marks}</small>
            </td>
            <td><span class="badge bg-light text-dark border">${escapeHtml(a.subject_code)}</span></td>
            <td><small class="font-mono text-muted">${a.deadline ? a.deadline.substring(0, 10) : 'N/A'}</small></td>
            <td><span class="badge bg-primary-subtle text-primary font-mono">${a.total_submitted} / ${a.total_target_students}</span></td>
            <td><span class="badge bg-success-subtle text-success font-mono">${a.total_graded}</span></td>
            <td><span class="badge bg-warning-subtle text-warning font-mono">${a.total_pending_eval}</span></td>
            <td class="text-end">
                <a href="<?= APP_BASE_PATH ?>/faculty/assignments.php" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;">
                    Grade &rarr;
                </a>
            </td>
        </tr>
    `).join('');
}

// 4. Render CIE Assessment Results Table
function renderAssessmentResults(marks) {
    const tbody = document.getElementById('assessmentResultsBody');
    if (!marks.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-3 text-muted">No internal marks entered yet.</td></tr>`;
        return;
    }

    tbody.innerHTML = marks.map(m => {
        const avg = parseFloat(m.avg_marks || 0).toFixed(1);
        const pass = m.evaluated_count > 0 ? Math.round((m.pass_count / m.evaluated_count) * 100) : 0;

        return `
            <tr>
                <td>
                    <strong class="text-dark d-block">${escapeHtml(m.subject_code)}</strong>
                    <small class="text-muted">${escapeHtml(m.subject_name)}</small>
                </td>
                <td><span class="font-mono">${m.evaluated_count} students</span></td>
                <td><strong class="font-mono text-primary">${avg}%</strong></td>
                <td><span class="font-mono text-success">${m.max_marks || 0}</span></td>
                <td><span class="font-mono text-danger">${m.min_marks || 0}</span></td>
                <td><span class="badge bg-success-subtle text-success font-mono">${pass}%</span></td>
                <td class="text-end">
                    <a href="<?= APP_BASE_PATH ?>/faculty/marks.php" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">
                        View Sheet
                    </a>
                </td>
            </tr>
        `;
    }).join('');
}

// 5. Render Students with Missing Assignments or Declining Marks Table
function renderDecliningMissingTable(alerts) {
    const tbody = document.getElementById('decliningMissingBody');
    if (!alerts.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-3 text-muted">No students currently flagged with missing coursework or declining assessment scores.</td></tr>`;
        return;
    }

    tbody.innerHTML = alerts.map(a => {
        let badgeColor = (a.severity === 'critical') ? 'bg-danger text-white' : 'bg-warning-subtle text-dark border border-warning';
        const dataSafe = encodeURIComponent(JSON.stringify({
            alert_id: a.id,
            student_id: a.student_id,
            student_name: a.student_name,
            register_number: a.register_number,
            reason: a.reason,
            status: a.status
        }));

        return `
            <tr>
                <td>
                    <div class="fw-bold text-dark">${escapeHtml(a.student_name)}</div>
                    <small class="font-mono text-muted">${escapeHtml(a.register_number)}</small>
                </td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(a.section_name || '')}</span></td>
                <td><span class="fw-semibold text-dark">${escapeHtml(a.subject_code || 'General')}</span></td>
                <td>
                    <span class="badge ${badgeColor} text-uppercase font-mono small">${a.severity}</span>
                    <small class="d-block fw-semibold text-dark mt-1">${escapeHtml(a.rule_code)}</small>
                </td>
                <td style="max-width:280px;">
                    <div class="small text-secondary" style="line-height:1.35;">${escapeHtml(a.reason)}</div>
                </td>
                <td style="max-width:220px;">
                    <div class="small text-primary fw-medium" style="line-height:1.35;">${escapeHtml(a.recommended_action)}</div>
                </td>
                <td><span class="badge bg-light text-dark border small">${escapeHtml(a.status)}</span></td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary py-1 px-2" onclick="openFacultyFollowupModal('${dataSafe}')">
                        <i class="bi bi-pencil-square me-1"></i>Support Action
                    </button>
                </td>
            </tr>
        `;
    }).join('');
}

// 6. Render Faculty Performance Chart (Chart.js)
function renderFacultyPerformanceChart(subjects, marks) {
    const ctx = document.getElementById('facultyPerformanceChart');
    if (!ctx) return;
    if (chartFacultyPerf) chartFacultyPerf.destroy();

    const labels = subjects.map(s => s.subject_code);
    const atts   = subjects.map(s => parseFloat(s.percentage || 0));

    // Map subject marks
    const scores = subjects.map(s => {
        const m = marks.find(x => x.subject_id == s.subject_id);
        return m ? parseFloat(m.avg_marks || 0) : 75.0;
    });

    chartFacultyPerf = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels.length ? labels : ['No Course Data'],
            datasets: [
                {
                    label: 'Class Attendance %',
                    data: atts.length ? atts : [0],
                    backgroundColor: '#4f46e5',
                    borderRadius: 6
                },
                {
                    label: 'CIE Average Score %',
                    data: scores.length ? scores : [0],
                    backgroundColor: '#10b981',
                    borderRadius: 6
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    grid: { color: '#f1f5f9' },
                    title: { display: true, text: 'Percentage (%)' }
                },
                x: { grid: { display: false } }
            }
        }
    });
}

// Open Faculty Follow-up Modal
function openFacultyFollowupModal(encodedData) {
    const d = JSON.parse(decodeURIComponent(encodedData));
    document.getElementById('fModalAlertId').value = d.alert_id || '';
    document.getElementById('fModalStudentId').value = d.student_id;
    document.getElementById('fModalStudentInfo').textContent = `${d.student_name} (${d.register_number})`;
    document.getElementById('fModalReason').textContent = d.reason;
    document.getElementById('fModalNewStatus').value = d.status === 'Resolved' ? 'Resolved' : 'Follow-up Required';
    document.getElementById('fModalSupportAction').value = '';
    document.getElementById('fModalNotes').value = '';
    facultyFollowupModalInstance.show();
}

// Submit Faculty Follow-Up
async function submitFacultyFollowup() {
    const alertId = document.getElementById('fModalAlertId').value;
    const studentId = document.getElementById('fModalStudentId').value;
    const actionType = document.getElementById('fModalActionType').value;
    const newStatus = document.getElementById('fModalNewStatus').value;
    const supportAction = document.getElementById('fModalSupportAction').value.trim();
    const notes = document.getElementById('fModalNotes').value.trim();

    if (!notes) {
        EduSync.toast('Please write your counseling observations and discussion notes.', 'warning');
        return;
    }

    const res = await EduSync.api('/api/academic/alerts.php', 'POST', {
        action: 'record_followup',
        alert_id: alertId ? parseInt(alertId) : null,
        student_id: parseInt(studentId),
        action_type: actionType,
        new_status: newStatus,
        support_action_taken: supportAction,
        notes: notes
    });

    if (res.success) {
        EduSync.toast('Support action and counseling notes saved successfully.', 'success');
        facultyFollowupModalInstance.hide();
        loadFacultyAcademicDashboard();
    } else {
        EduSync.toast(res.message || 'Error recording follow-up', 'danger');
    }
}

function escapeHtml(text) {
    if (!text) return '';
    return text.toString()
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

let lcMonitoringCache = [];
let lcRequestsCache = [];
let lcLastIsHod = false;

function fmtExitShort(ts) {
    if (!ts) return '—';
    const d = new Date(ts.replace(' ', 'T'));
    return isNaN(d.getTime()) ? ts : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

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

        // Populate session dropdown once if empty
        const sessSelect = document.getElementById('lcMonitorSessionFilter');
        if (sessSelect && sessSelect.options.length <= 1 && Array.isArray(d.sessions)) {
            d.sessions.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `[${s.session_code}] ${s.subject_code} - ${s.title} (${s.section_name})`;
                sessSelect.appendChild(opt);
            });
        }

        renderFilteredDashboardTables();
    } catch (err) {
        if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-danger">Error loading monitoring records.</td></tr>`;
    }
}

function renderFilteredDashboardTables() {
    const reqBody = document.getElementById('liveClassroomRequestsBody');
    const tbody = document.getElementById('liveClassroomMonitoringBody');
    const q = (document.getElementById('lcMonitorStudentFilter')?.value || '').trim().toLowerCase();
    const matchesStudent = (item) => {
        if (!q) return true;
        return (item.student_name || '').toLowerCase().includes(q)
            || (item.register_number || '').toLowerCase().includes(q);
    };

    const filteredRequests = lcRequestsCache.map((rq, idx) => ({ rq, idx })).filter(({ rq }) => matchesStudent(rq));
    if (reqBody) {
        if (!filteredRequests.length) {
            reqBody.innerHTML = `<tr><td colspan="7" class="text-center py-3 text-muted">No matching entry or re-entry requests.</td></tr>`;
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
                    actionHtml = `<small class="text-muted">${rq.reviewed_by_name ? escapeHtml(rq.reviewed_by_name) : 'Reviewed'}</small>`;
                }

                return `
                    <tr>
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(rq.student_name)}</div>
                            <small class="text-muted">${escapeHtml(rq.subject_code)} &bull; ${escapeHtml(rq.live_class_title)}${lcLastIsHod ? ' &bull; ' + escapeHtml(rq.faculty_name) : ''}</small>
                        </td>
                        <td class="font-mono">${escapeHtml(rq.register_number)}</td>
                        <td>${typeBadge}</td>
                        <td><span class="badge ${vBadge} font-mono">${rq.violation_count}/${rq.max_violations}</span></td>
                        <td><small class="font-mono text-muted">${escapeHtml(fmtExitShort(rq.last_exit_time))}</small></td>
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

    const filteredRecords = lcMonitoringCache.map((r, idx) => ({ r, idx })).filter(({ r }) => matchesStudent(r));
    if (tbody) {
        if (!filteredRecords.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No matching live classroom participation records found.</td></tr>`;
            return;
        }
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
                        <div class="fw-bold text-dark">${escapeHtml(r.student_name)}</div>
                        <small class="font-mono text-muted">${escapeHtml(r.register_number)}</small>
                        <span class="badge bg-light text-dark border ms-1">P${r.period_number}</span>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${escapeHtml(r.subject_code)} - ${escapeHtml(r.live_class_title)}</div>
                        <small class="text-muted">${escapeHtml(r.classroom_name || 'Virtual Room')} &bull; PIN ${escapeHtml(r.session_code)}${lcLastIsHod ? ' &bull; ' + escapeHtml(r.faculty_name) : ''}</small>
                    </td>
                    <td class="font-mono small">
                        <div>1st: <strong>${escapeHtml(fmtExitShort(r.first_exit_time))}</strong></div>
                        <div>2nd: <strong>${escapeHtml(fmtExitShort(r.second_exit_time))}</strong></div>
                        <div>3rd: <strong>${escapeHtml(fmtExitShort(r.third_exit_time))}</strong></div>
                    </td>
                    <td><span class="badge bg-light text-dark border font-mono">${r.total_violations_session ?? r.total_exit_count ?? 0}</span></td>
                    <td>
                        <span class="badge ${vBadge} font-mono">${r.violation_count}/${r.max_violations}</span>
                        ${r.last_violation_type ? `<small class="d-block font-mono text-danger mt-1" style="font-size:0.7rem;">${escapeHtml(r.last_violation_type)}</small>` : ''}
                    </td>
                    <td><span class="badge ${statusBadge} font-mono">${escapeHtml(r.participation_status)}</span></td>
                    <td class="small">
                        <div class="font-mono text-muted">${escapeHtml(fmtExitShort(r.last_activity_time))}</div>
                        ${r.approved_by_name ? `<small class="text-success d-block">Approved: ${escapeHtml(r.approved_by_name)}</small>` : ''}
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
                <strong class="text-dark">${escapeHtml(r.student_name)}</strong> (${escapeHtml(r.register_number)}) &bull;
                ${escapeHtml(r.subject_code)} - ${escapeHtml(r.live_class_title)}
            </div>
            <div>
                <span class="badge bg-dark font-mono">Status: ${escapeHtml(r.participation_status)}</span>
                <span class="badge bg-danger font-mono">Violations: ${r.violation_count}/${r.max_violations}</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 font-mono small">
            <span class="badge bg-white text-dark border">1st Exit: ${escapeHtml(r.first_exit_time || '—')}</span>
            <span class="badge bg-white text-dark border">2nd Exit: ${escapeHtml(r.second_exit_time || '—')}</span>
            <span class="badge bg-white text-dark border">3rd Exit: ${escapeHtml(r.third_exit_time || '—')}</span>
        </div>
    `;

    const tbody = document.getElementById('vhModalTableBody');
    if (!r.violations || r.violations.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" class="text-center py-3 text-muted">No violations recorded for this student in this classroom.</td></tr>`;
    } else {
        tbody.innerHTML = r.violations.map(v => `
            <tr>
                <td class="font-mono fw-bold">P${v.period_number || 1} &bull; #${v.violation_count}</td>
                <td><span class="badge bg-danger-subtle text-danger font-mono">${escapeHtml(v.violation_type)}</span></td>
                <td class="font-mono small">${escapeHtml(v.exit_time || v.violation_time)}</td>
                <td class="small">${escapeHtml(v.device_type || '—')} (${escapeHtml(v.browser_name || '—')})</td>
                <td class="small text-muted">${escapeHtml(v.details || '—')}</td>
            </tr>
        `).join('');
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('violationHistoryModal')).show();
}

// Auto-refresh entry/re-entry requests & exits every 8 seconds while dashboard is visible
setInterval(() => {
    if (!document.hidden) loadLiveClassroomMonitoring();
}, 8000);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
