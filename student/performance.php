<?php
/**
 * EduSync 2.0 – Student Academic Performance Dossier & Intelligence Center
 * Comprehensive multi-dimensional evaluation: Attendance, Continuous Internal Evaluation (CIE),
 * coursework assignments, transparent institutional calculation rules, and session history.
 */
$pageTitle = 'Academic Performance Dossier – Student Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2 d-print-none">
    <div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-subtle text-primary fw-bold text-uppercase px-2 py-1" style="letter-spacing:0.05em;">Academic Dossier</span>
            <h2 class="fw-bold mb-0 text-dark">Academic Performance Analytics</h2>
        </div>
        <p class="text-muted small mb-0">Transparent weighted academic evaluation combining Class Attendance (15%), CIE Internal Marks (55%), and Coursework (30%).</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-grid-1x2 me-1"></i>Student Dashboard
        </a>
        <button class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print Academic Dossier
        </button>
        <a href="<?= APP_BASE_PATH ?>/api/academic/export.php?type=individual_student" class="btn btn-primary btn-sm">
            <i class="bi bi-file-earmark-excel me-1"></i>Export CSV
        </a>
    </div>
</div>

<!-- Print-Only Official Header -->
<div class="d-none d-print-block mb-4 border-bottom pb-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h3 class="fw-bold text-dark mb-0">EduSync Institute of Advanced Technology</h3>
            <h5 class="text-secondary mb-1">Official Student Academic Performance Dossier</h5>
            <small class="text-muted" id="printStudentInfo">Student: <?= htmlspecialchars($user['profile']['name'] ?? '') ?> (<?= htmlspecialchars($user['profile']['register_number'] ?? '') ?>) &bull; <?= htmlspecialchars($user['profile']['department_name'] ?? '') ?></small>
        </div>
        <div class="text-end font-mono small">
            <div><strong>Generated:</strong> <?= date('d-M-Y h:i A') ?></div>
            <div><strong>Status:</strong> Official Confidential Record</div>
        </div>
    </div>
</div>

<!-- Performance Tier Classification Banner -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm" id="tier-banner" style="background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div id="tier-badge-icon" class="avatar-circle" style="width: 64px; height: 64px; font-size: 2rem; background: #4f46e5; color: #fff;">
                <i class="bi bi-award-fill"></i>
            </div>
            <div>
                <span class="text-uppercase small fw-bold text-muted" style="letter-spacing: 0.05em;">Overall Academic Standing</span>
                <h2 class="fw-bold text-dark mb-0" id="tier-title">Evaluating Performance...</h2>
                <small class="text-secondary" id="tier-desc">Calculating weighted score metrics across all enrolled courses...</small>
            </div>
        </div>

        <div class="text-center text-md-end">
            <span class="text-muted small d-block">Overall Composite Score</span>
            <span class="display-5 fw-bold text-primary font-mono" id="stat-overall-pct">--%</span>
            <small class="text-muted d-block font-mono" style="font-size:0.75rem;">15% Att + 55% CIE + 30% Asg</small>
        </div>
    </div>
</div>

<!-- 3 Pillar Metrics Cards -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small fw-bold text-uppercase">1. Class Attendance</span>
                <span class="badge bg-success-subtle text-success font-mono">Weight: 15%</span>
            </div>
            <div class="display-6 fw-bold text-success mb-2 font-mono" id="stat-attendance-val">--%</div>
            <div class="progress mb-2" style="height: 6px;">
                <div class="progress-bar bg-success" id="progress-att" style="width: 0%;"></div>
            </div>
            <small class="text-muted" id="stat-att-summary">Verified GPS Presence in lecture periods</small>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small fw-bold text-uppercase">2. Internal Marks (CIE)</span>
                <span class="badge bg-primary-subtle text-primary font-mono">Weight: 55%</span>
            </div>
            <div class="display-6 fw-bold text-primary mb-2 font-mono" id="stat-internal-val">--%</div>
            <div class="progress mb-2" style="height: 6px;">
                <div class="progress-bar bg-primary" id="progress-int" style="width: 0%;"></div>
            </div>
            <small class="text-muted">Approved tests, model exams, and modular quizzes</small>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted small fw-bold text-uppercase">3. Coursework Assignments</span>
                <span class="badge bg-warning-subtle text-warning font-mono">Weight: 30%</span>
            </div>
            <div class="display-6 fw-bold text-warning mb-2 font-mono" id="stat-assignment-val">--%</div>
            <div class="progress mb-2" style="height: 6px;">
                <div class="progress-bar bg-warning" id="progress-asg" style="width: 0%;"></div>
            </div>
            <small class="text-muted">Homework and project evaluations</small>
        </div>
    </div>
</div>

