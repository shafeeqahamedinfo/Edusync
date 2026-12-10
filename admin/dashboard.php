<?php
/**
 * EduSync 2.0 – Admin Dashboard: Institution-Wide Academic Intelligence & Telemetry
 * Real-time monitoring across timetable periods, attendance, assignments, CIE assessments,
 * early warning rules engine, department benchmarks, and academic follow-ups.
 */
$pageTitle = 'Academic Intelligence Center – Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

require_once __DIR__ . '/../services/ClassroomBookingService.php';
require_once __DIR__ . '/../services/AcademicIntelligenceService.php';

$pendingBookingsCount = ClassroomBookingService::getPendingCount();

// Fetch filter options from actual MySQL records
$db = getDBConnection();
$departments = $db->query("SELECT id, name, code FROM departments WHERE status='active' ORDER BY code ASC")->fetchAll();
$classes     = $db->query("SELECT id, name, code FROM classes ORDER BY name ASC")->fetchAll();
$sections    = $db->query("SELECT id, name, department_id FROM sections ORDER BY name ASC")->fetchAll();
$subjects    = $db->query("SELECT id, subject_code, subject_name FROM subjects WHERE status='active' ORDER BY subject_code ASC")->fetchAll();
$settings    = AcademicIntelligenceService::getAcademicSettings();
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-subtle text-primary fw-bold text-uppercase px-2 py-1" style="letter-spacing: 0.05em;">EduSync 2.0</span>
            <h2 class="fw-bold mb-0 text-dark">Academic Intelligence Center</h2>
        </div>
        <p class="text-muted mb-0 small">Institution-wide performance telemetry, predictive early warning alerts, and continuous evaluation monitoring.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/admin/academic-reports.php" class="btn btn-primary btn-sm shadow-sm">
            <i class="bi bi-file-earmark-bar-graph me-1"></i>Academic Reports
        </a>
        <a href="<?= APP_BASE_PATH ?>/admin/mentors.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-person-heart me-1"></i>Mentor Management
        </a>
        <a href="<?= APP_BASE_PATH ?>/admin/bookings.php" class="btn btn-outline-info btn-sm">
            <i class="bi bi-building-gear me-1"></i>Classroom Bookings
        </a>
        <button class="btn btn-outline-secondary btn-sm" onclick="openRulesConfigModal()">
            <i class="bi bi-sliders me-1"></i>Warning Rules
        </button>
        <button class="btn btn-light border btn-sm" onclick="loadAcademicDashboard()" title="Refresh Telemetry">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
</div>

<!-- HOD Classroom Booking & Authority Card -->
<div class="card card-custom p-3 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #f0f9ff 0%, #ffffff 100%); border-left: 4px solid #0284c7 !important;">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-info-subtle text-info rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                <i class="bi bi-building-gear fs-5"></i>
            </div>
            <div>
                <h6 class="fw-bold mb-0 text-dark">Smart Classroom Booking &amp; Approval Authority (HOD)</h6>
                <div class="small text-muted">Designate one approval staff member, manage maintenance blocks, and monitor all classroom bookings.</div>
            </div>
        </div>
        <a href="<?= APP_BASE_PATH ?>/admin/bookings.php" class="btn btn-info text-white btn-sm px-3">Open Booking Authority &rarr;</a>
    </div>
</div>

<!-- HOD Mentor Management Quick Card -->
<div class="card card-custom p-3 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #eef2ff 0%, #ffffff 100%); border-left: 4px solid #4f46e5 !important;">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-primary-subtle text-primary rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                <i class="bi bi-diagram-3-fill fs-5"></i>
            </div>
            <div>
                <h6 class="fw-bold mb-0 text-dark">Mentor Management &amp; Monitoring (HOD)</h6>
                <div class="small text-muted">Assign or reassign mentors (5–20 capacity), run balanced automatic assignment, and monitor department mentoring activity.</div>
            </div>
        </div>
        <a href="<?= APP_BASE_PATH ?>/admin/mentors.php" class="btn btn-primary btn-sm px-3">Open Mentor Management &rarr;</a>
    </div>
</div>

