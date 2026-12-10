<?php
/**
 * EduSync 2.0 – Faculty: Authorized Course Academic Reports & Registers
 * Scoped strictly to the logged-in faculty member's authorized subjects and classes.
 */
$pageTitle = 'Authorized Course Academic Reports – Faculty Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
// Authorized courses
$authStmt = $db->prepare("SELECT fs.*, sub.subject_code, sub.subject_name, sec.name as section_name
                          FROM faculty_subjects fs
                          JOIN subjects sub ON fs.subject_id = sub.id
                          JOIN sections sec ON fs.section_id = sec.id
                          WHERE fs.faculty_id = ?");
$authStmt->execute([$facultyId]);
$authorizedCourses = $authStmt->fetchAll();

// Enrolled students in authorized sections
$authSecIds = array_unique(array_column($authorizedCourses, 'section_id'));
$students = [];
if (!empty($authSecIds)) {
    $secPl = implode(',', array_fill(0, count($authSecIds), '?'));
    $stuStmt = $db->prepare("SELECT id, name, register_number FROM students WHERE section_id IN ($secPl) AND status='active' ORDER BY name");
    $stuStmt->execute($authSecIds);
    $students = $stuStmt->fetchAll();
}

$initialType = $_GET['type'] ?? 'subject_class';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2 d-print-none">
    <div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-subtle text-primary fw-bold text-uppercase px-2 py-1">Staff Reports</span>
            <h2 class="fw-bold mb-0 text-dark">Authorized Course Academic Reports</h2>
        </div>
        <p class="text-muted small mb-0">Class performance registers, attendance shortages, assignment compliance, and early warning follow-ups.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-grid-1x2 me-1"></i>Faculty Dashboard
        </a>
        <button class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print Report / PDF
        </button>
        <button class="btn btn-primary btn-sm" id="btnExportCSV" onclick="exportCurrentReportCSV()">
            <i class="bi bi-file-earmark-excel me-1"></i>Export CSV
        </button>
    </div>
</div>

<!-- Print-Only Institutional Header -->
<div class="d-none d-print-block mb-4 border-bottom pb-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h3 class="fw-bold text-dark mb-0">EduSync Institute of Advanced Technology</h3>
            <h5 class="text-secondary mb-1" id="printReportTitle">Course Academic Report</h5>
            <small class="text-muted" id="printReportFilters">Faculty In-Charge: <?= htmlspecialchars($user['profile']['name'] ?? 'Faculty Member') ?> &bull; Department of <?= htmlspecialchars($user['profile']['department_name'] ?? '') ?></small>
        </div>
        <div class="text-end font-mono small">
            <div><strong>Generated:</strong> <?= date('d-M-Y h:i A') ?></div>
            <div><strong>Staff In-Charge:</strong> <?= htmlspecialchars($user['username'] ?? '') ?></div>
            <div class="text-success fw-bold">Official Faculty Register</div>
        </div>
    </div>
</div>

<!-- Report Tabs -->
<div class="card card-custom p-2 mb-4 d-print-none shadow-sm border-0">
    <div class="nav nav-pills nav-fill gap-1 flex-wrap" id="reportTabs" role="tablist">
        <button class="nav-link <?= ($initialType === 'subject_class') ? 'active' : '' ?> py-2 px-3 fw-semibold small" onclick="switchReportTab('subject_class')">
            <i class="bi bi-mortarboard me-1"></i>1. Class Performance
        </button>
        <button class="nav-link <?= ($initialType === 'individual_student') ? 'active' : '' ?> py-2 px-3 fw-semibold small" onclick="switchReportTab('individual_student')">
            <i class="bi bi-person-badge me-1"></i>2. Student Dossier
        </button>
        <button class="nav-link <?= ($initialType === 'attendance_shortage') ? 'active' : '' ?> py-2 px-3 fw-semibold small text-danger" onclick="switchReportTab('attendance_shortage')">
            <i class="bi bi-shield-exclamation me-1"></i>3. Attendance Shortage (&lt;75%)
        </button>
        <button class="nav-link <?= ($initialType === 'assignment_completion') ? 'active' : '' ?> py-2 px-3 fw-semibold small" onclick="switchReportTab('assignment_completion')">
            <i class="bi bi-file-earmark-check me-1"></i>4. Assignment Progress
        </button>
        <button class="nav-link <?= ($initialType === 'assessment_results') ? 'active' : '' ?> py-2 px-3 fw-semibold small" onclick="switchReportTab('assessment_results')">
            <i class="bi bi-award me-1"></i>5. CIE Mark Sheets
        </button>
        <button class="nav-link <?= ($initialType === 'followup_required') ? 'active' : '' ?> py-2 px-3 fw-semibold small text-warning" onclick="switchReportTab('followup_required')">
            <i class="bi bi-bell-fill me-1"></i>6. Early Warning Follow-Ups
        </button>
    </div>
</div>

<!-- Multi-Filter Bar -->
<div class="card card-custom p-3 p-md-4 mb-4 d-print-none shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
            <i class="bi bi-funnel text-primary"></i> Course Scope &amp; Parameters
        </h6>
        <button class="btn btn-sm btn-link text-decoration-none text-muted p-0" onclick="resetReportFilters()">
            <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filters
        </button>
    </div>

    <form id="reportFilterForm" onsubmit="event.preventDefault(); loadSelectedReport();">
        <div class="row g-2">
            <!-- Student Selector (shown for student dossier) -->
            <div class="col-12 col-md-4 col-lg-3" id="filterStudentCol" style="display:none;">
                <label class="form-label small fw-semibold text-muted mb-1">Select Student</label>
                <select class="form-select form-select-sm" id="filterStudent">
                    <?php foreach ($students as $stu): ?>
                        <option value="<?= $stu['id'] ?>"><?= htmlspecialchars($stu['name']) ?> (<?= htmlspecialchars($stu['register_number']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Authorized Course / Subject -->
            <div class="col-12 col-md-6 col-lg-4">
                <label class="form-label small fw-semibold text-muted mb-1">Course &amp; Section</label>
                <select class="form-select form-select-sm" id="filterSubject">
                    <option value="">All Authorized Courses</option>
                    <?php foreach ($authorizedCourses as $ac): ?>
                        <option value="<?= $ac['subject_id'] ?>"><?= htmlspecialchars($ac['subject_code']) ?> - <?= htmlspecialchars($ac['subject_name']) ?> (<?= htmlspecialchars($ac['section_name']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-lg d-flex align-items-end justify-content-end gap-2">
                <button type="submit" class="btn btn-primary btn-sm px-4">
                    <i class="bi bi-filter me-1"></i>Apply Filter
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Report Content Canvas -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0" id="currentReportHeading">Subject-Wise Class Performance Report</h5>
            <small class="text-muted" id="reportSubtitle">Real MySQL database records &bull; Authorized scope verified</small>
        </div>
        <div class="d-flex gap-2">
            <span class="badge bg-light text-dark border font-mono" id="reportCountBadge">0 Records</span>
            <span class="badge bg-success-subtle text-success border border-success-subtle font-mono">RBAC: Faculty Verified</span>
        </div>
    </div>

    <div id="reportContainer">
        <div class="text-center py-5 text-muted">
            <div class="spinner-border spinner-border-sm text-primary me-2"></div>Generating academic report...
        </div>
    </div>
</div>

<script>
let currentReportType = '<?= $initialType ?>';

document.addEventListener('DOMContentLoaded', function() {
    updateFilterVisibility();
    loadSelectedReport();
});

function switchReportTab(type) {
    currentReportType = type;
    document.querySelectorAll('#reportTabs .nav-link').forEach(btn => btn.classList.remove('active'));
    event.currentTarget.classList.add('active');
    updateFilterVisibility();
    loadSelectedReport();
}

function updateFilterVisibility() {
    const isStu = (currentReportType === 'individual_student');
    document.getElementById('filterStudentCol').style.display = isStu ? 'block' : 'none';
}

function resetReportFilters() {
    document.getElementById('filterSubject').value = '';
    loadSelectedReport();
}

function exportCurrentReportCSV() {
    const q = new URLSearchParams({
        type: currentReportType,
        student_id: document.getElementById('filterStudent').value,
        subject_id: document.getElementById('filterSubject').value
    });
    window.location.href = (window.APP_BASE || '') + `/api/academic/export.php?${q.toString()}`;
}

async function loadSelectedReport() {
    const container = document.getElementById('reportContainer');
    container.innerHTML = `<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Generating ${currentReportType.replace(/_/g, ' ')} report...</div>`;

    const q = new URLSearchParams({
        type: currentReportType,
        student_id: document.getElementById('filterStudent').value,
        subject_id: document.getElementById('filterSubject').value
    });

    try {
        const res = await EduSync.api(`/api/academic/reports.php?${q.toString()}`);
        if (!res.success || !res.data) {
            container.innerHTML = `<div class="alert alert-danger">${res.message || 'Error generating report'}</div>`;
            return;
        }

        const data = res.data;
        const records = data.records;

        const titles = {
            'individual_student': 'Individual Student Academic Performance Dossier',
            'subject_class': 'Authorized Course Class Performance Report',
            'attendance_shortage': 'Attendance Shortage Report (< 75% Cutoff)',
            'assignment_completion': 'Assignment Submission & Evaluation Compliance',
            'assessment_results': 'Continuous Internal Evaluation (CIE) Mark Sheet',
            'followup_required': 'Students Flagged for Academic Follow-Up & Counseling'
        };

        const heading = titles[currentReportType] || 'Academic Report';
        document.getElementById('currentReportHeading').textContent = heading;
        document.getElementById('printReportTitle').textContent = heading;

        const count = Array.isArray(records) ? records.length : (records ? 1 : 0);
        document.getElementById('reportCountBadge').textContent = `${count} Records`;

        // Render appropriate view
        if (currentReportType === 'individual_student') {
            renderIndividualStudentReport(records, container);
        } else if (currentReportType === 'subject_class') {
            renderSubjectClassReport(records, container);
        } else if (currentReportType === 'attendance_shortage') {
            renderAttendanceShortageReport(records, container);
        } else if (currentReportType === 'assignment_completion') {
            renderAssignmentCompletionReport(records, container);
        } else if (currentReportType === 'assessment_results') {
            renderAssessmentResultsReport(records, container);
        } else if (currentReportType === 'followup_required') {
            renderFollowupRequiredReport(records, container);
        }

    } catch (e) {
        container.innerHTML = `<div class="alert alert-danger">${e.message}</div>`;
    }
}

// Render individual student dossier
function renderIndividualStudentReport(d, container) {
    if (!d || !d.student_profile) {
        container.innerHTML = `<div class="alert alert-warning">Student record not found.</div>`;
        return;
    }

    const stu = d.student_profile;
    container.innerHTML = `
        <div class="p-3 bg-light rounded-3 mb-4 border">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h4 class="fw-bold text-dark mb-1">${escapeHtml(stu.name)}</h4>
                    <span class="font-mono fw-semibold text-primary me-2">${escapeHtml(stu.register_number)}</span>
                    <span class="badge bg-white text-dark border me-1">${escapeHtml(stu.department_name)}</span>
                    <span class="badge bg-white text-dark border">Section ${escapeHtml(stu.section_name)}</span>
                </div>
                <div class="col-md-4 text-md-end mt-2 mt-md-0">
                    <span class="text-muted small d-block">Composite Academic Score</span>
                    <span class="display-6 fw-bold font-mono text-primary">${d.composite_score}%</span>
                    <span class="badge bg-primary text-white d-block mt-1">${escapeHtml(d.classification)}</span>
                </div>
            </div>
        </div>

        <h6 class="fw-bold text-dark mb-2">Subject-Wise Attendance Breakdown</h6>
        <div class="table-responsive mb-4">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Conducted</th>
                        <th>Attended</th>
                        <th>Absent</th>
                        <th>Attendance %</th>
                        <th>Eligibility Status</th>
                        <th class="text-end">Recovery Needed</th>
                    </tr>
                </thead>
                <tbody>
                    ${(d.subject_attendance || []).map(sa => `
                        <tr>
                            <td><strong>${escapeHtml(sa.subject_code)}</strong> - ${escapeHtml(sa.subject_name)}</td>
                            <td>${sa.conducted}</td>
                            <td>${sa.attended}</td>
                            <td>${sa.absent}</td>
                            <td><strong class="font-mono ${sa.percentage >= 75 ? 'text-success' : 'text-danger'}">${sa.percentage}%</strong></td>
                            <td><span class="badge ${sa.percentage >= 75 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${sa.status}</span></td>
                            <td class="text-end font-mono">${sa.shortage ? sa.periods_needed_to_pass + ' periods' : 'None'}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>

        <h6 class="fw-bold text-dark mb-2">CIE Continuous Internal Evaluation Marks</h6>
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>IT 1 (25)</th>
                        <th>IT 2 (25)</th>
                        <th>Assignment (10)</th>
                        <th>Attendance (10)</th>
                        <th>Model Exam (25)</th>
                        <th>Total CIE (100)</th>
                        <th class="text-end">Approval Status</th>
                    </tr>
                </thead>
                <tbody>
                    ${(d.internal_marks || []).map(im => `
                        <tr>
                            <td><strong>${escapeHtml(im.subject_code)}</strong> - ${escapeHtml(im.subject_name)}</td>
                            <td>${im.internal_test_1 !== null ? im.internal_test_1 : '&ndash;'}</td>
                            <td>${im.internal_test_2 !== null ? im.internal_test_2 : '&ndash;'}</td>
                            <td>${im.assignment_marks !== null ? im.assignment_marks : '&ndash;'}</td>
                            <td>${im.attendance_marks !== null ? im.attendance_marks : '&ndash;'}</td>
                            <td>${im.model_exam !== null ? im.model_exam : '&ndash;'}</td>
                            <td><strong class="font-mono text-primary">${im.total_marks !== null ? im.total_marks : '&ndash;'}</strong></td>
                            <td class="text-end"><span class="badge bg-light text-dark border">${im.status_label}</span></td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
}

// Render class report
function renderSubjectClassReport(records, container) {
    if (!records.length) {
        container.innerHTML = `<div class="text-center py-4 text-muted">No class records found for your authorized courses.</div>`;
        return;
    }

    container.innerHTML = `
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Course Subject</th>
                        <th>Department</th>
                        <th>Section</th>
                        <th>Enrolled Students</th>
                        <th>Average Score (%)</th>
                        <th>Highest Mark</th>
                        <th>Lowest Mark</th>
                        <th>Pass Rate %</th>
                        <th class="text-end">Conducted Sessions</th>
                    </tr>
                </thead>
                <tbody>
                    ${records.map(r => `
                        <tr>
                            <td><strong>${escapeHtml(r.subject_code)}</strong> &bull; ${escapeHtml(r.subject_name)}</td>
                            <td><span class="badge bg-light text-dark border">${escapeHtml(r.department_code)}</span></td>
                            <td>${escapeHtml(r.section_name)}</td>
                            <td class="font-mono">${r.enrolled_students}</td>
                            <td><strong class="font-mono text-primary">${r.average_marks}%</strong></td>
                            <td class="font-mono text-success">${r.highest_marks}</td>
                            <td class="font-mono text-danger">${r.lowest_marks}</td>
                            <td><span class="badge bg-success-subtle text-success font-mono">${r.pass_percentage}%</span></td>
                            <td class="text-end font-mono">${r.conducted_sessions}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
}

// Render attendance shortage report
function renderAttendanceShortageReport(records, container) {
    if (!records.length) {
        container.innerHTML = `<div class="text-center py-5 text-muted"><i class="bi bi-shield-check text-success fs-3 d-block mb-1"></i>All enrolled students in your classes currently meet the 75% attendance cutoff!</div>`;
        return;
    }

    container.innerHTML = `
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Register Number</th>
                        <th>Student Name</th>
                        <th>Department</th>
                        <th>Section</th>
                        <th>Conducted</th>
                        <th>Attended</th>
                        <th>Absent</th>
                        <th>Attendance %</th>
                        <th>Deficit %</th>
                        <th class="text-end">Periods to Recover</th>
                    </tr>
                </thead>
                <tbody>
                    ${records.map(r => `
                        <tr>
                            <td class="font-mono fw-semibold text-dark">${escapeHtml(r.register_number)}</td>
                            <td class="fw-bold text-dark">${escapeHtml(r.student_name)}</td>
                            <td><span class="badge bg-light text-dark border">${escapeHtml(r.department_code)}</span></td>
                            <td>${escapeHtml(r.section_name)}</td>
                            <td class="font-mono">${r.conducted}</td>
                            <td class="font-mono text-success">${r.attended}</td>
                            <td class="font-mono text-danger">${r.absent}</td>
                            <td><span class="badge bg-danger-subtle text-danger font-mono fs-6">${r.percentage}%</span></td>
                            <td class="text-danger fw-semibold">-${r.shortage_percentage}%</td>
                            <td class="text-end"><span class="badge bg-warning-subtle text-warning-emphasis font-mono fw-bold">${r.periods_needed_to_pass} period(s)</span></td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
}

// Render assignment progress report
function renderAssignmentCompletionReport(records, container) {
    if (!records.length) {
        container.innerHTML = `<div class="text-center py-4 text-muted">No assignments found for your courses.</div>`;
        return;
    }

    container.innerHTML = `
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Assignment Title</th>
                        <th>Course</th>
                        <th>Section</th>
                        <th>Deadline</th>
                        <th>Target Students</th>
                        <th>Submitted</th>
                        <th>Evaluated</th>
                        <th>Pending Evaluation</th>
                        <th class="text-end">Avg Score</th>
                    </tr>
                </thead>
                <tbody>
                    ${records.map(r => `
                        <tr>
                            <td><strong>${escapeHtml(r.assignment_title)}</strong></td>
                            <td><span class="badge bg-light text-dark border">${escapeHtml(r.subject_code)}</span></td>
                            <td>${escapeHtml(r.section_name)}</td>
                            <td class="font-mono text-muted small">${r.deadline ? r.deadline.substring(0, 10) : ''}</td>
                            <td class="font-mono">${r.target_students}</td>
                            <td><span class="badge bg-primary-subtle text-primary font-mono">${r.submitted_count}</span></td>
                            <td><span class="badge bg-success-subtle text-success font-mono">${r.evaluated_count || 0}</span></td>
                            <td><span class="badge bg-warning-subtle text-warning font-mono">${r.pending_eval_count || 0}</span></td>
                            <td class="text-end font-mono text-dark fw-bold">${parseFloat(r.avg_marks_scored || 0).toFixed(1)}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
}

// Render assessment mark sheet report
function renderAssessmentResultsReport(records, container) {
    if (!records.length) {
        container.innerHTML = `<div class="text-center py-4 text-muted">No CIE assessment records found for your courses.</div>`;
        return;
    }

    container.innerHTML = `
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Reg No</th>
                        <th>Student Name</th>
                        <th>Section</th>
                        <th>Subject</th>
                        <th>IT 1 (25)</th>
                        <th>IT 2 (25)</th>
                        <th>Assignment (10)</th>
                        <th>Attendance (10)</th>
                        <th>Model Exam (25)</th>
                        <th>Other (5)</th>
                        <th>Total CIE (100)</th>
                        <th class="text-end">Status</th>
                    </tr>
                </thead>
                <tbody>
                    ${records.map(r => `
                        <tr>
                            <td class="font-mono fw-semibold">${escapeHtml(r.register_number)}</td>
                            <td class="fw-bold text-dark">${escapeHtml(r.student_name)}</td>
                            <td>${escapeHtml(r.section_name)}</td>
                            <td><span class="badge bg-light text-dark border">${escapeHtml(r.subject_code)}</span></td>
                            <td class="font-mono">${r.internal_test_1 !== null ? r.internal_test_1 : '&ndash;'}</td>
                            <td class="font-mono">${r.internal_test_2 !== null ? r.internal_test_2 : '&ndash;'}</td>
                            <td class="font-mono">${r.assignment_marks !== null ? r.assignment_marks : '&ndash;'}</td>
                            <td class="font-mono">${r.attendance_marks !== null ? r.attendance_marks : '&ndash;'}</td>
                            <td class="font-mono">${r.model_exam !== null ? r.model_exam : '&ndash;'}</td>
                            <td class="font-mono">${r.other_marks !== null ? r.other_marks : '&ndash;'}</td>
                            <td><strong class="font-mono text-primary">${r.total_marks !== null ? r.total_marks : '&ndash;'}</strong></td>
                            <td class="text-end"><span class="badge ${r.is_approved && r.is_published ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning'} small">${r.is_approved && r.is_published ? 'Published' : 'Draft'}</span></td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    `;
}

// Render follow-up required report
function renderFollowupRequiredReport(records, container) {
    if (!records.length) {
        container.innerHTML = `<div class="text-center py-4 text-muted">No students currently flagged for follow-up in your courses.</div>`;
        return;
    }

    container.innerHTML = `
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Severity</th>
                        <th>Rule Trigger</th>
                        <th>Student &amp; Reg No</th>
                        <th>Course</th>
                        <th>Alert Finding</th>
                        <th>Recommended Action</th>
                        <th>Status</th>
                        <th class="text-end">Follow-Ups</th>
                    </tr>
                </thead>
                <tbody>
                    ${records.map(r => {
                        let bClass = 'bg-secondary';
                        if (r.severity === 'critical') bClass = 'bg-danger text-white';
                        else if (r.severity === 'high') bClass = 'bg-warning-subtle text-dark border border-warning';
                        else if (r.severity === 'medium') bClass = 'bg-info-subtle text-info';

                        return `
                            <tr>
                                <td><span class="badge ${bClass} font-mono text-uppercase">${r.severity}</span></td>
                                <td><strong class="font-mono small text-dark">${escapeHtml(r.rule_code)}</strong></td>
                                <td>
                                    <div class="fw-bold text-dark">${escapeHtml(r.student_name)}</div>
                                    <small class="font-mono text-muted">${escapeHtml(r.register_number)}</small>
                                </td>
                                <td><span class="badge bg-light text-dark border">${escapeHtml(r.subject_code || 'General')}</span></td>
                                <td style="max-width:280px;"><small class="text-secondary d-block">${escapeHtml(r.reason)}</small></td>
                                <td style="max-width:220px;"><small class="text-primary fw-medium d-block">${escapeHtml(r.recommended_action)}</small></td>
                                <td><span class="badge bg-light text-dark border small">${escapeHtml(r.alert_status)}</span></td>
                                <td class="text-end"><span class="badge bg-light text-secondary border font-mono">${r.followups_count} logged</span></td>
                            </tr>
                        `;
                    }).join('')}
                </tbody>
            </table>
        </div>
    `;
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
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