<!-- Charts Row: Radar Competency & CIE Comparison -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-5">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <h5 class="fw-bold text-dark mb-1">Academic Competency Radar</h5>
            <small class="text-muted mb-3 d-block">Comparative balance across the three academic dimensions</small>
            <div style="position: relative; height: 280px;">
                <canvas id="competencyRadarChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <h5 class="fw-bold text-dark mb-1">Subject-Wise CIE Marks Comparison</h5>
            <small class="text-muted mb-3 d-block">Continuous Internal Evaluation scores by enrolled course</small>
            <div style="position: relative; height: 280px;">
                <canvas id="subjectBarChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Section 1: Detailed Continuous Internal Evaluation (CIE) Mark Sheet -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-award-fill text-indigo"></i> Continuous Internal Evaluation (CIE) Mark Sheet
            </h5>
            <small class="text-muted">Section 5 Compliance: Unapproved or unpublished marks are excluded from official totals</small>
        </div>
        <span class="badge bg-light text-secondary border font-mono">Academic Year 2026-27</span>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Subject Code &amp; Name</th>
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
            <tbody id="studentMarksTableBody">
                <tr><td colspan="9" class="text-center py-4 text-muted">Loading marks data...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 2: Subject-Wise Attendance Standing Table -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-calendar-check text-primary"></i> Course-Wise Attendance Compliance
            </h5>
            <small class="text-muted">Calculated using institutional attendance policy &bull; Cutoff: 75% for Exam Hall Ticket Eligibility</small>
        </div>
        <span class="badge bg-primary text-white font-mono">Policy: 75% Cutoff</span>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Course Code &amp; Name</th>
                    <th>Faculty In-Charge</th>
                    <th>Conducted</th>
                    <th>Attended</th>
                    <th>Late</th>
                    <th>Excused</th>
                    <th>Absent</th>
                    <th>Attendance %</th>
                    <th>Eligibility</th>
                    <th class="text-end">Recovery Target</th>
                </tr>
            </thead>
            <tbody id="studentAttendanceTableBody">
                <tr><td colspan="10" class="text-center py-4 text-muted">Loading attendance data...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 3: Recent Session Check-In Logs (Attendance History) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-clock-history text-secondary"></i> Recent Session Attendance History
            </h5>
            <small class="text-muted">Verified session check-ins with timestamps and GPS validation</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Subject Code &amp; Name</th>
                    <th>Method</th>
                    <th>Status</th>
                    <th>Verification</th>
                    <th class="text-end">Recorded At</th>
                </tr>
            </thead>
            <tbody id="studentHistoryTableBody">
                <tr><td colspan="6" class="text-center py-3 text-muted">Loading attendance history...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 4: Institutional Transparency & Calculation Rules Disclosure (Requirement 5) -->
<div class="card card-custom p-4 bg-light border-0 shadow-sm">
    <div class="d-flex align-items-start gap-3">
        <i class="bi bi-shield-lock-fill text-primary fs-3 mt-1"></i>
        <div class="small text-secondary">
            <strong class="text-dark d-block mb-1 fs-6">Institutional Academic Calculation Standard &amp; Transparency Disclosure</strong>
            This academic report adheres to official institutional evaluation standards:
            <ul class="mb-1 mt-1 ps-3">
                <li><strong>Composite Score Formula:</strong> <code>Score = (Attendance × 0.15) + (Internal Marks × 0.55) + (Coursework Assignments × 0.30)</code>.</li>
                <li><strong>Attendance Calculation:</strong> <code>(Present + Late) / (Total Conducted - Excused) × 100</code>. Scheduled periods where attendance was not conducted are never counted as student absences.</li>
                <li><strong>Continuous Evaluation:</strong> Unpublished or unapproved test scores are strictly excluded from cumulative ranking.</li>
                <li><strong>Classification Tiers:</strong> Distinction (&ge; 85%), First Class (70% &ndash; 84%), Second Class (50% &ndash; 69%), and Needs Improvement (&lt; 50%).</li>
            </ul>
        </div>
    </div>
</div>

<script>
let chartRadar = null;
let chartBar = null;

document.addEventListener('DOMContentLoaded', loadDossierData);