<!-- Filter Bar: Academic Year, Semester, Department, Class, Section, Subject, Date Range (Requirement 1) -->
<div class="card card-custom p-3 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="small fw-bold text-dark text-uppercase d-flex align-items-center gap-2" style="letter-spacing:0.05em;">
            <i class="bi bi-funnel-fill text-primary"></i> Academic Multi-Filter Bar
        </span>
        <button class="btn btn-sm btn-link text-decoration-none text-muted p-0" onclick="resetAcademicFilters()">
            <i class="bi bi-arrow-counterclockwise me-1"></i>Reset All
        </button>
    </div>
    <form id="academicFilterForm" onsubmit="event.preventDefault(); loadAcademicDashboard();">
        <div class="row g-2">
            <!-- Academic Year -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Academic Year</label>
                <select class="form-select form-select-sm" id="filterYear">
                    <option value="2026-2027" selected>2026-2027</option>
                    <option value="2025-2026">2025-2026</option>
                </select>
            </div>
            <!-- Semester -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Semester</label>
                <select class="form-select form-select-sm" id="filterSemester">
                    <option value="">All Semesters</option>
                    <option value="1">Semester 1</option>
                    <option value="3">Semester 3</option>
                    <option value="5" selected>Semester 5 (Current)</option>
                    <option value="7">Semester 7</option>
                </select>
            </div>
            <!-- Department -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Department</label>
                <select class="form-select form-select-sm" id="filterDept">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['code']) ?> - <?= htmlspecialchars($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Class -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Degree Class</label>
                <select class="form-select form-select-sm" id="filterClass">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['code']) ?> - <?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Section -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Section</label>
                <select class="form-select form-select-sm" id="filterSection">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?= $sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Subject -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Course Subject</label>
                <select class="form-select form-select-sm" id="filterSubject">
                    <option value="">All Subjects</option>
                    <?php foreach ($subjects as $sb): ?>
                        <option value="<?= $sb['id'] ?>"><?= htmlspecialchars($sb['subject_code']) ?> - <?= htmlspecialchars($sb['subject_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Date From -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Date From</label>
                <input type="date" class="form-control form-control-sm font-mono" id="filterDateFrom">
            </div>
            <!-- Date To -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small text-muted mb-1">Date To</label>
                <input type="date" class="form-control form-control-sm font-mono" id="filterDateTo">
            </div>
            <div class="col-12 col-md-6 col-lg-8 d-flex align-items-end justify-content-end gap-2">
                <button type="submit" class="btn btn-primary btn-sm px-4">
                    <i class="bi bi-filter me-1"></i>Apply Filter Parameters
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Section 1: Institutional Core Overview Counters (Requirement 1) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Total Students</span>
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-people-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-students">--</div>
            <small class="text-success"><i class="bi bi-check2-circle me-1"></i>Active Enrollment</small>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="stat-card stat-info">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Faculty Staff</span>
                <div class="stat-icon bg-info-subtle text-info"><i class="bi bi-person-video3"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-faculty">--</div>
            <small class="text-muted">Teaching Faculty</small>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="stat-card stat-accent">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Total Classes</span>
                <div class="stat-icon bg-purple-subtle text-indigo"><i class="bi bi-mortarboard-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-classes">--</div>
            <small class="text-muted">Degree Programmes</small>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="stat-card stat-success">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Course Subjects</span>
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-journal-bookmark-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-subjects">--</div>
            <small class="text-muted">Active Curriculum</small>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="stat-card stat-warning">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Departments</span>
                <div class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-diagram-3-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-departments">--</div>
            <small class="text-muted">Academic Wings</small>
        </div>
    </div>
</div>

<!-- Section 2: Real-Time Period Attendance Telemetry Today (Requirement 1) -->
<div class="card card-custom p-3 p-md-4 mb-4 border-0 shadow-sm" style="background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%);">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-speedometer2 text-primary"></i> Today's Scheduled Periods &amp; Attendance Telemetry
            </h5>
            <small class="text-muted">Synchronized with published timetable schedules and period verification logs</small>
        </div>
        <div class="d-flex align-items-center gap-2 mt-2 mt-sm-0">
            <span class="badge bg-light text-secondary border font-mono">
                <i class="bi bi-calendar-event me-1"></i><?= date('D, d M Y') ?>
            </span>
            <span class="badge bg-primary text-white font-mono" id="policyBadge">Policy: 75% Cutoff</span>
        </div>
    </div>

    <div class="row g-3">
        <!-- 1. Total Scheduled Periods Today -->
        <div class="col-6 col-md-4 col-lg">
            <div class="p-3 rounded-3 bg-light border h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="text-muted small fw-semibold text-uppercase">Scheduled Periods</span>
                    <i class="bi bi-calendar3 text-primary fs-5"></i>
                </div>
                <div class="h3 fw-bold font-mono text-dark mt-2 mb-1" id="stat-att-scheduled">--</div>
                <small class="text-muted d-block">Published for today</small>
            </div>
        </div>

        <!-- 2. Attendance Sessions Completed -->
        <div class="col-6 col-md-4 col-lg">
            <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="text-success small fw-semibold text-uppercase">Sessions Completed</span>
                    <i class="bi bi-check2-circle text-success fs-5"></i>
                </div>
                <div class="h3 fw-bold font-mono text-success mt-2 mb-1" id="stat-att-completed">--</div>
                <small class="text-success text-opacity-75 d-block">Verified &amp; finalized</small>
            </div>
        </div>

        <!-- 3. Attendance Sessions Not Taken -->
        <div class="col-6 col-md-4 col-lg">
            <div class="p-3 rounded-3 bg-warning-subtle border border-warning-subtle h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="text-warning small fw-semibold text-uppercase">Sessions Not Taken</span>
                    <i class="bi bi-exclamation-triangle-fill text-warning fs-5"></i>
                </div>
                <div class="h3 fw-bold font-mono text-warning mt-2 mb-1" id="stat-att-nottaken">--</div>
                <small class="text-warning text-opacity-75 d-block">Period passed without attendance</small>
            </div>
        </div>

        <!-- 4. Overall Attendance Percentage -->
        <div class="col-6 col-md-4 col-lg">
            <div class="p-3 rounded-3 bg-info-subtle border border-info-subtle h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="text-info small fw-semibold text-uppercase">Overall Attendance %</span>
                    <i class="bi bi-percent text-info fs-5"></i>
                </div>
                <div class="h3 fw-bold font-mono text-info mt-2 mb-1" id="stat-att-overall">--%</div>
                <small class="text-info text-opacity-75 d-block">Formula: (Pres+Late)/(Tot-Exc)</small>
            </div>
        </div>

        <!-- 5. Students Requiring Academic Attention -->
        <div class="col-6 col-md-4 col-lg">
            <div class="p-3 rounded-3 bg-danger-subtle border border-danger-subtle h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="text-danger small fw-semibold text-uppercase">At-Risk Alerts</span>
                    <i class="bi bi-shield-exclamation text-danger fs-5"></i>
                </div>
                <div class="h3 fw-bold font-mono text-danger mt-2 mb-1" id="stat-active-alerts">--</div>
                <small class="text-danger text-opacity-75 d-block">Active early warnings</small>
            </div>
        </div>
    </div>
</div>

<!-- Section 3: Learning & Assessment Summaries (Assignments & CIE Assessments) -->
<div class="row g-4 mb-4">
    <!-- Assignment Submissions & Pending Evaluation -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-text text-primary"></i> Assignment &amp; Coursework Analytics
                    </h5>
                    <small class="text-muted">Submission compliance and pending faculty evaluation metrics</small>
                </div>
                <a href="<?= APP_BASE_PATH ?>/admin/assignments.php" class="btn btn-outline-primary btn-sm">Assignments Hub</a>
            </div>

            <div class="row g-3 text-center my-auto">
                <div class="col-4">
                    <div class="p-3 bg-light rounded-3">
                        <small class="text-muted d-block text-uppercase small">Total Active</small>
                        <span class="h3 fw-bold font-mono text-dark" id="stat-asg-total">--</span>
                        <small class="text-muted d-block">Tasks created</small>
                    </div>
                </div>
                <div class="col-4">
                    <div class="p-3 bg-success-subtle rounded-3">
                        <small class="text-success d-block text-uppercase small">Evaluated</small>
                        <span class="h3 fw-bold font-mono text-success" id="stat-asg-graded">--</span>
                        <small class="text-success text-opacity-75 d-block">Marks graded</small>
                    </div>
                </div>
                <div class="col-4">
                    <div class="p-3 bg-warning-subtle rounded-3">
                        <small class="text-warning d-block text-uppercase small">Pending Evaluation</small>
                        <span class="h3 fw-bold font-mono text-warning" id="stat-asg-pending">--</span>
                        <small class="text-warning text-opacity-75 d-block">Awaiting grading</small>
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-top">
                <div class="d-flex justify-content-between align-items-center mb-1 small">
                    <span class="text-muted">Faculty Evaluation Completion Rate:</span>
                    <strong class="font-mono text-dark" id="stat-asg-eval-rate">--%</strong>
                </div>
                <div class="progress" style="height: 8px;">
                    <div class="progress-bar bg-success" id="progress-asg-eval" style="width: 0%;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Examination & Internal Assessment Summaries -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-award-fill text-indigo"></i> Examination &amp; Internal Assessment Summaries
                    </h5>
                    <small class="text-muted">Continuous Internal Evaluation (CIE) distribution across courses</small>
                </div>
                <a href="<?= APP_BASE_PATH ?>/admin/marks.php" class="btn btn-outline-primary btn-sm">Internal Marks</a>
            </div>

            <div class="row g-3 text-center my-auto">
                <div class="col-6">
                    <div class="p-3 bg-light rounded-3">
                        <small class="text-muted d-block text-uppercase small">Institutional CIE Avg</small>
                        <span class="h3 fw-bold font-mono text-primary" id="stat-cie-avg">--%</span>
                        <small class="text-muted d-block">Continuous evaluation</small>
                    </div>
                </div>
                <div class="col-6">
                    <div class="p-3 bg-success-subtle rounded-3">
                        <small class="text-success d-block text-uppercase small">Pass Rate Benchmark</small>
                        <span class="h3 fw-bold font-mono text-success" id="stat-cie-pass">--%</span>
                        <small class="text-success text-opacity-75 d-block">&ge; 40% Pass Cutoff</small>
                    </div>
                </div>
            </div>

            <!-- Grade Tier Distribution -->
            <div class="mt-4 pt-2">
                <small class="text-uppercase fw-bold text-muted d-block mb-2 font-mono" style="font-size:0.75rem;">Grade Classification Distribution:</small>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="badge bg-success-subtle text-success border border-success-subtle py-2 px-3">
                        Distinction (&ge;75%): <strong class="font-mono ms-1" id="tier-distinction">0</strong>
                    </span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle py-2 px-3">
                        First Class (60-74%): <strong class="font-mono ms-1" id="tier-first">0</strong>
                    </span>
                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle py-2 px-3">
                        Second Class (50-59%): <strong class="font-mono ms-1" id="tier-second">0</strong>
                    </span>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-2 px-3">
                        At-Risk (&lt;50%): <strong class="font-mono ms-1" id="tier-atrisk">0</strong>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Section 4: Visualizations (Department Comparison, Semester Comparison, Class & Subject Attendance) -->
<div class="row g-4 mb-4">
    <!-- Chart 1: Department Comparison Chart (Requirement 1) -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Department Academic Comparison</h5>
                    <small class="text-muted">Inter-departmental average CIE scores and active students</small>
                </div>
                <span class="badge bg-light text-secondary border">Departments</span>
            </div>
            <div style="height: 280px; position: relative;">
                <canvas id="deptComparisonChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 2: Semester Comparison Chart (Requirement 1) -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Semester Performance Trends</h5>
                    <small class="text-muted">Progression across odd/even academic semesters</small>
                </div>
                <span class="badge bg-light text-secondary border">Semesters</span>
            </div>
            <div style="height: 280px; position: relative;">
                <canvas id="semesterComparisonChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 3: Overall Attendance by Class & Section -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Overall Attendance by Class &amp; Section</h5>
                    <small class="text-muted">Degree programme compliance vs 75% institutional threshold</small>
                </div>
                <span class="badge bg-light text-secondary border">Class Breakdown</span>
            </div>
            <div style="height: 280px; position: relative;">
                <canvas id="classSectionChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 4: Subject-Wise Attendance & Marks Distribution -->
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 shadow-sm border-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Subject-Wise Attendance Comparison</h5>
                    <small class="text-muted">Course lecture compliance across active curriculum</small>
                </div>
                <span class="badge bg-light text-secondary border">Courses</span>
            </div>
            <div style="height: 280px; position: relative;">
                <canvas id="subjectComparisonChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Section 5: Students Requiring Academic Attention (Early Warning System) (Requirement 1 & 4) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-danger-subtle text-danger fw-bold text-uppercase px-2 py-1">Academic Early Warning</span>
                <h5 class="fw-bold text-dark mb-0">Students Requiring Academic Attention</h5>
            </div>
            <small class="text-muted">
                Transparent rule-based alerts: Attendance shortages, repeated absences, missing coursework, and declining marks.
                <span class="text-primary fw-semibold">Rule-based alerts (ML ready)</span>.
            </small>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-danger" onclick="triggerReEvaluate()">
                <i class="bi bi-radar me-1"></i>Re-Scan Early Warning Rules
            </button>
            <a href="<?= APP_BASE_PATH ?>/admin/academic-reports.php?type=followup_required" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-box-arrow-up-right me-1"></i>All Alerts Dossier
            </a>
        </div>
    </div>

    <!-- Alert Safeguard Notice -->
    <div class="alert alert-light border small text-secondary py-2 px-3 mb-3 d-flex align-items-center gap-2">
        <i class="bi bi-info-circle-fill text-primary"></i>
        <span><strong>Ethical Academic Policy:</strong> Early warning alerts are diagnostic support signals intended for advising, tutoring, and remedial actions. Students are never automatically penalized or failed based solely on an alert.</span>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student &amp; Reg No</th>
                    <th>Dept &amp; Section</th>
                    <th>Course Subject</th>
                    <th>Alert Rule &amp; Severity</th>
                    <th>Diagnostic Reason / Finding</th>
                    <th>Recommended Support Action</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody id="attentionStudentsBody">
                <tr><td colspan="8" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Evaluating early warning telemetry...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Record Follow-Up & Update Alert Status -->
<div class="modal fade" id="followupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark" id="followupModalTitle">
                    <i class="bi bi-person-check text-primary me-1"></i>Record Academic Follow-Up Note
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="modalAlertId" value="">
                <input type="hidden" id="modalStudentId" value="">

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Target Student</label>
                    <div class="p-2 bg-light rounded border text-dark fw-semibold" id="modalStudentInfo">Student Name (REG)</div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Alert Rule Triggered</label>
                    <div class="p-2 bg-light rounded border text-secondary small" id="modalAlertReason">Reason text</div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted mb-1">Support Action Type</label>
                        <select class="form-select form-select-sm" id="modalActionType">
                            <option value="counseling">1-on-1 Mentoring / Counseling</option>
                            <option value="remedial_class">Remedial Class Scheduled</option>
                            <option value="parent_contact">Parent / Guardian Contact</option>
                            <option value="assignment_extension">Approved Makeup Window</option>
                            <option value="peer_tutoring">Peer Tutoring Assigned</option>
                            <option value="attendance_waiver_review">Medical Documentation Review</option>
                            <option value="note">General Academic Note</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted mb-1">Update Alert Status</label>
                        <select class="form-select form-select-sm" id="modalNewStatus">
                            <option value="Reviewed">Mark as Reviewed</option>
                            <option value="Follow-up Required" selected>Follow-up Required</option>
                            <option value="Resolved">Mark as Resolved</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Support Action Taken / Specific Plan</label>
                    <input type="text" class="form-control form-control-sm" id="modalSupportAction" placeholder="e.g. Conducted 30-min counseling on SQL normalization.">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted mb-1">Detailed Counseling Notes &amp; Observations *</label>
                    <textarea class="form-control form-control-sm" id="modalNotes" rows="3" placeholder="Record student's response, extenuating reasons, and agreed action items..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary px-3" onclick="submitFollowup()">
                    <i class="bi bi-save me-1"></i>Save Follow-Up &amp; Update Status
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Configurable Early Warning Rules Manager (Requirement 4) -->
<div class="modal fade" id="rulesConfigModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark">
                    <i class="bi bi-sliders text-primary me-1"></i>Configure Academic Early Warning Rules
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">
                    Configure institutional thresholds for automated early warning triggers. All rules operate on deterministic database records.
                </p>
                <div class="table-responsive">
                    <table class="table-custom mb-0">
                        <thead>
                            <tr>
                                <th>Rule Code &amp; Name</th>
                                <th>Category</th>
                                <th>Threshold Value</th>
                                <th>Condition</th>
                                <th>Severity</th>
                                <th>Active</th>
                                <th class="text-end">Save</th>
                            </tr>
                        </thead>
                        <tbody id="rulesTableBody">
                            <tr><td colspan="7" class="text-center py-3 text-muted">Loading rules...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
let chartDeptComp = null;
let chartSemComp = null;
let chartClassSec = null;
let chartSubjComp = null;
let followupModalInstance = null;
let rulesModalInstance = null;

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    followupModalInstance = new bootstrap.Modal(document.getElementById('followupModal'));
    rulesModalInstance = new bootstrap.Modal(document.getElementById('rulesConfigModal'));
    loadAcademicDashboard();
});

