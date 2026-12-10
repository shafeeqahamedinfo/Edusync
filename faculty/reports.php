<?php
/**
 * EduSync Faculty: Course & Section Attendance Reports
 */
$pageTitle = 'Course Attendance Reports';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2 d-print-none">
    <div>
        <h2 class="fw-bold mb-1">Course Attendance Reports &amp; Registers</h2>
        <p class="text-muted mb-0">Monitor student attendance percentages, exam hall ticket eligibility, and period-wise check-in logs for your assigned subjects.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/faculty/academic-reports.php" class="btn btn-primary btn-sm shadow-sm">
            <i class="bi bi-file-earmark-bar-graph me-1"></i>Course Academic Reports
        </a>
        <a href="<?= APP_BASE_PATH ?>/faculty/attendance.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-clock-history me-1"></i>My Period Attendance
        </a>
        <button class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print Register
        </button>
        <button class="btn btn-outline-secondary btn-sm" id="btnExportCSV" onclick="exportReportCSV()">
            <i class="bi bi-file-earmark-excel me-1"></i>Export CSV
        </button>
    </div>
</div>

<!-- Print-Only Header Block -->
<div class="d-none d-print-block mb-4 border-bottom pb-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h3 class="fw-bold text-dark mb-0">EduSync Academic Management System</h3>
            <h5 class="text-secondary mb-1" id="printReportTitle">Course Attendance Register</h5>
            <small class="text-muted" id="printFiltersSummary">Faculty: <?= htmlspecialchars($user['name'] ?? 'Faculty Member') ?></small>
        </div>
        <div class="text-end font-mono small">
            <div><strong>Generated:</strong> <?= date('d-M-Y h:i A') ?></div>
            <div><strong>Faculty In-Charge:</strong> <?= htmlspecialchars($user['name'] ?? 'Faculty Member') ?></div>
            <div class="text-success fw-bold">Official Register</div>
        </div>
    </div>
</div>

<!-- Report Type Tab Navigation -->
<div class="card card-custom p-2 mb-4 d-print-none shadow-sm">
    <div class="nav nav-pills nav-fill gap-1 flex-wrap" id="reportTypeTabs" role="tablist">
        <button class="nav-link active py-2 px-3 fw-semibold small" data-type="student">
            <i class="bi bi-person-lines-fill me-1"></i>Student-Wise
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small" data-type="section">
            <i class="bi bi-diagram-2 me-1"></i>Section-Wise
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small" data-type="subject">
            <i class="bi bi-journal-text me-1"></i>Subject-Wise
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small" data-type="period">
            <i class="bi bi-calendar3-range me-1"></i>Period-Wise
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small" data-type="daily">
            <i class="bi bi-calendar-day me-1"></i>Daily Log
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small" data-type="weekly">
            <i class="bi bi-calendar-week me-1"></i>Weekly
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small text-danger" data-type="shortage">
            <i class="bi bi-shield-exclamation me-1"></i>Shortage (&lt;75%)
        </button>
        <button class="nav-link py-2 px-3 fw-semibold small" data-type="method">
            <i class="bi bi-qr-code-scan me-1"></i>Method Summary
        </button>
    </div>
</div>