async function loadDossierData() {
    try {
        const res = await EduSync.api('/api/academic/dashboard.php');
        if (!res.success || !res.data) {
            EduSync.toast(res.message || 'Error loading dossier', 'danger');
            return;
        }

        const d = res.data;
        const attSum = d.attendance_summary || {};
        const intSum = d.internal_summary || {};
        const asgSum = d.assignment_summary || {};

        // Numbers
        document.getElementById('stat-overall-pct').textContent = (d.composite_score ?? 0) + '%';
        document.getElementById('stat-attendance-val').textContent = (attSum.overall_percentage ?? 0) + '%';
        document.getElementById('stat-internal-val').textContent = (intSum.overall_percentage ?? 0) + '%';
        document.getElementById('stat-assignment-val').textContent = (asgSum.overall_percentage ?? 0) + '%';

        document.getElementById('progress-att').style.width = (attSum.overall_percentage ?? 0) + '%';
        document.getElementById('progress-int').style.width = (intSum.overall_percentage ?? 0) + '%';
        document.getElementById('progress-asg').style.width = (asgSum.overall_percentage ?? 0) + '%';

        // Classification
        const tierTitle = document.getElementById('tier-title');
        const tierDesc = document.getElementById('tier-desc');
        const tierIcon = document.getElementById('tier-badge-icon');
        tierTitle.textContent = d.classification || 'Good Standing';

        if (d.composite_score >= 85) {
            tierTitle.className = 'fw-bold text-success mb-0';
            tierDesc.textContent = 'Outstanding achievement across all coursework, continuous tests, and class engagement!';
            tierIcon.style.background = '#10b981';
        } else if (d.composite_score >= 70) {
            tierTitle.className = 'fw-bold text-primary mb-0';
            tierDesc.textContent = 'Consistent academic delivery with solid grades and reliable class participation.';
            tierIcon.style.background = '#4f46e5';
        } else if (d.composite_score >= 50) {
            tierTitle.className = 'fw-bold text-warning mb-0';
            tierDesc.textContent = 'Satisfactory standing. Focus on revision subjects and upcoming internal tests to raise your tier.';
            tierIcon.style.background = '#f59e0b';
        } else {
            tierTitle.className = 'fw-bold text-danger mb-0';
            tierDesc.textContent = 'Academic intervention recommended. Meet with faculty mentors regarding attendance and test corrections.';
            tierIcon.style.background = '#ef4444';
        }

        // 1. Radar Chart
        renderRadarChart(attSum.overall_percentage || 0, intSum.overall_percentage || 0, asgSum.overall_percentage || 0);

        // 2. Bar Chart
        renderSubjectBarChart(d.internal_marks || []);

        // 3. Mark Sheet Table
        renderMarksTable(d.internal_marks || []);

        // 4. Attendance Table
        renderAttendanceTable(d.subject_attendance || []);

        // 5. History Table
        renderHistoryTable(d.attendance_history || []);

    } catch (e) {
        console.error('Dossier Load Error:', e);
    }
}

// 1. Radar Chart
function renderRadarChart(att, cie, asg) {
    const ctx = document.getElementById('competencyRadarChart');
    if (!ctx) return;
    if (chartRadar) chartRadar.destroy();

    chartRadar = new Chart(ctx, {
        type: 'radar',
        data: {
            labels: ['Attendance (15%)', 'Internal CIE (55%)', 'Assignments (30%)'],
            datasets: [
                {
                    label: 'My Score (%)',
                    data: [att, cie, asg],
                    fill: true,
                    backgroundColor: 'rgba(79, 70, 229, 0.2)',
                    borderColor: '#4f46e5',
                    pointBackgroundColor: '#4f46e5'
                },
                {
                    label: 'Institution Benchmark (%)',
                    data: [85, 75, 80],
                    fill: false,
                    borderColor: '#94a3b8',
                    borderDash: [5, 5],
                    pointRadius: 0
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                r: { suggestedMin: 0, suggestedMax: 100, ticks: { stepSize: 20 } }
            }
        }
    });
}

// 2. Subject Bar Chart
function renderSubjectBarChart(marks) {
    const ctx = document.getElementById('subjectBarChart');
    if (!ctx) return;
    if (chartBar) chartBar.destroy();

    const labels = marks.map(m => m.subject_code);
    const totals = marks.map(m => m.total_marks !== null ? parseFloat(m.total_marks) : 0);

    chartBar = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels.length ? labels : ['No Marks Data'],
            datasets: [{
                label: 'CIE Total Marks (Out of 100)',
                data: totals.length ? totals : [0],
                backgroundColor: totals.map(t => t >= 75 ? '#10b981' : (t >= 50 ? '#6366f1' : '#ef4444')),
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, max: 100, grid: { color: '#f1f5f9' }, title: { display: true, text: 'Marks Scored' } },
                x: { grid: { display: false } }
            }
        }
    });
}