// Reset Filter Inputs
function resetAcademicFilters() {
    document.getElementById('filterYear').value = '2026-2027';
    document.getElementById('filterSemester').value = '';
    document.getElementById('filterDept').value = '';
    document.getElementById('filterClass').value = '';
    document.getElementById('filterSection').value = '';
    document.getElementById('filterSubject').value = '';
    document.getElementById('filterDateFrom').value = '';
    document.getElementById('filterDateTo').value = '';
    loadAcademicDashboard();
}

// Load Academic Dashboard Telemetry from API
async function loadAcademicDashboard() {
    try {
        const queryParams = new URLSearchParams({
            academic_year: document.getElementById('filterYear').value,
            semester_id: document.getElementById('filterSemester').value,
            department_id: document.getElementById('filterDept').value,
            class_id: document.getElementById('filterClass').value,
            section_id: document.getElementById('filterSection').value,
            subject_id: document.getElementById('filterSubject').value,
            date_from: document.getElementById('filterDateFrom').value,
            date_to: document.getElementById('filterDateTo').value
        });

        const res = await EduSync.api(`/api/academic/dashboard.php?${queryParams.toString()}`);
        if (!res.success || !res.data) {
            EduSync.toast(res.message || 'Error loading academic analytics', 'danger');
            return;
        }

        const d = res.data;
        const tot = d.totals || {};
        const att = d.attendance_telemetry || {};
        const asg = d.assignment_stats || {};
        const cie = d.assessment_summaries || {};

        // Section 1: Core Totals
        document.getElementById('stat-students').textContent    = tot.total_students ?? 0;
        document.getElementById('stat-faculty').textContent     = tot.total_faculty ?? 0;
        document.getElementById('stat-classes').textContent     = tot.total_classes ?? 0;
        document.getElementById('stat-subjects').textContent    = tot.total_subjects ?? 0;
        document.getElementById('stat-departments').textContent = tot.total_departments ?? 0;

        // Section 2: Attendance Telemetry
        document.getElementById('stat-att-scheduled').textContent = att.scheduled_today ?? 0;
        document.getElementById('stat-att-completed').textContent = att.completed_today ?? 0;
        document.getElementById('stat-att-nottaken').textContent  = att.not_taken_today ?? 0;
        document.getElementById('stat-att-overall').textContent   = (att.overall_percentage ?? 0) + '%';
        document.getElementById('stat-active-alerts').textContent = att.active_alerts_count ?? 0;

        // Section 3: Learning & Assessments
        document.getElementById('stat-asg-total').textContent   = asg.total_assignments ?? 0;
        document.getElementById('stat-asg-graded').textContent  = asg.graded_count ?? 0;
        document.getElementById('stat-asg-pending').textContent = asg.pending_evaluation_count ?? 0;
        document.getElementById('stat-asg-eval-rate').textContent = (asg.evaluation_rate ?? 0) + '%';
        document.getElementById('progress-asg-eval').style.width  = (asg.evaluation_rate ?? 0) + '%';

        document.getElementById('stat-cie-avg').textContent  = (cie.average_cie_marks ?? 0) + '%';
        document.getElementById('stat-cie-pass').textContent = (cie.pass_rate_percentage ?? 0) + '%';

        const gDist = cie.grade_distribution || {};
        document.getElementById('tier-distinction').textContent = gDist.distinction ?? 0;
        document.getElementById('tier-first').textContent       = gDist.first_class ?? 0;
        document.getElementById('tier-second').textContent      = gDist.second_class ?? 0;
        document.getElementById('tier-atrisk').textContent      = gDist.at_risk ?? 0;

        // Section 4: Render Charts
        renderDeptComparisonChart(d.department_comparison || []);
        renderSemesterComparisonChart(d.semester_comparison || []);
        renderClassSectionChart(d.class_attendance || [], d.section_attendance || []);
        renderSubjectComparisonChart(d.subject_attendance || []);

        // Section 5: Render Students Requiring Academic Attention
        renderAttentionStudents(d.students_requiring_attention || []);

    } catch (e) {
        console.error('Academic Dashboard Error:', e);
    }
}