<!-- Dynamic Multi-Filter Bar -->
<div class="card card-custom p-3 p-md-4 mb-4 d-print-none shadow-sm">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
            <i class="bi bi-funnel text-primary"></i> Course Filters &amp; Date Range
        </h6>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-link text-decoration-none text-muted p-0" onclick="resetFilters()">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filters
            </button>
        </div>
    </div>

    <form id="filterForm" onsubmit="event.preventDefault(); applyReportFilters();">
        <div class="row g-2 g-md-3">
            <!-- Quick Date Range -->
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small fw-semibold text-muted mb-1">Date Range</label>
                <select class="form-select form-select-sm" id="quickDateRange" onchange="handleDatePreset(this.value)">
                    <option value="all">All Dates</option>
                    <option value="today">Today (<?= date('d M') ?>)</option>
                    <option value="this_week">This Week</option>
                    <option value="this_month" selected>This Month (<?= date('M Y') ?>)</option>
                </select>
            </div>

            <!-- Start Date -->
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small fw-semibold text-muted mb-1">Start Date</label>
                <input type="date" class="form-control form-control-sm font-mono" id="filterStartDate">
            </div>

            <!-- End Date -->
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small fw-semibold text-muted mb-1">End Date</label>
                <input type="date" class="form-control form-control-sm font-mono" id="filterEndDate">
            </div>

            <!-- Subject (Assigned to Faculty) -->
            <div class="col-6 col-md-4 col-lg-3">
                <label class="form-label small fw-semibold text-muted mb-1">My Subject</label>
                <select class="form-select form-select-sm" id="filterSubject">
                    <option value="">All Assigned Subjects</option>
                </select>
            </div>

            <!-- Class & Section -->
            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label small fw-semibold text-muted mb-1">Section</label>
                <select class="form-select form-select-sm" id="filterSection">
                    <option value="">All Sections</option>
                </select>
            </div>

            <!-- Student Search -->
            <div class="col-6 col-md-4 col-lg-3">
                <label class="form-label small fw-semibold text-muted mb-1">Student Search</label>
                <input type="text" class="form-control form-control-sm" id="filterStudent" placeholder="Name or Reg Number...">
            </div>

            <!-- Attendance Status Filter -->
            <div class="col-6 col-md-4 col-lg-3">
                <label class="form-label small fw-semibold text-muted mb-1">Status</label>
                <select class="form-select form-select-sm" id="filterStatus">
                    <option value="">All Statuses</option>
                    <option value="Present">Present Only</option>
                    <option value="Absent">Absent Only</option>
                    <option value="Late">Late Only</option>
                    <option value="Excused">Excused Only</option>
                    <option value="shortage">Shortage (&lt; 75%)</option>
                </select>
            </div>

            <!-- Submit Button -->
            <div class="col-12 col-md-4 col-lg-6 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold shadow-sm">
                    <i class="bi bi-search me-1"></i>Generate Course Report
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Formula & Policy Explanation Card -->
<div class="alert alert-light border shadow-sm p-3 mb-4 rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-3">
    <div class="d-flex align-items-center gap-3">
        <div class="p-2 bg-primary bg-opacity-10 text-primary rounded-circle"><i class="bi bi-calculator fs-5"></i></div>
        <div>
            <div class="fw-bold text-dark">Institutional Attendance Policy &amp; Formula</div>
            <small class="text-muted">
                Formula: <code class="fw-bold text-primary font-mono">Attendance % = Counted Attended Periods / Eligible Recorded Periods &times; 100</code>
                &bull; Counted: Present + Late &bull; Denominator: excludes excused periods and unsubmitted faculty sessions.
            </small>
        </div>
    </div>
    <div class="font-mono small text-secondary bg-white p-2 rounded border" id="formulaPolicySummary">
        Formula Ratio: <strong class="text-dark" id="summaryRatioDisplay">-- / --</strong> &bull; Course Average: <strong class="text-primary" id="summaryOverallPct">--%</strong>
    </div>
</div>