// 3. Render Mark Sheet Table
function renderMarksTable(marks) {
    const tbody = document.getElementById('studentMarksTableBody');
    if (!marks.length) {
        tbody.innerHTML = `<tr><td colspan="9" class="text-center py-3 text-muted">No CIE marks records found.</td></tr>`;
        return;
    }

    tbody.innerHTML = marks.map(m => {
        const isEval = (m.total_marks !== null);
        return `
            <tr>
                <td>
                    <strong class="text-dark d-block">${escapeHtml(m.subject_code)}</strong>
                    <small class="text-muted">${escapeHtml(m.subject_name)}</small>
                </td>
                <td><span class="font-mono">${m.internal_test_1 !== null ? m.internal_test_1 : '&ndash;'}</span></td>
                <td><span class="font-mono">${m.internal_test_2 !== null ? m.internal_test_2 : '&ndash;'}</span></td>
                <td><span class="font-mono">${m.assignment_marks !== null ? m.assignment_marks : '&ndash;'}</span></td>
                <td><span class="font-mono">${m.attendance_marks !== null ? m.attendance_marks : '&ndash;'}</span></td>
                <td><span class="font-mono">${m.model_exam !== null ? m.model_exam : '&ndash;'}</span></td>
                <td><span class="font-mono">${m.other_marks !== null ? m.other_marks : '&ndash;'}</span></td>
                <td>
                    <span class="badge ${isEval ? 'bg-primary' : 'bg-secondary'} font-mono fs-6">
                        ${isEval ? m.total_marks : 'Incomplete'}
                    </span>
                </td>
                <td class="text-end">
                    <span class="badge ${isEval ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning'} small">
                        ${escapeHtml(m.status_label)}
                    </span>
                </td>
            </tr>
        `;
    }).join('');
}

// 4. Render Attendance Table
function renderAttendanceTable(subjects) {
    const tbody = document.getElementById('studentAttendanceTableBody');
    if (!subjects.length) {
        tbody.innerHTML = `<tr><td colspan="10" class="text-center py-3 text-muted">No attendance data found.</td></tr>`;
        return;
    }

    tbody.innerHTML = subjects.map(s => {
        let badgeClass = s.percentage >= 75 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger';
        let targetText = s.shortage ? `<span class="badge bg-danger-subtle text-danger font-mono">${s.periods_needed_to_pass} period(s)</span>` : '<span class="text-success small"><i class="bi bi-check2"></i> Met</span>';

        return `
            <tr>
                <td>
                    <strong class="text-dark d-block">${escapeHtml(s.subject_code)}</strong>
                    <small class="text-muted">${escapeHtml(s.subject_name)}</small>
                </td>
                <td><small class="text-secondary">${escapeHtml(s.faculty_name)}</small></td>
                <td><span class="font-mono">${s.conducted}</span></td>
                <td><span class="font-mono text-success">${s.attended}</span></td>
                <td><span class="font-mono text-warning">${s.late}</span></td>
                <td><span class="font-mono text-muted">${s.excused}</span></td>
                <td><span class="font-mono text-danger">${s.absent}</span></td>
                <td><strong class="font-mono ${s.percentage >= 75 ? 'text-success' : 'text-danger'}">${s.percentage}%</strong></td>
                <td><span class="badge ${badgeClass}">${escapeHtml(s.status)}</span></td>
                <td class="text-end">${targetText}</td>
            </tr>
        `;
    }).join('');
}

// 5. Render History Table
function renderHistoryTable(history) {
    const tbody = document.getElementById('studentHistoryTableBody');
    if (!history.length) {
        tbody.innerHTML = `<tr><td colspan="6" class="text-center py-3 text-muted">No session logs found.</td></tr>`;
        return;
    }

    tbody.innerHTML = history.map(h => {
        const st = h.attendance_status || h.legacy_status || 'Absent';
        let badgeClass = 'bg-danger-subtle text-danger';
        if (st === 'Present') badgeClass = 'bg-success-subtle text-success';
        else if (st === 'Late') badgeClass = 'bg-warning-subtle text-warning';
        else if (st === 'Excused') badgeClass = 'bg-info-subtle text-info';

        return `
            <tr>
                <td>
                    <span class="font-mono text-dark fw-semibold">${h.session_date}</span>
                    <small class="text-muted d-block font-mono">${h.start_time ? h.start_time.substring(0, 5) : ''}</small>
                </td>
                <td>
                    <span class="fw-semibold text-dark">${escapeHtml(h.subject_code)}</span>
                    <small class="text-muted d-block">${escapeHtml(h.subject_name)}</small>
                </td>
                <td><span class="badge bg-light text-dark font-mono border">${h.attendance_method || 'GPS'}</span></td>
                <td><span class="badge ${badgeClass}">${st}</span></td>
                <td>
                    <small class="text-muted font-mono">
                        ${h.calculated_distance ? h.calculated_distance + 'm within ' + h.allowed_radius + 'm' : 'Standard Log'}
                    </small>
                </td>
                <td class="text-end">
                    <small class="text-muted font-mono">${h.marked_at ? h.marked_at.substring(11, 19) : '&ndash;'}</small>
                </td>
            </tr>
        `;
    }).join('');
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