// 1. Department Comparison Chart (Bar / Combo)
function renderDeptComparisonChart(data) {
    const ctx = document.getElementById('deptComparisonChart');
    if (!ctx) return;
    if (chartDeptComp) chartDeptComp.destroy();

    const labels = data.map(d => d.department_code || d.department_name);
    const scores = data.map(d => parseFloat(d.avg_cie_score || 0));
    const students = data.map(d => parseInt(d.student_count || 0));

    chartDeptComp = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels.length ? labels : ['No Data'],
            datasets: [
                {
                    label: 'Avg CIE Score (%)',
                    data: scores.length ? scores : [0],
                    backgroundColor: '#4f46e5',
                    borderRadius: 6,
                    yAxisID: 'y'
                },
                {
                    label: 'Enrolled Students',
                    data: students.length ? students : [0],
                    backgroundColor: '#06b6d4',
                    borderRadius: 6,
                    yAxisID: 'y1'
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
                    title: { display: true, text: 'Average Score (%)' },
                    grid: { color: '#f1f5f9' }
                },
                y1: {
                    beginAtZero: true,
                    position: 'right',
                    title: { display: true, text: 'Students Count' },
                    grid: { display: false }
                },
                x: { grid: { display: false } }
            }
        }
    });
}

// 2. Semester Comparison Chart (Line / Area)
function renderSemesterComparisonChart(data) {
    const ctx = document.getElementById('semesterComparisonChart');
    if (!ctx) return;
    if (chartSemComp) chartSemComp.destroy();

    const labels = data.map(d => d.semester);
    const scores = data.map(d => parseFloat(d.avg_score || 0));
    const atts   = data.map(d => parseFloat(d.attendance_pct || 0));

    chartSemComp = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels.length ? labels : ['Semester 5'],
            datasets: [
                {
                    label: 'Attendance Rate (%)',
                    data: atts.length ? atts : [88],
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: '#10b981',
                    pointRadius: 5
                },
                {
                    label: 'CIE Assessment Average (%)',
                    data: scores.length ? scores : [78],
                    borderColor: '#f59e0b',
                    backgroundColor: 'rgba(245, 158, 11, 0.05)',
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: '#f59e0b',
                    pointRadius: 5
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: {
                y: { beginAtZero: true, max: 100, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } }
            }
        }
    });
}

