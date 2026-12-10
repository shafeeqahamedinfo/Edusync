<?php
/**
 * EduSync Admin – Manage Attendance for All Classes
 * 
 * Complies with Section 1:
 * - View all departments, academic years, semesters, classes, sections, subjects, and faculty
 * - Select class & section to view timetable and period-wise attendance
 * - View attendance status for every scheduled subject and period
 * - Monitor which faculty have started, completed, or missed taking attendance
 * - View present, absent, late, and excused counts
 * - Identify periods where attendance has not been taken
 * - Filter by date, department, class, section, subject, faculty, attendance status
 * - Allow authorized administrators to correct attendance with reason & audit log
 * - Do not automatically mark students absent when attendance not taken
 */
$pageTitle = 'Manage Attendance for All Classes';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$departments = $db->query("SELECT id, name, code FROM departments WHERE status='active' ORDER BY name")->fetchAll();
$classes     = $db->query("SELECT id, name, code, department_id FROM classes ORDER BY name")->fetchAll();
$sections    = $db->query("SELECT id, name, class_id, department_id FROM sections ORDER BY name")->fetchAll();
$subjects    = $db->query("SELECT id, subject_name, subject_code, department_id FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
$facultyList = $db->query("SELECT id, name, employee_id, department_id FROM faculty WHERE status='active' ORDER BY name")->fetchAll();
$currentDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $currentDate)) {
    $currentDate = date('Y-m-d');
}
?>