<!-- Summary Statistics Banner -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <div class="p-3 rounded-3 bg-light border text-center">
            <span class="text-muted small fw-semibold d-block text-uppercase">Eligible Periods</span>
            <span class="h4 fw-bold font-mono text-dark mb-0 d-block mt-1" id="statEligible">0</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle text-center">
            <span class="text-success small fw-semibold d-block text-uppercase">Present</span>
            <span class="h4 fw-bold font-mono text-success mb-0 d-block mt-1" id="statPresent">0</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="p-3 rounded-3 bg-warning-subtle border border-warning-subtle text-center">
            <span class="text-warning small fw-semibold d-block text-uppercase">Late</span>
            <span class="h4 fw-bold font-mono text-warning mb-0 d-block mt-1" id="statLate">0</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="p-3 rounded-3 bg-info-subtle border border-info-subtle text-center">
            <span class="text-info small fw-semibold d-block text-uppercase">Excused</span>
            <span class="h4 fw-bold font-mono text-info mb-0 d-block mt-1" id="statExcused">0</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="p-3 rounded-3 bg-danger-subtle border border-danger-subtle text-center">
            <span class="text-danger small fw-semibold d-block text-uppercase">Absent</span>
            <span class="h4 fw-bold font-mono text-danger mb-0 d-block mt-1" id="statAbsent">0</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="p-3 rounded-3 bg-primary-subtle border border-primary-subtle text-center">
            <span class="text-primary small fw-semibold d-block text-uppercase">Attendance %</span>
            <span class="h4 fw-bold font-mono text-primary mb-0 d-block mt-1" id="statPercentage">--%</span>
        </div>
    </div>
</div>

<!-- Main Report Data Table Card -->
<div class="card card-custom p-0 mb-4 shadow-sm overflow-hidden">
    <div class="d-flex justify-content-between align-items-center p-3 p-md-4 border-bottom bg-light bg-opacity-50">
        <div>
            <h5 class="fw-bold text-dark mb-0" id="reportHeaderTitle">Student Attendance Register</h5>
            <small class="text-muted" id="reportRowCountText">Displaying attendance records</small>
        </div>
        <div class="d-print-none">
            <span class="badge bg-secondary-subtle text-secondary font-mono" id="reportTimestamp">--</span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="reportTable">
            <thead class="table-light text-uppercase small" id="reportTableHead"></thead>
            <tbody id="reportTableBody">
                <tr>
                    <td colspan="10" class="text-center py-5 text-muted">
                        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                        Generating course report...
                    </td>
                </tr>
            </tbody>
            <tfoot class="table-light fw-bold font-mono" id="reportTableFoot"></tfoot>
        </table>
    </div>
</div>

<!-- Print-Only Signature Blocks -->
<div class="d-none d-print-block mt-5 pt-4 border-top">
    <div class="row text-center">
        <div class="col-6">
            <div style="height: 50px;"></div>
            <div class="border-top pt-2"><strong>Faculty In-Charge Signature</strong></div>
        </div>
        <div class="col-6">
            <div style="height: 50px;"></div>
            <div class="border-top pt-2"><strong>Head of Department (HOD)</strong></div>
        </div>
    </div>
</div>

<style>
@media print {
    .d-print-none, .app-sidebar, .app-navbar, .sidebar, nav, header {
        display: none !important;
    }
    body, .app-main, .content-body {
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
    }
    .card-custom {
        border: none !important;
        box-shadow: none !important;
    }
    table {
        font-size: 11px !important;
        width: 100% !important;
        border-collapse: collapse !important;
    }
    th, td {
        padding: 4px 6px !important;
        border: 1px solid #dee2e6 !important;
    }
}
</style>

<script>
let currentReportType = 'student';
let reportMetadata = {};
let currentReportResult = null;

function handleDatePreset(preset) {
    const startInput = document.getElementById('filterStartDate');
    const endInput   = document.getElementById('filterEndDate');
    const now = new Date();

    if (preset === 'all') {
        startInput.value = '';
        endInput.value = '';
    } else if (preset === 'today') {
        const dStr = now.toISOString().split('T')[0];
        startInput.value = dStr;
        endInput.value = dStr;
    } else if (preset === 'this_week') {
        const first = now.getDate() - now.getDay() + 1;
        const last = first + 6;
        const monday = new Date(now.setDate(first)).toISOString().split('T')[0];
        const sunday = new Date(now.setDate(last)).toISOString().split('T')[0];
        startInput.value = monday;
        endInput.value = sunday;
    } else if (preset === 'this_month') {
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        startInput.value = `${y}-${m}-01`;
        const lastDay = new Date(y, now.getMonth() + 1, 0).getDate();
        endInput.value = `${y}-${m}-${lastDay}`;
    }
}