// 3. Class-Wise & Section-Wise Attendance Chart
function renderClassSectionChart(classes, sections) {
    const ctx = document.getElementById('classSectionChart');
    if (!ctx) return;
    if (chartClassSec) chartClassSec.destroy();

    const labels = classes.map(c => c.class_code || c.class_name);
    const pcts   = classes.map(c => parseFloat(c.percentage || 0));

    chartClassSec = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels.length ? labels : ['No Data'],
            datasets: [{
                label: 'Attendance Rate (%)',
                data: pcts.length ? pcts : [0],
                backgroundColor: pcts.map(p => p >= 75 ? '#06b6d4' : '#ef4444'),
                borderRadius: 6
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: c => `Attendance: ${c.raw}%` } }
            },
            scales: {
                x: { beginAtZero: true, max: 100, grid: { color: '#f1f5f9' } },
                y: { grid: { display: false } }
            }
        }
    });
}

// 4. Subject-Wise Attendance Comparison
function renderSubjectComparisonChart(subjects) {
    const ctx = document.getElementById('subjectComparisonChart');
    if (!ctx) return;
    if (chartSubjComp) chartSubjComp.destroy();

    const labels = subjects.map(s => s.subject_code);
    const pcts   = subjects.map(s => parseFloat(s.percentage || 0));

    chartSubjComp = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels.length ? labels : ['No Data'],
            datasets: [{
                label: 'Subject Attendance %',
                data: pcts.length ? pcts : [0],
                backgroundColor: pcts.map(p => p >= 75 ? '#8b5cf6' : '#ef4444'),
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, max: 100, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false } }
            }
        }
    });
}