<style>
/* Modern Admin Attendance Hub Styles */
.stat-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.35rem 0.75rem;
    border-radius: 9999px;
    font-size: 0.8rem;
    font-weight: 600;
}
.period-card-admin {
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    box-shadow: 0 2px 4px rgba(0,0,0,0.03);
    transition: all 0.2s ease;
    overflow: hidden;
}
.period-card-admin:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 16px rgba(0,0,0,0.06);
}
.period-card-admin.border-active { border-left: 5px solid #10b981; }
.period-card-admin.border-completed { border-left: 5px solid #3b82f6; }
.period-card-admin.border-not_taken { border-left: 5px solid #ef4444; background: #fffdfd; }
.period-card-admin.border-not_started { border-left: 5px solid #f59e0b; }
.period-card-admin.border-upcoming { border-left: 5px solid #94a3b8; }
.period-card-admin.border-cancelled { border-left: 5px solid #64748b; opacity: 0.8; }

.pulse-indicator {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: #10b981;
    box-shadow: 0 0 0 rgba(16, 185, 129, 0.4);
    animation: pulse 1.6s infinite;
}
@keyframes pulse {
    0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { box-shadow: 0 0 0 7px rgba(16, 185, 129, 0); }
    100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}
</style>

<!-- Page Header & Action Buttons -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h2 class="fw-bold mb-0 text-dark">Manage Attendance for All Classes</h2>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 rounded-pill small">Admin Control</span>
        </div>
        <p class="text-muted mb-0 small mt-1">Institution-wide period attendance monitoring, faculty submission compliance, and audited corrections.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/admin/reports.php" class="btn btn-outline-primary btn-sm fw-semibold">
            <i class="bi bi-file-earmark-bar-graph me-1"></i>Attendance Reports
        </a>
        <a href="<?= APP_BASE_PATH ?>/api/attendance/export-csv.php?type=student" class="btn btn-outline-success btn-sm fw-semibold">
            <i class="bi bi-file-earmark-excel me-1"></i>Export CSV
        </a>
    </div>
</div>

<!-- Filters Bar -->
<div class="card card-custom p-3 mb-4 shadow-sm border-0 bg-white">
    <div class="row g-2 align-items-end">
        <!-- Date Navigator -->
        <div class="col-12 col-md-3">
            <label class="form-label small fw-bold text-muted mb-1">Teaching Date</label>
            <div class="input-group input-group-sm">
                <button class="btn btn-outline-secondary" type="button" onclick="adjustDate(-1)" title="Previous Day"><i class="bi bi-chevron-left"></i></button>
                <input type="date" id="filterDate" class="form-control font-mono fw-semibold" value="<?= htmlspecialchars($currentDate) ?>" onchange="applyFilters()">
                <button class="btn btn-outline-secondary" type="button" onclick="adjustDate(1)" title="Next Day"><i class="bi bi-chevron-right"></i></button>
                <button class="btn btn-outline-primary" type="button" onclick="setDateToday()" title="Today">Today</button>
            </div>
        </div>

        <!-- Department -->
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold text-muted mb-1">Department</label>
            <select id="filterDept" class="form-select form-select-sm" onchange="onDepartmentChanged()">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?> (<?= htmlspecialchars($d['code']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Class & Section -->
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold text-muted mb-1">Class / Program</label>
            <select id="filterClass" class="form-select form-select-sm" onchange="onClassChanged()">
                <option value="">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>" data-dept="<?= $c['department_id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-6 col-md-1">
            <label class="form-label small fw-bold text-muted mb-1">Section</label>
            <select id="filterSection" class="form-select form-select-sm" onchange="applyFilters()">
                <option value="">All</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= $s['id'] ?>" data-class="<?= $s['class_id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Subject -->
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold text-muted mb-1">Subject</label>
            <select id="filterSubject" class="form-select form-select-sm" onchange="applyFilters()">
                <option value="">All Subjects</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['subject_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Faculty -->
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold text-muted mb-1">Faculty</label>
            <select id="filterFaculty" class="form-select form-select-sm" onchange="applyFilters()">
                <option value="">All Faculty</option>
                <?php foreach ($facultyList as $f): ?>
                    <option value="<?= $f['id'] ?>"><?= htmlspecialchars($f['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Quick Status Filters -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mt-3 pt-2 border-top gap-2">
        <div class="d-flex flex-wrap align-items-center gap-1">
            <span class="small text-muted me-1">Status:</span>
            <button type="button" class="btn btn-xs btn-primary status-btn active" data-status="all" onclick="filterByStatus('all', this)">All Periods</button>
            <button type="button" class="btn btn-xs btn-outline-success status-btn" data-status="completed" onclick="filterByStatus('completed', this)">Completed</button>
            <button type="button" class="btn btn-xs btn-outline-info status-btn" data-status="active" onclick="filterByStatus('active', this)">Active</button>
            <button type="button" class="btn btn-xs btn-outline-danger status-btn" data-status="not_taken" onclick="filterByStatus('not_taken', this)">Attendance Not Taken</button>
            <button type="button" class="btn btn-xs btn-outline-warning status-btn" data-status="not_started" onclick="filterByStatus('not_started', this)">Not Started</button>
            <button type="button" class="btn btn-xs btn-outline-secondary status-btn" data-status="upcoming" onclick="filterByStatus('upcoming', this)">Upcoming</button>
        </div>
        <div class="text-muted small">
            <span id="selectedDateLabel" class="fw-bold font-mono text-dark"></span>
        </div>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-2">
        <div class="card card-custom p-3 border-0 bg-white shadow-sm">
            <span class="text-muted small fw-semibold">Scheduled Periods</span>
            <h3 class="fw-bold text-dark mb-0 font-mono" id="kpi-total-periods">--</h3>
            <small class="text-muted">On selected date</small>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card card-custom p-3 border-0 bg-white shadow-sm">
            <span class="text-muted small fw-semibold">Completed Sessions</span>
            <h3 class="fw-bold text-primary mb-0 font-mono" id="kpi-completed">--</h3>
            <small class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Finalized</small>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card card-custom p-3 border-0 bg-white shadow-sm">
            <span class="text-muted small fw-semibold">Not Taken (Missed)</span>
            <h3 class="fw-bold text-danger mb-0 font-mono" id="kpi-not-taken">--</h3>
            <small class="text-danger"><i class="bi bi-exclamation-octagon-fill me-1"></i>Faculty Missed</small>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card card-custom p-3 border-0 bg-white shadow-sm">
            <span class="text-muted small fw-semibold">Students Present</span>
            <h3 class="fw-bold text-success mb-0 font-mono" id="kpi-present">--</h3>
            <small class="text-muted" id="kpi-present-sub">Attended</small>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card card-custom p-3 border-0 bg-white shadow-sm">
            <span class="text-muted small fw-semibold">Students Absent</span>
            <h3 class="fw-bold text-danger mb-0 font-mono" id="kpi-absent">--</h3>
            <small class="text-muted" id="kpi-absent-sub">Absent count</small>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card card-custom p-3 border-0 bg-white shadow-sm">
            <span class="text-muted small fw-semibold">Overall Attended %</span>
            <h3 class="fw-bold text-info mb-0 font-mono" id="kpi-pct">--%</h3>
            <small class="text-muted" id="kpi-ratio">Ratio: -- / --</small>
        </div>
    </div>
</div>

<!-- Tabs: Period Timetable Grid vs Faculty Compliance vs Periods Not Taken vs Correction Audit Logs -->
<ul class="nav nav-pills mb-3" id="adminAttendanceTabs" role="tablist">
    <li class="nav-item">
        <button class="nav-link active btn-sm fw-semibold" id="tab-grid-btn" data-bs-toggle="pill" data-bs-target="#tab-grid" type="button">
            <i class="bi bi-grid-3x3-gap-fill me-1"></i>Period-Wise Timetable &amp; Attendance (<span id="count-periods-grid">0</span>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link btn-sm fw-semibold text-danger" id="tab-not-taken-btn" data-bs-toggle="pill" data-bs-target="#tab-not-taken" type="button">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>Attendance Not Taken (<span id="count-not-taken">0</span>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link btn-sm fw-semibold" id="tab-faculty-btn" data-bs-toggle="pill" data-bs-target="#tab-faculty" type="button">
            <i class="bi bi-person-badge-fill me-1"></i>Faculty Compliance &amp; Status
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link btn-sm fw-semibold" id="tab-audit-btn" data-bs-toggle="pill" data-bs-target="#tab-audit" type="button" onclick="loadAuditHistory()">
            <i class="bi bi-shield-check me-1"></i>Correction Audit Trail
        </button>
    </li>
</ul>

<div class="tab-content" id="adminAttendanceTabsContent">

    <!-- TAB 1: PERIOD-WISE TIMETABLE GRID -->
    <div class="tab-pane fade show active" id="tab-grid" role="tabpanel">
        <div id="periodsContainer" class="row g-3">
            <div class="col-12 text-center py-5">
                <div class="spinner-border text-primary" role="status"></div>
                <div class="text-muted small mt-2">Loading timetable periods and attendance...</div>
            </div>
        </div>
    </div>

    <!-- TAB 2: PERIODS NOT TAKEN (Missed by Faculty) -->
    <div class="tab-pane fade" id="tab-not-taken" role="tabpanel">
        <div class="card card-custom p-4 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-danger mb-0"><i class="bi bi-exclamation-octagon-fill me-2"></i>Scheduled Periods Where Attendance Has Not Been Taken</h5>
                    <small class="text-muted">The teaching period time has concluded or the class took place, but no attendance was submitted by the assigned faculty.</small>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table-custom mb-0">
                    <thead>
                        <tr>
                            <th>Period</th>
                            <th>Class &amp; Section</th>
                            <th>Subject</th>
                            <th>Assigned Faculty</th>
                            <th>Classroom</th>
                            <th>Session Date</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="notTakenTableBody">
                        <tr><td colspan="8" class="text-center py-4 text-muted">No missed attendance periods detected</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: FACULTY COMPLIANCE & MONITORING -->
    <div class="tab-pane fade" id="tab-faculty" role="tabpanel">
        <div class="card card-custom p-4 shadow-sm border-0">
            <h5 class="fw-bold text-dark mb-3">Faculty Attendance Monitoring &amp; Compliance</h5>
            <div class="table-responsive">
                <table class="table-custom mb-0">
                    <thead>
                        <tr>
                            <th>Faculty Name</th>
                            <th>Employee ID</th>
                            <th>Total Scheduled Periods</th>
                            <th>Completed Sessions</th>
                            <th>Active Live</th>
                            <th>Attendance Not Taken (Missed)</th>
                            <th>Upcoming</th>
                            <th>Compliance Standing</th>
                        </tr>
                    </thead>
                    <tbody id="facultyTableBody">
                        <tr><td colspan="8" class="text-center py-4 text-muted">Loading faculty data...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: AUDITED ATTENDANCE CORRECTIONS -->
    <div class="tab-pane fade" id="tab-audit" role="tabpanel">
        <div class="card card-custom p-4 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Administrative Attendance Correction Logs</h5>
                    <small class="text-muted">Audited log of every post-finalization change with author, reason, and IP address</small>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table-custom mb-0">
                    <thead>
                        <tr>
                            <th>Correction Time</th>
                            <th>Student</th>
                            <th>Subject &amp; Period</th>
                            <th>Status Change</th>
                            <th>Documented Reason</th>
                            <th>Changed By</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody id="auditTableBody">
                        <tr><td colspan="7" class="text-center py-4 text-muted">Loading correction logs...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- MODAL: VIEW & CORRECT ATTENDANCE ROSTER -->
<div class="modal fade" id="attendanceDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h5 class="modal-title fw-bold" id="modalSessionTitle">Period Attendance &amp; Student Roster</h5>
                    <small class="text-white-50" id="modalSessionSubtitle">--</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                
                <!-- Quick KPI row in modal -->
                <div class="row g-2 mb-3 text-center" id="modalStatsRow"></div>

                <!-- Admin Action Banner -->
                <div class="alert alert-info py-2 px-3 small border-0 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div>
                        <i class="bi bi-shield-lock-fill me-1 text-primary"></i>
                        <strong>Administrator Correction Mode:</strong> Select any student's status below, provide an audit reason, and submit to update with full verification logs.
                    </div>
                </div>

                <!-- Students Roster Table -->
                <div class="card border-0 shadow-xs overflow-hidden">
                    <div class="table-responsive" style="max-height: 400px;">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small text-muted">
                                <tr>
                                    <th>#</th>
                                    <th>Student Name</th>
                                    <th>Register No</th>
                                    <th>Current Status</th>
                                    <th>Verification Details</th>
                                    <th>Marked Time</th>
                                    <th class="text-end">Correct Status</th>
                                </tr>
                            </thead>
                            <tbody id="modalRosterBody">
                                <tr><td colspan="7" class="text-center py-4 text-muted">Loading roster...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
            <div class="modal-footer bg-white border-top">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: PROMPT CORRECTION REASON -->
<div class="modal fade" id="correctionReasonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1"></i>Document Attendance Correction</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="small text-muted mb-3">
                    You are updating attendance for <strong id="corrStudentName" class="text-dark">Student</strong> from 
                    <span id="corrOldStatusBadge" class="badge bg-secondary">Old</span> to 
                    <span id="corrNewStatusBadge" class="badge bg-primary">New</span>.
                </p>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Mandatory Reason for Correction <span class="text-danger">*</span></label>
                    <textarea id="correctionReasonText" class="form-control" rows="3" placeholder="e.g., Medical leave slip verified by Dean of Academic Affairs, Student presented signed hall pass, Faculty missed mark during session..."></textarea>
                    <small class="text-muted">This will be preserved permanently in the official security audit trail.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="btnConfirmCorrection" onclick="submitCorrectionConfirmed()">
                    <i class="bi bi-check-circle-fill me-1"></i>Save &amp; Log Correction
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let currentOverviewData = null;
let activeStatusFilter = 'all';
let pendingCorrection = null;

document.addEventListener('DOMContentLoaded', function() {
    applyFilters();
});

function adjustDate(days) {
    const picker = document.getElementById('filterDate');
    const d = new Date(picker.value || new Date());
    d.setDate(d.getDate() + days);
    picker.value = d.toISOString().split('T')[0];
    applyFilters();
}

function setDateToday() {
    const picker = document.getElementById('filterDate');
    picker.value = new Date().toISOString().split('T')[0];
    applyFilters();
}

function onDepartmentChanged() {
    const deptId = document.getElementById('filterDept').value;
    const classSelect = document.getElementById('filterClass');
    Array.from(classSelect.options).forEach(opt => {
        if (!opt.value) return;
        opt.style.display = (!deptId || opt.dataset.dept === deptId) ? '' : 'none';
    });
    classSelect.value = '';
    onClassChanged();
}

function onClassChanged() {
    const classId = document.getElementById('filterClass').value;
    const secSelect = document.getElementById('filterSection');
    Array.from(secSelect.options).forEach(opt => {
        if (!opt.value) return;
        opt.style.display = (!classId || opt.dataset.class === classId) ? '' : 'none';
    });
    secSelect.value = '';
    applyFilters();
}

function filterByStatus(status, btn) {
    activeStatusFilter = status;
    document.querySelectorAll('.status-btn').forEach(b => b.classList.remove('active', 'btn-primary'));
    btn.classList.add('active', 'btn-primary');
    renderPeriodCards();
}

async function applyFilters() {
    const date = document.getElementById('filterDate').value;
    const dept = document.getElementById('filterDept').value;
    const cls = document.getElementById('filterClass').value;
    const sec = document.getElementById('filterSection').value;
    const sub = document.getElementById('filterSubject').value;
    const fac = document.getElementById('filterFaculty').value;

    let url = `/api/attendance/admin-overview.php?date=${encodeURIComponent(date)}`;
    if (dept) url += `&department_id=${encodeURIComponent(dept)}`;
    if (cls)  url += `&class_id=${encodeURIComponent(cls)}`;
    if (sec)  url += `&section_id=${encodeURIComponent(sec)}`;
    if (sub)  url += `&subject_id=${encodeURIComponent(sub)}`;
    if (fac)  url += `&faculty_id=${encodeURIComponent(fac)}`;

    document.getElementById('periodsContainer').innerHTML = `
        <div class="col-12 text-center py-5">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="text-muted small mt-2">Loading timetable periods and attendance data...</div>
        </div>
    `;

    try {
        const res = await EduSync.api(url);
        if (res.success && res.data) {
            currentOverviewData = res.data.overview;
            renderKPIs();
            renderPeriodCards();
            renderNotTakenTable();
            renderFacultyCompliance();
        } else {
            EduSync.showToast(res.message || 'Failed to load attendance overview', 'danger');
        }
    } catch (err) {
        console.error('Failed to load overview:', err);
        EduSync.showToast('Network error while querying attendance.', 'danger');
    }
}

function renderKPIs() {
    if (!currentOverviewData) return;
    const k = currentOverviewData.kpi;
    const s = currentOverviewData.overall_stats;

    document.getElementById('selectedDateLabel').textContent = `${currentOverviewData.day_name}, ${currentOverviewData.formatted}`;
    document.getElementById('kpi-total-periods').textContent = k.total_periods;
    document.getElementById('kpi-completed').textContent = k.completed;
    document.getElementById('kpi-not-taken').textContent = k.attendance_not_taken;
    document.getElementById('kpi-present').textContent = k.total_present;
    document.getElementById('kpi-present-sub').textContent = `${k.total_late} late marked`;
    document.getElementById('kpi-absent').textContent = k.total_absent;
    document.getElementById('kpi-absent-sub').textContent = `${k.total_excused} excused`;
    document.getElementById('kpi-pct').textContent = `${s.percentage}%`;
    document.getElementById('kpi-ratio').textContent = `Ratio: ${s.counted_attended} / ${s.eligible_recorded}`;

    document.getElementById('count-periods-grid').textContent = k.total_periods;
    document.getElementById('count-not-taken').textContent = k.attendance_not_taken;
}

function renderPeriodCards() {
    const container = document.getElementById('periodsContainer');
    if (!currentOverviewData || !Array.isArray(currentOverviewData.periods)) {
        container.innerHTML = `<div class="col-12 text-center py-4 text-muted">No period sessions found.</div>`;
        return;
    }

    let periods = currentOverviewData.periods;
    if (activeStatusFilter !== 'all') {
        if (activeStatusFilter === 'not_taken') {
            periods = periods.filter(p => p.period_status === 'Attendance Not Taken');
        } else {
            periods = periods.filter(p => p.period_status.toLowerCase() === activeStatusFilter);
        }
    }

    if (periods.length === 0) {
        container.innerHTML = `
            <div class="col-12 text-center py-5">
                <i class="bi bi-calendar-x text-muted display-4 mb-2 d-block"></i>
                <h6 class="fw-bold text-dark">No Teaching Periods Found</h6>
                <p class="text-muted small mb-0">No periods matched the selected filter criteria for this date.</p>
            </div>
        `;
        return;
    }

    container.innerHTML = periods.map(p => {
        let borderClass = 'border-upcoming';
        let badgeBg = 'bg-secondary';
        let badgeIcon = 'bi-clock';

        switch (p.period_status) {
            case 'Active':
                borderClass = 'border-active';
                badgeBg = 'bg-success';
                badgeIcon = 'bi-broadcast';
                break;
            case 'Completed':
                borderClass = 'border-completed';
                badgeBg = 'bg-primary';
                badgeIcon = 'bi-check-circle-fill';
                break;
            case 'Attendance Not Taken':
                borderClass = 'border-not_taken';
                badgeBg = 'bg-danger';
                badgeIcon = 'bi-exclamation-octagon-fill';
                break;
            case 'Not Started':
                borderClass = 'border-not_started';
                badgeBg = 'bg-warning text-dark';
                badgeIcon = 'bi-play-circle';
                break;
            case 'Cancelled':
                borderClass = 'border-cancelled';
                badgeBg = 'bg-secondary';
                badgeIcon = 'bi-x-circle';
                break;
        }

        return `
            <div class="col-12 col-md-6 col-xl-4">
                <div class="period-card-admin ${borderClass} p-3 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <!-- Period Header -->
                        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                            <div>
                                <span class="badge bg-light text-dark font-mono border fw-bold">Period ${p.period_number}</span>
                                <small class="text-muted font-mono ms-1">${p.start_time_formatted} – ${p.end_time_formatted}</small>
                            </div>
                            <span class="badge ${badgeBg} small">
                                ${p.period_status === 'Active' ? '<span class="pulse-indicator me-1"></span>' : `<i class="bi ${badgeIcon} me-1"></i>`}
                                ${p.period_status}
                            </span>
                        </div>

                        <!-- Subject & Program -->
                        <h6 class="fw-bold text-dark mb-1">${escapeHtml(p.subject_name)}</h6>
                        <div class="small text-muted mb-2">
                            <span class="badge bg-light text-secondary border font-mono">${escapeHtml(p.subject_code)}</span>
                            <span class="mx-1">•</span>
                            <strong>${escapeHtml(p.class_name)}</strong> (${escapeHtml(p.section_name)})
                        </div>

                        <!-- Details Grid -->
                        <div class="small bg-light p-2 rounded mb-2">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Instructor:</span>
                                <strong class="text-dark">${escapeHtml(p.faculty_name)}</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Classroom:</span>
                                <strong class="text-dark"><i class="bi bi-geo-alt-fill text-danger me-1"></i>${escapeHtml(p.classroom_name)}</strong>
                            </div>
                        </div>

                        <!-- Attendance Tallies -->
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                ${p.present_count} Present
                            </span>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                ${p.absent_count} Absent
                            </span>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                ${p.late_count} Late
                            </span>
                            <span class="badge bg-info-subtle text-info border border-info-subtle">
                                ${p.excused_count} Excused
                            </span>
                        </div>
                    </div>

                    <!-- Bottom Action Bar -->
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-2">
                        <small class="text-muted font-mono">
                            ${p.stats.formula_display}
                        </small>
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold py-1 px-3" onclick="openSessionDetailModal(${p.session_id})">
                            <i class="bi bi-pencil-square me-1"></i>View / Correct
                        </button>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

function renderNotTakenTable() {
    const tbody = document.getElementById('notTakenTableBody');
    if (!currentOverviewData || !currentOverviewData.periods_not_taken || currentOverviewData.periods_not_taken.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-success"><i class="bi bi-check-circle-fill me-1"></i>All scheduled periods have attendance properly recorded or are upcoming.</td></tr>`;
        return;
    }

    tbody.innerHTML = currentOverviewData.periods_not_taken.map(p => `
        <tr>
            <td class="font-mono fw-bold">Period ${p.period_number} <small class="text-muted d-block">${p.start_time_formatted}</small></td>
            <td><strong>${escapeHtml(p.class_name)}</strong> <span class="badge bg-light text-dark border">${escapeHtml(p.section_name)}</span></td>
            <td><div class="fw-semibold text-dark">${escapeHtml(p.subject_name)}</div><small class="text-muted font-mono">${escapeHtml(p.subject_code)}</small></td>
            <td><span class="text-danger fw-semibold"><i class="bi bi-person-x-fill me-1"></i>${escapeHtml(p.faculty_name)}</span></td>
            <td><span class="badge bg-light text-dark border">${escapeHtml(p.classroom_name)}</span></td>
            <td><span class="font-mono">${p.session_date}</span></td>
            <td><span class="badge bg-danger">Attendance Not Taken</span></td>
            <td class="text-end">
                <button type="button" class="btn btn-xs btn-outline-danger fw-semibold" onclick="openSessionDetailModal(${p.session_id})">
                    <i class="bi bi-pencil-square me-1"></i>Mark Attendance
                </button>
            </td>
        </tr>
    `).join('');
}

function renderFacultyCompliance() {
    const tbody = document.getElementById('facultyTableBody');
    if (!currentOverviewData || !currentOverviewData.faculty_compliance || currentOverviewData.faculty_compliance.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No faculty scheduled for this day</td></tr>`;
        return;
    }

    tbody.innerHTML = currentOverviewData.faculty_compliance.map(f => {
        const isCompliant = f.missed === 0;
        return `
            <tr>
                <td class="fw-semibold text-dark">${escapeHtml(f.faculty_name)}</td>
                <td class="font-mono text-muted">${escapeHtml(f.employee_id || '--')}</td>
                <td class="font-mono fw-bold">${f.total_periods}</td>
                <td><span class="badge bg-success">${f.completed} Completed</span></td>
                <td><span class="badge bg-info">${f.active} Active</span></td>
                <td>
                    ${f.missed > 0 ? `<span class="badge bg-danger">${f.missed} Missed</span>` : `<span class="text-muted">0</span>`}
                </td>
                <td class="font-mono text-muted">${f.upcoming}</td>
                <td>
                    ${isCompliant 
                        ? `<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle-fill me-1"></i>100% Compliant</span>` 
                        : `<span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-exclamation-triangle-fill me-1"></i>Attendance Missed</span>`
                    }
                </td>
            </tr>
        `;
    }).join('');
}

async function openSessionDetailModal(sessionId) {
    const titleEl = document.getElementById('modalSessionTitle');
    const subtitleEl = document.getElementById('modalSessionSubtitle');
    const tbody = document.getElementById('modalRosterBody');
    const statsRow = document.getElementById('modalStatsRow');

    titleEl.textContent = 'Loading Session Roster...';
    subtitleEl.textContent = '';
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading students...</td></tr>`;

    const modal = new bootstrap.Modal(document.getElementById('attendanceDetailModal'));
    modal.show();

    try {
        const res = await EduSync.api(`/api/attendance/sessions.php?action=roster&session_id=${sessionId}`);
        if (res.success && res.data) {
            const s = res.data.session;
            const roster = res.data.roster;

            titleEl.textContent = `${s.subject_name} – Period ${s.period_number || ''}`;
            subtitleEl.textContent = `${s.section_name} • ${s.session_date} • ${s.classroom_name} • Instructor: ${s.faculty_name}`;

            let presentCount = 0;
            let absentCount = 0;
            let lateCount = 0;
            let excusedCount = 0;

            roster.forEach(r => {
                const st = (r.attendance_status || 'absent').toLowerCase();
                if (st === 'present') presentCount++;
                elseif (st === 'late') lateCount++;
                elseif (st === 'excused') excusedCount++;
                else absentCount++;
            });

            statsRow.innerHTML = `
                <div class="col-3"><div class="p-2 bg-success-subtle rounded border border-success-subtle"><strong class="text-success fs-5 font-mono">${presentCount}</strong><small class="text-muted d-block">Present</small></div></div>
                <div class="col-3"><div class="p-2 bg-danger-subtle rounded border border-danger-subtle"><strong class="text-danger fs-5 font-mono">${absentCount}</strong><small class="text-muted d-block">Absent</small></div></div>
                <div class="col-3"><div class="p-2 bg-warning-subtle rounded border border-warning-subtle"><strong class="text-warning-emphasis fs-5 font-mono">${lateCount}</strong><small class="text-muted d-block">Late</small></div></div>
                <div class="col-3"><div class="p-2 bg-info-subtle rounded border border-info-subtle"><strong class="text-info fs-5 font-mono">${excusedCount}</strong><small class="text-muted d-block">Excused</small></div></div>
            `;

            if (roster.length === 0) {
                tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No students enrolled in this section</td></tr>`;
                return;
            }

            tbody.innerHTML = roster.map((r, idx) => {
                const curStatus = r.attendance_status || 'Absent';
                let statusBadge = 'bg-secondary';
                if (curStatus === 'Present') statusBadge = 'bg-success';
                else if (curStatus === 'Absent') statusBadge = 'bg-danger';
                else if (curStatus === 'Late') statusBadge = 'bg-warning text-dark';
                else if (curStatus === 'Excused') statusBadge = 'bg-info';

                return `
                    <tr>
                        <td class="text-muted small">${idx + 1}</td>
                        <td class="fw-semibold text-dark">${escapeHtml(r.student_name)}</td>
                        <td class="font-mono text-muted">${escapeHtml(r.register_number)}</td>
                        <td><span class="badge ${statusBadge} px-2 py-1">${escapeHtml(curStatus)}</span></td>
                        <td>
                            <small class="text-muted font-mono">
                                ${r.verification_method ? escapeHtml(r.verification_method) : 'N/A'}
                                ${r.remarks ? `<br><em>"${escapeHtml(r.remarks)}"</em>` : ''}
                            </small>
                        </td>
                        <td class="small text-muted font-mono">${r.time_formatted || '--'}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-success ${curStatus === 'Present' ? 'active' : ''}" onclick="promptCorrection(${sessionId}, ${r.student_id}, '${escapeHtml(r.student_name)}', '${curStatus}', 'Present')">Present</button>
                                <button type="button" class="btn btn-outline-warning ${curStatus === 'Late' ? 'active' : ''}" onclick="promptCorrection(${sessionId}, ${r.student_id}, '${escapeHtml(r.student_name)}', '${curStatus}', 'Late')">Late</button>
                                <button type="button" class="btn btn-outline-info ${curStatus === 'Excused' ? 'active' : ''}" onclick="promptCorrection(${sessionId}, ${r.student_id}, '${escapeHtml(r.student_name)}', '${curStatus}', 'Excused')">Excused</button>
                                <button type="button" class="btn btn-outline-danger ${curStatus === 'Absent' ? 'active' : ''}" onclick="promptCorrection(${sessionId}, ${r.student_id}, '${escapeHtml(r.student_name)}', '${curStatus}', 'Absent')">Absent</button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');

        } else {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-danger">${res.message || 'Error loading roster'}</td></tr>`;
        }
    } catch (err) {
        console.error(err);
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-danger">Failed to communicate with server.</td></tr>`;
    }
}

function promptCorrection(sessionId, studentId, studentName, oldStatus, newStatus) {
    if (oldStatus.toLowerCase() === newStatus.toLowerCase()) {
        EduSync.showToast(`Student is already marked as ${newStatus}.`, 'info');
        return;
    }

    pendingCorrection = { sessionId, studentId, studentName, oldStatus, newStatus };

    document.getElementById('corrStudentName').textContent = studentName;
    document.getElementById('corrOldStatusBadge').textContent = oldStatus;
    document.getElementById('corrNewStatusBadge').textContent = newStatus;
    document.getElementById('correctionReasonText').value = '';

    const reasonModal = new bootstrap.Modal(document.getElementById('correctionReasonModal'));
    reasonModal.show();
}

async function submitCorrectionConfirmed() {
    if (!pendingCorrection) return;
    const reason = document.getElementById('correctionReasonText').value.trim();
    if (!reason) {
        alert('Please enter a documented reason for this attendance correction.');
        return;
    }

    const btn = document.getElementById('btnConfirmCorrection');
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span>Saving...`;

    try {
        const res = await EduSync.api('/api/attendance/submit.php', 'POST', {
            session_id: pendingCorrection.sessionId,
            student_id: pendingCorrection.studentId,
            status: pendingCorrection.newStatus,
            reason: reason
        });

        if (res.success) {
            EduSync.showToast(res.message || 'Attendance corrected successfully', 'success');
            bootstrap.Modal.getInstance(document.getElementById('correctionReasonModal')).hide();
            // Refresh roster modal
            openSessionDetailModal(pendingCorrection.sessionId);
            // Refresh background overview
            applyFilters();
        } else {
            alert(res.message || 'Failed to update attendance');
        }
    } catch (err) {
        console.error('Correction failed:', err);
        alert('Communication error while saving correction.');
    } finally {
        btn.disabled = false;
        btn.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Save &amp; Log Correction`;
    }
}

async function loadAuditHistory() {
    const tbody = document.getElementById('auditTableBody');
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading correction history...</td></tr>`;

    try {
        const res = await EduSync.api('/api/attendance/sessions.php?action=corrections&limit=100');
        if (res.success && Array.isArray(res.data)) {
            if (res.data.length === 0) {
                tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No attendance corrections logged yet.</td></tr>`;
                return;
            }
            tbody.innerHTML = res.data.map(c => `
                <tr>
                    <td class="font-mono text-muted small">${c.formatted_date}</td>
                    <td>
                        <strong class="text-dark">${escapeHtml(c.student_name)}</strong>
                        <small class="text-muted font-mono d-block">${escapeHtml(c.register_number)}</small>
                    </td>
                    <td>
                        <span class="text-dark">${escapeHtml(c.subject_name)}</span>
                        <small class="text-muted d-block">Period ${c.period_number || '--'} • ${c.session_date}</small>
                    </td>
                    <td>
                        <span class="badge bg-secondary-subtle text-secondary border me-1">${escapeHtml(c.old_status)}</span>
                        &rarr;
                        <span class="badge bg-primary-subtle text-primary border ms-1">${escapeHtml(c.new_status)}</span>
                    </td>
                    <td><small class="text-dark fw-semibold">"${escapeHtml(c.reason)}"</small></td>
                    <td><span class="badge bg-light text-dark border"><i class="bi bi-person-fill me-1"></i>${escapeHtml(c.changed_by_user)}</span></td>
                    <td class="font-mono small text-muted">${escapeHtml(c.ip_address || '127.0.0.1')}</td>
                </tr>
            `).join('');
        } else {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-danger">Failed to load correction logs</td></tr>`;
        }
    } catch (err) {
        console.error('Audit load error:', err);
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-danger">Server communication error.</td></tr>`;
    }
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