function resetFilters() {
    document.getElementById('quickDateRange').value = 'this_month';
    handleDatePreset('this_month');
    document.getElementById('filterSubject').value = '';
    document.getElementById('filterSection').value = '';
    document.getElementById('filterStudent').value = '';
    document.getElementById('filterStatus').value = '';
    applyReportFilters();
}

function buildQueryParams() {
    const params = new URLSearchParams();
    params.set('type', currentReportType);

    const start = document.getElementById('filterStartDate').value;
    const end   = document.getElementById('filterEndDate').value;
    if (start) params.set('start_date', start);
    if (end)   params.set('end_date', end);

    const sec  = document.getElementById('filterSection').value;
    const sub  = document.getElementById('filterSubject').value;
    const st   = document.getElementById('filterStudent').value.trim();
    const stat = document.getElementById('filterStatus').value;

    if (sec)  params.set('section_id', sec);
    if (sub)  params.set('subject_id', sub);
    if (st)   params.set('student', st);
    if (stat) params.set('status', stat);

    return params.toString();
}

async function applyReportFilters() {
    const tbody = document.getElementById('reportTableBody');
    tbody.innerHTML = `<tr><td colspan="12" class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading ${currentReportType} report...</td></tr>`;

    try {
        const q = buildQueryParams();
        const res = await EduSync.api(`/api/attendance/reports.php?${q}`);
        if (!res.success || !res.data) {
            tbody.innerHTML = `<tr><td colspan="12" class="text-center py-5 text-danger">${res.message || 'Error generating report'}</td></tr>`;
            return;
        }

        currentReportResult = res.data.report;
        reportMetadata = res.data.metadata || {};

        populateFilterDropdowns();
        renderSummaryKPIs(currentReportResult.summary);
        renderReportTable(currentReportResult);

    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="12" class="text-center py-5 text-danger">Failed to connect to report API: ${err.message}</td></tr>`;
    }
}

function populateFilterDropdowns() {
    // Subjects
    const subSelect = document.getElementById('filterSubject');
    if (subSelect.options.length <= 1 && reportMetadata.subjects) {
        reportMetadata.subjects.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = `${s.subject_code} - ${s.subject_name}`;
            subSelect.appendChild(opt);
        });
    }

    // Sections
    const secSelect = document.getElementById('filterSection');
    if (secSelect.options.length <= 1 && reportMetadata.sections) {
        reportMetadata.sections.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.name;
            secSelect.appendChild(opt);
        });
    }
}

function renderSummaryKPIs(sum) {
    if (!sum) return;
    document.getElementById('statEligible').textContent   = sum.total_eligible ?? 0;
    document.getElementById('statPresent').textContent    = sum.total_present ?? 0;
    document.getElementById('statLate').textContent       = sum.total_late ?? 0;
    document.getElementById('statExcused').textContent    = sum.total_excused ?? 0;
    document.getElementById('statAbsent').textContent     = sum.total_absent ?? 0;
    document.getElementById('statPercentage').textContent = (sum.overall_percentage ?? 0) + '%';

    document.getElementById('summaryRatioDisplay').textContent = `${(sum.total_present || 0) + (sum.total_late || 0)} / ${sum.total_eligible || 0}`;
    document.getElementById('summaryOverallPct').textContent   = (sum.overall_percentage ?? 0) + '%';
    document.getElementById('reportTimestamp').textContent     = 'Generated: ' + (new Date().toLocaleTimeString());
}

function renderReportTable(report) {
    const thead = document.getElementById('reportTableHead');
    const tbody = document.getElementById('reportTableBody');
    const tfoot = document.getElementById('reportTableFoot');
    const title = document.getElementById('reportHeaderTitle');
    const countText = document.getElementById('reportRowCountText');

    const data = report.data || [];
    const type = report.report_type;
    const sum  = report.summary || {};

    title.textContent = formatReportTitle(type);
    countText.textContent = `Showing ${data.length} records &bull; Formula Policy: Attended / Eligible * 100`;

    document.getElementById('printReportTitle').textContent = formatReportTitle(type);
    document.getElementById('printFiltersSummary').textContent = `Type: ${formatReportTitle(type)} | Date: ${report.filters.start_date || 'All'} to ${report.filters.end_date || 'All'}`;

    if (data.length === 0) {
        tbody.innerHTML = `<tr><td colspan="12" class="text-center py-5 text-muted"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No attendance records match your assigned subjects.</td></tr>`;
        thead.innerHTML = '';
        tfoot.innerHTML = '';
        return;
    }

    if (type === 'student') {
        thead.innerHTML = `
            <tr>
                <th>Reg No</th>
                <th>Student Name</th>
                <th>Class &amp; Section</th>
                <th>Subject</th>
                <th class="text-center">Eligible</th>
                <th class="text-center text-success">Present</th>
                <th class="text-center text-warning">Late</th>
                <th class="text-center text-info">Excused</th>
                <th class="text-center text-danger">Absent</th>
                <th style="min-width: 140px;">Attendance %</th>
                <th>Formula Ratio</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr>
                <td class="font-mono fw-bold text-dark">${escapeHtml(r.register_number)}</td>
                <td class="fw-semibold text-dark">${escapeHtml(r.student_name)}</td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(r.class_name)} - ${escapeHtml(r.section_name)}</span></td>
                <td><span class="small fw-semibold text-dark">${escapeHtml(r.subject_name)}</span> <span class="badge bg-light text-secondary font-mono">${escapeHtml(r.subject_code)}</span></td>
                <td class="text-center font-mono">${r.eligible_periods}</td>
                <td class="text-center font-mono fw-bold text-success">${r.present_count}</td>
                <td class="text-center font-mono text-warning">${r.late_count}</td>
                <td class="text-center font-mono text-info">${r.excused_count}</td>
                <td class="text-center font-mono fw-bold text-danger">${r.absent_count}</td>
                <td>${renderProgressBar(r.attendance_percentage)}</td>
                <td class="font-mono small text-muted">${escapeHtml(r.formula_display)}</td>
            </tr>`).join('');
        tfoot.innerHTML = `
            <tr>
                <td colspan="4">TOTALS</td>
                <td class="text-center font-mono">${sum.total_eligible}</td>
                <td class="text-center font-mono text-success">${sum.total_present}</td>
                <td class="text-center font-mono text-warning">${sum.total_late}</td>
                <td class="text-center font-mono text-info">${sum.total_excused}</td>
                <td class="text-center font-mono text-danger">${sum.total_absent}</td>
                <td>${sum.overall_percentage}%</td>
                <td class="font-mono small">${escapeHtml(sum.formula_display)}</td>
            </tr>`;

    } else if (type === 'section') {
        thead.innerHTML = `
            <tr>
                <th>Class &amp; Section</th>
                <th>Subject</th>
                <th class="text-center">Eligible</th>
                <th class="text-center text-success">Present</th>
                <th class="text-center text-warning">Late</th>
                <th class="text-center text-info">Excused</th>
                <th class="text-center text-danger">Absent</th>
                <th style="min-width: 140px;">Attendance %</th>
                <th>Formula Ratio</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr>
                <td class="fw-bold text-dark">${escapeHtml(r.class_name + ' - ' + r.section_name)}</td>
                <td><span class="small fw-semibold text-dark">${escapeHtml(r.subject_name)}</span> <span class="badge bg-light text-secondary font-mono">${escapeHtml(r.subject_code)}</span></td>
                <td class="text-center font-mono">${r.eligible_periods}</td>
                <td class="text-center font-mono fw-bold text-success">${r.present_count}</td>
                <td class="text-center font-mono text-warning">${r.late_count}</td>
                <td class="text-center font-mono text-info">${r.excused_count}</td>
                <td class="text-center font-mono fw-bold text-danger">${r.absent_count}</td>
                <td>${renderProgressBar(r.attendance_percentage)}</td>
                <td class="font-mono small text-muted">${escapeHtml(r.formula_display)}</td>
            </tr>`).join('');
        tfoot.innerHTML = `
            <tr>
                <td colspan="2">TOTALS</td>
                <td class="text-center font-mono">${sum.total_eligible}</td>
                <td class="text-center font-mono text-success">${sum.total_present}</td>
                <td class="text-center font-mono text-warning">${sum.total_late}</td>
                <td class="text-center font-mono text-info">${sum.total_excused}</td>
                <td class="text-center font-mono text-danger">${sum.total_absent}</td>
                <td>${sum.overall_percentage}%</td>
                <td class="font-mono small">${escapeHtml(sum.formula_display)}</td>
            </tr>`;

    } else if (type === 'subject') {
        thead.innerHTML = `
            <tr>
                <th>Subject Code</th>
                <th>Subject Name</th>
                <th class="text-center">Eligible</th>
                <th class="text-center text-success">Present</th>
                <th class="text-center text-warning">Late</th>
                <th class="text-center text-info">Excused</th>
                <th class="text-center text-danger">Absent</th>
                <th style="min-width: 140px;">Attendance %</th>
                <th>Formula Ratio</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr>
                <td class="font-mono fw-bold text-dark">${escapeHtml(r.subject_code)}</td>
                <td class="fw-semibold text-dark">${escapeHtml(r.subject_name)}</td>
                <td class="text-center font-mono">${r.eligible_periods}</td>
                <td class="text-center font-mono fw-bold text-success">${r.present_count}</td>
                <td class="text-center font-mono text-warning">${r.late_count}</td>
                <td class="text-center font-mono text-info">${r.excused_count}</td>
                <td class="text-center font-mono fw-bold text-danger">${r.absent_count}</td>
                <td>${renderProgressBar(r.attendance_percentage)}</td>
                <td class="font-mono small text-muted">${escapeHtml(r.formula_display)}</td>
            </tr>`).join('');
        tfoot.innerHTML = `
            <tr>
                <td colspan="2">TOTALS</td>
                <td class="text-center font-mono">${sum.total_eligible}</td>
                <td class="text-center font-mono text-success">${sum.total_present}</td>
                <td class="text-center font-mono text-warning">${sum.total_late}</td>
                <td class="text-center font-mono text-info">${sum.total_excused}</td>
                <td class="text-center font-mono text-danger">${sum.total_absent}</td>
                <td>${sum.overall_percentage}%</td>
                <td class="font-mono small">${escapeHtml(sum.formula_display)}</td>
            </tr>`;

    } else if (type === 'period') {
        thead.innerHTML = `
            <tr>
                <th>Session Code</th>
                <th>Date &amp; Period</th>
                <th>Class &amp; Section</th>
                <th>Subject</th>
                <th class="text-center">Enrolled</th>
                <th class="text-center text-success">Present</th>
                <th class="text-center text-warning">Late</th>
                <th class="text-center text-info">Excused</th>
                <th class="text-center text-danger">Absent</th>
                <th style="min-width: 140px;">Attendance %</th>
                <th>Formula Ratio</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr>
                <td class="font-mono fw-bold text-dark">${escapeHtml(r.session_code)}</td>
                <td>
                    <span class="fw-semibold text-dark d-block">${escapeHtml(r.session_date)}</span>
                    <span class="badge bg-primary-subtle text-primary font-mono">Period ${r.period_number}</span>
                </td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(r.class_name)} (${escapeHtml(r.section_name)})</span></td>
                <td><span class="small fw-semibold text-dark">${escapeHtml(r.subject_name)}</span> <span class="badge bg-light text-secondary font-mono">${escapeHtml(r.subject_code)}</span></td>
                <td class="text-center font-mono">${r.eligible_periods}</td>
                <td class="text-center font-mono fw-bold text-success">${r.present_count}</td>
                <td class="text-center font-mono text-warning">${r.late_count}</td>
                <td class="text-center font-mono text-info">${r.excused_count}</td>
                <td class="text-center font-mono fw-bold text-danger">${r.absent_count}</td>
                <td>${renderProgressBar(r.attendance_percentage)}</td>
                <td class="font-mono small text-muted">${escapeHtml(r.formula_display)}</td>
            </tr>`).join('');
        tfoot.innerHTML = `
            <tr>
                <td colspan="4">TOTALS</td>
                <td class="text-center font-mono">${sum.total_eligible}</td>
                <td class="text-center font-mono text-success">${sum.total_present}</td>
                <td class="text-center font-mono text-warning">${sum.total_late}</td>
                <td class="text-center font-mono text-info">${sum.total_excused}</td>
                <td class="text-center font-mono text-danger">${sum.total_absent}</td>
                <td>${sum.overall_percentage}%</td>
                <td class="font-mono small">${escapeHtml(sum.formula_display)}</td>
            </tr>`;

    } else if (type === 'daily' || type === 'weekly') {
        thead.innerHTML = `
            <tr>
                <th>Period Timeframe</th>
                <th>Date / Key</th>
                <th class="text-center">Eligible Periods</th>
                <th class="text-center text-success">Present</th>
                <th class="text-center text-warning">Late</th>
                <th class="text-center text-info">Excused</th>
                <th class="text-center text-danger">Absent</th>
                <th style="min-width: 140px;">Attendance %</th>
                <th>Formula Ratio</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr>
                <td class="fw-bold text-dark">${escapeHtml(r.period_label)}</td>
                <td class="font-mono text-secondary">${escapeHtml(r.date_key)}</td>
                <td class="text-center font-mono">${r.eligible_periods}</td>
                <td class="text-center font-mono fw-bold text-success">${r.present_count}</td>
                <td class="text-center font-mono text-warning">${r.late_count}</td>
                <td class="text-center font-mono text-info">${r.excused_count}</td>
                <td class="text-center font-mono fw-bold text-danger">${r.absent_count}</td>
                <td>${renderProgressBar(r.attendance_percentage)}</td>
                <td class="font-mono small text-muted">${escapeHtml(r.formula_display)}</td>
            </tr>`).join('');
        tfoot.innerHTML = `
            <tr>
                <td colspan="2">TOTALS</td>
                <td class="text-center font-mono">${sum.total_eligible}</td>
                <td class="text-center font-mono text-success">${sum.total_present}</td>
                <td class="text-center font-mono text-warning">${sum.total_late}</td>
                <td class="text-center font-mono text-info">${sum.total_excused}</td>
                <td class="text-center font-mono text-danger">${sum.total_absent}</td>
                <td>${sum.overall_percentage}%</td>
                <td class="font-mono small">${escapeHtml(sum.formula_display)}</td>
            </tr>`;

    } else if (type === 'shortage') {
        thead.innerHTML = `
            <tr>
                <th>Reg No</th>
                <th>Student Name</th>
                <th>Class &amp; Section</th>
                <th class="text-center">Eligible</th>
                <th class="text-center text-success">Present</th>
                <th class="text-center text-warning">Late</th>
                <th class="text-center text-info">Excused</th>
                <th class="text-center text-danger">Absent</th>
                <th style="min-width: 140px;">Attendance %</th>
                <th>Warning Status</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr class="table-danger-subtle">
                <td class="font-mono fw-bold text-dark">${escapeHtml(r.register_number)}</td>
                <td class="fw-semibold text-dark">${escapeHtml(r.student_name)}</td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(r.class_name)} (${escapeHtml(r.section_name)})</span></td>
                <td class="text-center font-mono">${r.eligible_periods}</td>
                <td class="text-center font-mono fw-bold text-success">${r.present_count}</td>
                <td class="text-center font-mono text-warning">${r.late_count}</td>
                <td class="text-center font-mono text-info">${r.excused_count}</td>
                <td class="text-center font-mono fw-bold text-danger">${r.absent_count}</td>
                <td>${renderProgressBar(r.attendance_percentage)}</td>
                <td><span class="badge bg-danger text-white"><i class="bi bi-exclamation-triangle-fill me-1"></i>Shortage (&lt;75%)</span></td>
            </tr>`).join('');
        tfoot.innerHTML = `<tr><td colspan="10" class="text-end text-danger fw-bold">Students at Examination Risk: ${data.length}</td></tr>`;

    } else if (type === 'method') {
        thead.innerHTML = `
            <tr>
                <th>Attendance Method</th>
                <th class="text-center">Total Verified Check-ins</th>
                <th class="text-center">Method Usage Share (%)</th>
                <th style="min-width: 200px;">Share Distribution</th>
            </tr>`;
        tbody.innerHTML = data.map(r => `
            <tr>
                <td class="fw-bold text-dark">
                    ${r.method === 'QR' ? '<i class="bi bi-qr-code text-primary me-2"></i>Dynamic QR Code' : ''}
                    ${r.method === 'PIN' ? '<i class="bi bi-shield-lock text-success me-2"></i>6-Digit PIN Code' : ''}
                    ${r.method === 'QR_PIN' ? '<i class="bi bi-shield-check text-info me-2"></i>QR + PIN Dual Auth' : ''}
                    ${r.method === 'MANUAL' ? '<i class="bi bi-pencil-square text-secondary me-2"></i>Manual Faculty Mark' : ''}
                </td>
                <td class="text-center font-mono fw-bold fs-6">${r.count}</td>
                <td class="text-center font-mono fw-bold text-primary">${r.percentage}%</td>
                <td>
                    <div class="progress" style="height: 10px;">
                        <div class="progress-bar ${r.method === 'QR' ? 'bg-primary' : (r.method === 'PIN' ? 'bg-success' : 'bg-info')}" style="width: ${r.percentage}%;"></div>
                    </div>
                </td>
            </tr>`).join('');
        tfoot.innerHTML = `<tr><td colspan="4" class="text-end text-muted">Total check-in verifications evaluated.</td></tr>`;
    }
}

function renderProgressBar(pct) {
    const val = parseFloat(pct || 0);
    const isSafe = val >= 75;
    return `
        <div class="d-flex align-items-center gap-2">
            <div class="progress flex-grow-1" style="height: 6px;">
                <div class="progress-bar ${isSafe ? 'bg-success' : 'bg-danger'}" style="width: ${Math.min(100, val)}%;"></div>
            </div>
            <span class="font-mono fw-bold small ${isSafe ? 'text-success' : 'text-danger'}">${val}%</span>
        </div>`;
}

function formatReportTitle(type) {
    const map = {
        'student': 'Course Student-Wise Attendance Register',
        'section': 'Section-Wise Period Attendance',
        'subject': 'Subject-Wise Course Attendance',
        'period': 'Period-Wise Scheduled Session Register',
        'daily': 'Daily Course Attendance Log',
        'weekly': 'Weekly Teaching Trend Report',
        'shortage': 'Low Attendance &amp; Hall Ticket Shortage Alert (&lt; 75%)',
        'method': 'Verification Method Distribution (QR vs PIN vs Manual)'
    };
    return map[type] || 'Course Attendance Report';
}

function exportReportCSV() {
    const q = buildQueryParams();
    window.location.href = (window.APP_BASE || '') + `/api/attendance/export-csv.php?${q}`;
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

document.querySelectorAll('#reportTypeTabs button').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('#reportTypeTabs button').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        currentReportType = this.getAttribute('data-type');
        applyReportFilters();
    });
});

document.addEventListener('DOMContentLoaded', function() {
    handleDatePreset('this_month');
    applyReportFilters();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