// Render Table of Students Requiring Academic Attention
function renderAttentionStudents(alerts) {
    const tbody = document.getElementById('attentionStudentsBody');
    if (!alerts.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted"><i class="bi bi-shield-check text-success fs-3 d-block mb-1"></i>No students currently requiring urgent academic attention.</td></tr>`;
        return;
    }

    tbody.innerHTML = alerts.map(a => {
        let badgeColor = 'bg-secondary';
        if (a.severity === 'critical') badgeColor = 'bg-danger text-white';
        else if (a.severity === 'high') badgeColor = 'bg-warning-subtle text-dark border border-warning';
        else if (a.severity === 'medium') badgeColor = 'bg-info-subtle text-info';
        else badgeColor = 'bg-light text-muted border';

        let statusBadge = 'bg-light text-dark border';
        if (a.status === 'Active') statusBadge = 'bg-danger-subtle text-danger border border-danger-subtle';
        else if (a.status === 'Follow-up Required') statusBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
        else if (a.status === 'Resolved') statusBadge = 'bg-success-subtle text-success border border-success-subtle';

        const studentDataSafe = encodeURIComponent(JSON.stringify({
            alert_id: a.id,
            student_id: a.student_id,
            student_name: a.student_name,
            register_number: a.register_number,
            title: a.title,
            reason: a.reason,
            status: a.status
        }));

        return `
            <tr>
                <td>
                    <div class="fw-bold text-dark">${escapeHtml(a.student_name)}</div>
                    <small class="font-mono text-muted">${escapeHtml(a.register_number)}</small>
                </td>
                <td>
                    <span class="badge bg-light text-dark border">${escapeHtml(a.department_code || '')}</span>
                    <small class="text-muted d-block">${escapeHtml(a.section_name || '')}</small>
                </td>
                <td>
                    <span class="fw-semibold text-dark">${escapeHtml(a.subject_code || 'All Courses')}</span>
                    <small class="text-muted d-block" style="font-size:0.75rem;">${escapeHtml(a.subject_name || 'Institution-wide')}</small>
                </td>
                <td>
                    <span class="badge ${badgeColor} text-uppercase font-mono" style="font-size:0.7rem;">${a.severity}</span>
                    <small class="text-dark d-block fw-semibold mt-1">${escapeHtml(a.rule_code)}</small>
                </td>
                <td style="max-width: 280px;">
                    <div class="small text-secondary" style="line-height:1.35;">${escapeHtml(a.reason)}</div>
                </td>
                <td style="max-width: 220px;">
                    <div class="small text-primary fw-medium" style="line-height:1.35;">
                        <i class="bi bi-lightbulb me-1"></i>${escapeHtml(a.recommended_action)}
                    </div>
                </td>
                <td>
                    <span class="badge ${statusBadge} small">${escapeHtml(a.status)}</span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary py-1 px-2" onclick="openFollowupModal('${studentDataSafe}')">
                        <i class="bi bi-pencil-square me-1"></i>Follow-Up
                    </button>
                </td>
            </tr>
        `;
    }).join('');
}

// Open Follow-up Modal
function openFollowupModal(encodedData) {
    const d = JSON.parse(decodeURIComponent(encodedData));
    document.getElementById('modalAlertId').value = d.alert_id;
    document.getElementById('modalStudentId').value = d.student_id;
    document.getElementById('modalStudentInfo').textContent = `${d.student_name} (${d.register_number})`;
    document.getElementById('modalAlertReason').textContent = d.reason;
    document.getElementById('modalNewStatus').value = d.status === 'Resolved' ? 'Resolved' : 'Follow-up Required';
    document.getElementById('modalSupportAction').value = '';
    document.getElementById('modalNotes').value = '';
    followupModalInstance.show();
}

// Submit Follow-up Note & Status Update
async function submitFollowup() {
    const alertId = document.getElementById('modalAlertId').value;
    const studentId = document.getElementById('modalStudentId').value;
    const actionType = document.getElementById('modalActionType').value;
    const newStatus = document.getElementById('modalNewStatus').value;
    const supportAction = document.getElementById('modalSupportAction').value.trim();
    const notes = document.getElementById('modalNotes').value.trim();

    if (!notes) {
        EduSync.toast('Please enter counseling observations and notes.', 'warning');
        return;
    }

    const res = await EduSync.api('/api/academic/alerts.php', 'POST', {
        action: 'record_followup',
        alert_id: alertId,
        student_id: studentId,
        action_type: actionType,
        new_status: newStatus,
        support_action_taken: supportAction,
        notes: notes
    });

    if (res.success) {
        EduSync.toast('Academic follow-up and status recorded.', 'success');
        followupModalInstance.hide();
        loadAcademicDashboard();
    } else {
        EduSync.toast(res.message || 'Error saving follow-up', 'danger');
    }
}

// Trigger Re-Evaluate Early Warning Rules
async function triggerReEvaluate() {
    EduSync.toast('Scanning academic records across early warning rules...', 'info');
    const res = await EduSync.api('/api/academic/alerts.php', 'POST', { action: 're_evaluate' });
    if (res.success) {
        EduSync.toast(`Rules evaluation completed. ${res.data.total_alerts} active alert conditions detected.`, 'success');
        loadAcademicDashboard();
    } else {
        EduSync.toast(res.message || 'Evaluation error', 'danger');
    }
}

// Open Rules Configuration Modal
async function openRulesConfigModal() {
    rulesModalInstance.show();
    const tbody = document.getElementById('rulesTableBody');
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-3"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>`;

    const res = await EduSync.api('/api/academic/rules.php');
    if (res.success && Array.isArray(res.data)) {
        tbody.innerHTML = res.data.map(r => `
            <tr>
                <td>
                    <strong class="text-dark d-block font-mono small">${escapeHtml(r.rule_code)}</strong>
                    <small class="text-muted">${escapeHtml(r.rule_name)}</small>
                </td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(r.category)}</span></td>
                <td style="width:110px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="rule_val_${r.id}" value="${r.threshold_value}">
                </td>
                <td><span class="font-mono text-dark fw-bold">${escapeHtml(r.threshold_condition)}</span></td>
                <td style="width:120px;">
                    <select class="form-select form-select-sm" id="rule_sev_${r.id}">
                        <option value="low" ${r.severity === 'low' ? 'selected' : ''}>Low</option>
                        <option value="medium" ${r.severity === 'medium' ? 'selected' : ''}>Medium</option>
                        <option value="high" ${r.severity === 'high' ? 'selected' : ''}>High</option>
                        <option value="critical" ${r.severity === 'critical' ? 'selected' : ''}>Critical</option>
                    </select>
                </td>
                <td style="width:80px;">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="rule_act_${r.id}" ${r.is_active == 1 ? 'checked' : ''}>
                    </div>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary" onclick="saveRuleConfig(${r.id})">
                        <i class="bi bi-save"></i>
                    </button>
                </td>
            </tr>
        `).join('');
    }
}

// Save Rule Configuration
async function saveRuleConfig(ruleId) {
    const val = document.getElementById(`rule_val_${ruleId}`).value;
    const sev = document.getElementById(`rule_sev_${ruleId}`).value;
    const act = document.getElementById(`rule_act_${ruleId}`).checked ? 1 : 0;

    const res = await EduSync.api('/api/academic/rules.php', 'POST', {
        rule_id: ruleId,
        threshold_value: val,
        severity: sev,
        is_active: act
    });

    if (res.success) {
        EduSync.toast('Rule configuration saved.', 'success');
    } else {
        EduSync.toast(res.message || 'Error updating rule', 'danger');
    }
}

// HTML escape helper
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
