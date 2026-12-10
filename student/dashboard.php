<?php
/**
 * EduSync 2.0 – Student Academic Dashboard & Performance Center
 * Personalized student portal showing strictly the authenticated student's own records:
 * - Subject-wise attendance % and history
 * - Internal assessment and CIE marks
 * - Assignment completion status & upcoming deadlines
 * - Subjects requiring revision
 * - Personalized, data-driven study suggestions
 */
$pageTitle = 'Dashboard – Student Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');
$studentId = (int)($user['student_id'] ?? 0);
$sectionId = (int)($user['profile']['section_id'] ?? 0);

$db = getDBConnection();

// Today's classes
$todayName = date('l');
$tStmt = $db->prepare("SELECT t.*, sub.subject_name, sub.subject_code, fac.name as faculty_name, c.room_number 
                      FROM timetables t
                      JOIN subjects sub ON t.subject_id = sub.id
                      JOIN faculty fac ON t.faculty_id = fac.id
                      JOIN classrooms c ON t.classroom_id = c.id
                      WHERE t.section_id = ? AND t.day_of_week = ?
                      ORDER BY t.start_time ASC");
$tStmt->execute([$sectionId, $todayName]);
$todayClasses = $tStmt->fetchAll();

// Check if any active classroom is running right now for this section
$actStmt = $db->prepare("SELECT ps.*, pf.title, sub.subject_name, fac.name as faculty_name 
                         FROM presentation_sessions ps
                         JOIN presentation_files pf ON ps.presentation_id = pf.id
                         JOIN subjects sub ON ps.subject_id = sub.id
                         JOIN faculty fac ON ps.faculty_id = fac.id
                         WHERE ps.section_id = ? AND ps.status IN ('active', 'paused')
                         ORDER BY ps.started_at DESC LIMIT 1");
$actStmt->execute([$sectionId]);
$liveClassroom = $actStmt->fetch();

// Check for student's approved classroom booking today
$todayDate = date('Y-m-d');
$bkStmt = $db->prepare("SELECT b.*, c.classroom_name, c.room_number, c.building_name, c.floor 
                       FROM classroom_bookings b
                       JOIN classrooms c ON b.classroom_id = c.id
                       WHERE b.requester_type = 'student' AND b.requested_by = ? 
                         AND b.booking_date = ? AND b.status = 'approved'
                       ORDER BY b.start_time ASC LIMIT 1");
$bkStmt->execute([$studentId, $todayDate]);
$studentActiveBooking = $bkStmt->fetch();
?>

<!-- Header with Profile Summary -->
<div class="card card-custom p-3 p-md-4 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3">
        <div class="d-flex align-items-center gap-3 w-100">
            <div class="avatar-circle flex-shrink-0" style="width:54px; height:54px; font-size:1.4rem; background:#4f46e5; color:#fff;">
                <?= strtoupper(substr($user['profile']['name'] ?? 'S', 0, 1)) ?>
            </div>
            <div class="min-w-0 flex-grow-1">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h4 class="fw-bold text-dark mb-0"><?= htmlspecialchars($user['profile']['name'] ?? 'Student') ?></h4>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono">Student</span>
                    <span class="badge bg-light text-dark border font-mono" id="profileSemester">Semester 5</span>
                </div>
                <div class="text-muted small">
                    <span class="font-mono fw-semibold text-dark"><?= htmlspecialchars($user['profile']['register_number'] ?? '') ?></span>
                    &bull; <?= htmlspecialchars($user['profile']['department_name'] ?? '') ?>
                    &bull; Section <span class="badge bg-light text-dark border"><?= htmlspecialchars($user['profile']['section_name'] ?? '') ?></span>
                </div>
            </div>
        </div>

        <div class="row g-2 w-100 flex-lg-nowrap justify-content-lg-end" style="max-width: 100%;">
            <div class="col-6 col-sm-auto">
                <a href="<?= APP_BASE_PATH ?>/student/performance.php" class="btn btn-primary btn-sm w-100 py-2 px-3 shadow-sm text-decoration-none">
                    <i class="bi bi-speedometer2 me-1"></i>Performance
                </a>
            </div>
            <div class="col-6 col-sm-auto">
                <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="btn btn-outline-primary btn-sm w-100 py-2 px-3 text-decoration-none">
                    <i class="bi bi-qr-code-scan me-1"></i>Scan QR
                </a>
            </div>
            <div class="col-6 col-sm-auto">
                <a href="<?= APP_BASE_PATH ?>/student/join-classroom.php" class="btn btn-outline-secondary btn-sm w-100 py-2 px-3 text-decoration-none">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Join Class
                </a>
            </div>
            <div class="col-6 col-sm-auto">
                <a href="<?= APP_BASE_PATH ?>/student/mentor.php" class="btn btn-outline-success btn-sm w-100 py-2 px-3 text-decoration-none">
                    <i class="bi bi-person-heart me-1"></i>Mentor
                </a>
            </div>
        </div>
    </div>
</div>

<!-- 15-Minute Login Exit Restriction Timer Card -->
<div class="card card-custom p-3 mb-4 border-0 shadow-sm" id="studentLoginTimerCard" style="background: linear-gradient(135deg, #fff7ed 0%, #ffffff 100%); border-left: 4px solid #f59e0b !important;">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-warning-subtle text-warning rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:44px;height:44px;">
                <i class="bi bi-hourglass-split fs-4" id="dashTimerIcon"></i>
            </div>
            <div>
                <div class="small fw-bold text-uppercase text-muted" style="letter-spacing:0.04em;">
                    LOGIN TIME: <span class="text-dark font-mono" id="dashLoginTime">--:--</span> &bull;
                    MINIMUM LOGIN DURATION: <span class="text-dark" id="dashMinDuration">15 MINUTES</span>
                </div>
                <div class="fw-bold text-dark fs-6 mt-1">
                    REMAINING TIME: <span class="font-mono text-danger fs-5" id="dashRemainingTimer">--:--</span>
                    <span class="badge bg-warning text-dark ms-2" id="dashExitBadge">Logout Restricted</span>
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2" id="dashEarlyExitActions">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="openEarlyExitModal('request')">
                <i class="bi bi-send-fill me-1"></i>Request Mentor PIN
            </button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="openEarlyExitModal('pin')">
                <i class="bi bi-key-fill me-1"></i>Enter Mentor PIN
            </button>
        </div>
        <div class="d-none" id="dashNormalLogoutAction">
            <a href="<?= APP_BASE_PATH ?>/logout.php" class="btn btn-outline-danger btn-sm fw-semibold">
                <i class="bi bi-box-arrow-right me-1"></i>Logout Now
            </a>
        </div>
    </div>
</div>

<!-- Mentor & Mentee Quick Access Card -->
<div class="card card-custom p-3 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%); border-left: 4px solid #10b981 !important;">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-success-subtle text-success rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                <i class="bi bi-person-heart fs-5"></i>
            </div>
            <div>
                <h6 class="fw-bold mb-0 text-dark">Mentor &amp; Mentee Support</h6>
                <div class="small text-muted">View your assigned faculty mentor profile, meeting history, and submit meeting requests.</div>
            </div>
        </div>
        <a href="<?= APP_BASE_PATH ?>/student/mentor.php" class="btn btn-success btn-sm px-3">Open Mentor Portal &rarr;</a>
    </div>
</div>

<!-- Active Room Reservation Banner -->
<!-- Live Classroom Banner -->
<?php if ($liveClassroom): ?>
    <div class="alert alert-primary border-0 shadow-sm p-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3" style="background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); border-left: 5px solid #4f46e5 !important;">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-primary text-white p-2 rounded-circle d-flex align-items-center justify-content-center" style="width:42px; height:42px;">
                <i class="bi bi-broadcast fs-5"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="pulse-indicator"></span>
                    <strong class="text-primary small text-uppercase" style="letter-spacing:0.05em;">Interactive Classroom Live Now</strong>
                </div>
                <h5 class="fw-bold text-dark mb-0"><?= htmlspecialchars($liveClassroom['title']) ?></h5>
                <small class="text-secondary"><?= htmlspecialchars($liveClassroom['subject_name']) ?> &bull; Instructor: <?= htmlspecialchars($liveClassroom['faculty_name']) ?></small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <div class="text-end d-none d-sm-block">
                <small class="text-muted d-block font-mono">Join Code:</small>
                <span class="fs-4 fw-bold font-mono text-primary"><?= $liveClassroom['session_code'] ?></span>
            </div>
            <a href="/student/classroom.php?session_id=<?= $liveClassroom['id'] ?>" class="btn btn-primary px-4 py-2 fw-semibold">
                <i class="bi bi-easel2-fill me-1"></i>Enter Live Presentation
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- Performance Classification Banner (Section 5 Formula) -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm" id="tierBanner" style="background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="avatar-circle" style="width:58px; height:58px; font-size:1.8rem; background:#4f46e5; color:#fff;" id="tierIcon">
                <i class="bi bi-award-fill"></i>
            </div>
            <div>
                <span class="text-uppercase small fw-bold text-muted" style="letter-spacing:0.05em;">Academic Performance Standing</span>
                <h3 class="fw-bold text-dark mb-0" id="tierTitle">Loading Performance...</h3>
                <small class="text-secondary" id="tierDesc">Evaluating weighted scores across attendance, internal marks, and coursework...</small>
            </div>
        </div>
        <div class="text-start text-md-end">
            <span class="text-muted small d-block">Overall Composite Score</span>
            <span class="display-6 fw-bold text-primary font-mono" id="stat-composite-score">--%</span>
            <small class="text-muted d-block font-mono" style="font-size:0.75rem;">(15% Att + 55% CIE + 30% Asg)</small>
        </div>
    </div>
</div>

<!-- 4 Key Academic Pillar Cards -->
<div class="row g-3 mb-4">
    <!-- 1. Class Attendance Rate -->
    <div class="col-6 col-lg-3">
        <div class="stat-card stat-success">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Attendance Rate</span>
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-att-pct">--%</div>
            <small id="stat-att-badge" class="text-success"><i class="bi bi-shield-check me-1"></i>Eligible (&gt; 75%)</small>
        </div>
    </div>

    <!-- 2. Continuous Internal Marks (CIE) -->
    <div class="col-6 col-lg-3">
        <div class="stat-card stat-accent">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Internal CIE Marks</span>
                <div class="stat-icon bg-info-subtle text-info"><i class="bi bi-award-fill"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-cie-pct">--%</div>
            <small class="text-muted"><a href="<?= APP_BASE_PATH ?>/student/marks.php" class="text-decoration-none text-muted">Test &amp; Exam Average &rarr;</a></small>
        </div>
    </div>

    <!-- 3. Coursework Assignments -->
    <div class="col-6 col-lg-3">
        <div class="stat-card stat-warning">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Assignment Score</span>
                <div class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-journal-check"></i></div>
            </div>
            <div class="stat-value font-mono" id="stat-asg-pct">--%</div>
            <small class="text-warning" id="stat-asg-summary">Active submissions</small>
        </div>
    </div>

    <!-- 4. Today's Lectures -->
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <span class="stat-label">Today's Lectures</span>
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-clock-history"></i></div>
            </div>
            <div class="stat-value font-mono"><?= count($todayClasses) ?></div>
            <small class="text-muted"><?= $todayName ?> Timetable</small>
        </div>
    </div>
</div>

<!-- Section 1: Personalized Study Suggestions Based on Actual Performance (Requirement 3) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0" style="background: linear-gradient(145deg, #ffffff 0%, #fbfcfe 100%);">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-lightbulb-fill text-warning"></i> Personalized Study Suggestions &amp; Advising
            </h5>
            <small class="text-muted">Generated transparently from your current assessment scores, attendance standing, and assignment deadlines</small>
        </div>
        <span class="badge bg-light text-secondary border">Academic Intelligence</span>
    </div>

    <div class="row g-3" id="personalizedSuggestionsContainer">
        <div class="col-12 text-center py-3 text-muted">Loading personalized suggestions...</div>
    </div>
</div>

<!-- Section 2: Subjects Requiring More Revision (Requirement 3) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0" id="revisionSubjectsCard" style="display:none;">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-warning-subtle text-warning-emphasis fw-bold text-uppercase px-2 py-1">Focus Areas</span>
                <h5 class="fw-bold text-dark mb-0">Subjects Requiring More Revision</h5>
            </div>
            <small class="text-muted">Prioritize these courses for doubt clearing, revision problem sets, and test preparation</small>
        </div>
    </div>

    <div class="row g-3" id="revisionSubjectsContainer">
        <!-- Injected via JavaScript -->
    </div>
</div>

<!-- Section 3: Subject-Wise Attendance Breakdown & Safety Status (Requirement 3) -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-calendar3-check text-primary"></i> Subject-Wise Attendance Standing
            </h5>
            <small class="text-muted">Formula: (Present + Late) / (Conducted - Excused) &bull; Threshold: 75% for Exam Hall Ticket</small>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= APP_BASE_PATH ?>/student/attendance.php" class="btn btn-outline-secondary btn-sm">Full Check-in History</a>
            <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="btn btn-primary btn-sm"><i class="bi bi-qr-code me-1"></i>Scan Attendance</a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Course Code &amp; Name</th>
                    <th>Credits</th>
                    <th>Faculty In-Charge</th>
                    <th>Conducted</th>
                    <th>Attended</th>
                    <th>Absent</th>
                    <th>Attendance %</th>
                    <th>Eligibility Status</th>
                    <th class="text-end">Recovery Target</th>
                </tr>
            </thead>
            <tbody id="studentSubjectAttendanceBody">
                <tr><td colspan="9" class="text-center py-4 text-muted">Loading subject attendance...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 4: Upcoming Timetable Periods Today -->
<div class="card card-custom p-4 mb-4 shadow-sm border-0">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                <i class="bi bi-calendar-day text-primary"></i> Today's Lecture Schedule (<?= $todayName ?>)
            </h5>
            <small class="text-muted">Timetable sessions scheduled for your section</small>
        </div>
        <a href="<?= APP_BASE_PATH ?>/student/timetable.php" class="btn btn-outline-secondary btn-sm">Full Timetable &rarr;</a>
    </div>

    <?php if (empty($todayClasses)): ?>
        <div class="text-center py-4 text-muted">
            <i class="bi bi-calendar-x fs-2 text-muted d-block mb-1"></i>
            No scheduled timetable lectures for today.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table-custom mb-0">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Period</th>
                        <th>Subject</th>
                        <th>Faculty Member</th>
                        <th>Classroom</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($todayClasses as $c): ?>
                        <tr>
                            <td>
                                <span class="badge bg-light text-dark font-mono border">
                                    <?= substr($c['start_time'], 0, 5) ?> - <?= substr($c['end_time'], 0, 5) ?>
                                </span>
                            </td>
                            <td><strong class="font-mono text-dark">Period <?= $c['period_number'] ?></strong></td>
                            <td>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($c['subject_code']) ?></span>
                                <small class="text-muted d-block"><?= htmlspecialchars($c['subject_name']) ?></small>
                            </td>
                            <td><?= htmlspecialchars($c['faculty_name']) ?></td>
                            <td>
                                <span class="badge bg-light text-dark border">
                                    <i class="bi bi-geo-alt me-1 text-primary"></i>Room <?= htmlspecialchars($c['room_number']) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;">
                                    Check In
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', loadStudentAcademicCenter);

async function loadStudentAcademicCenter() {
    try {
        const res = await EduSync.api('/api/academic/dashboard.php');
        if (!res.success || !res.data) {
            EduSync.toast(res.message || 'Error loading academic data', 'danger');
            return;
        }

        const d = res.data;
        const prof = d.student_profile || {};
        const attSum = d.attendance_summary || {};
        const intSum = d.internal_summary || {};
        const asgSum = d.assignment_summary || {};

        if (prof.semester_id) {
            document.getElementById('profileSemester').textContent = 'Semester ' + prof.semester_id;
        }

        // Composite Score & Classification
        document.getElementById('stat-composite-score').textContent = (d.composite_score ?? 0) + '%';
        document.getElementById('tierTitle').textContent = d.classification || 'Good Standing';

        const tierIcon = document.getElementById('tierIcon');
        if (d.composite_score >= 85) {
            tierIcon.style.background = '#10b981';
            document.getElementById('tierDesc').textContent = 'Outstanding achievement across all coursework, continuous tests, and class engagement!';
        } else if (d.composite_score >= 70) {
            tierIcon.style.background = '#4f46e5';
            document.getElementById('tierDesc').textContent = 'Consistent academic delivery with solid grades and reliable class participation.';
        } else if (d.composite_score >= 50) {
            tierIcon.style.background = '#f59e0b';
            document.getElementById('tierDesc').textContent = 'Satisfactory standing. Focus on revision subjects and upcoming internal tests to raise your tier.';
        } else {
            tierIcon.style.background = '#ef4444';
            document.getElementById('tierDesc').textContent = 'Academic intervention recommended. Meet with faculty mentors regarding attendance and test corrections.';
        }

        // 4 Pillar metrics
        document.getElementById('stat-att-pct').textContent = (attSum.overall_percentage ?? 0) + '%';
        document.getElementById('stat-cie-pct').textContent = (intSum.overall_percentage ?? 0) + '%';
        document.getElementById('stat-asg-pct').textContent = (asgSum.overall_percentage ?? 0) + '%';

        const attBadge = document.getElementById('stat-att-badge');
        if (attSum.is_eligible) {
            attBadge.className = 'text-success';
            attBadge.innerHTML = '<i class="bi bi-shield-check me-1"></i>Eligible (> 75%)';
        } else {
            attBadge.className = 'text-danger fw-bold';
            attBadge.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>Shortage Alert (< 75%)';
        }

        document.getElementById('stat-asg-summary').textContent = `${asgSum.submitted_count} submitted, ${asgSum.overdue_count} overdue`;

        // Section 1: Render Personalized Study Suggestions
        renderPersonalizedSuggestions(d.personalized_suggestions || []);

        // Section 2: Render Revision Subjects
        renderRevisionSubjects(d.revision_subjects || []);

        // Section 3: Render Subject-Wise Attendance
        renderSubjectAttendance(d.subject_attendance || []);

    } catch (e) {
        console.error('Student Academic Center Error:', e);
    }
}

// 1. Render Personalized Study Suggestions
function renderPersonalizedSuggestions(suggestions) {
    const container = document.getElementById('personalizedSuggestionsContainer');
    if (!suggestions.length) {
        container.innerHTML = `<div class="col-12 text-center py-3 text-muted">No specific study advisories at this time. Maintain your good academic standing!</div>`;
        return;
    }

    container.innerHTML = suggestions.map(s => {
        let borderClass = 'border-primary';
        let bgClass = 'bg-primary-subtle text-primary';
        if (s.priority === 'High') {
            borderClass = 'border-danger';
            bgClass = 'bg-danger-subtle text-danger';
        } else if (s.priority === 'Medium') {
            borderClass = 'border-warning';
            bgClass = 'bg-warning-subtle text-warning-emphasis';
        }

        return `
            <div class="col-12 col-md-6">
                <div class="p-3 rounded-3 bg-light border ${borderClass} h-100 shadow-sm" style="border-left-width: 4px !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge ${bgClass} font-mono small text-uppercase">${s.priority} Priority &bull; ${escapeHtml(s.type)}</span>
                        <i class="bi ${s.icon || 'bi-lightbulb'} fs-5 text-muted"></i>
                    </div>
                    <strong class="text-dark d-block mb-1">${escapeHtml(s.title)}</strong>
                    <p class="text-secondary small mb-0" style="line-height:1.4;">${escapeHtml(s.text)}</p>
                </div>
            </div>
        `;
    }).join('');
}

// 2. Render Revision Subjects
function renderRevisionSubjects(subjects) {
    const card = document.getElementById('revisionSubjectsCard');
    const container = document.getElementById('revisionSubjectsContainer');
    if (!subjects.length) {
        card.style.display = 'none';
        return;
    }

    card.style.display = 'block';
    container.innerHTML = subjects.map(s => `
        <div class="col-12 col-md-6 col-lg-4">
            <div class="p-3 rounded-3 bg-light border h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="badge bg-white text-dark border font-mono small">${escapeHtml(s.subject_code)}</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis">Review Needed</span>
                </div>
                <strong class="text-dark d-block mb-1">${escapeHtml(s.subject_name)}</strong>
                <div class="small text-muted mb-2">
                    CIE Score: <strong class="text-dark font-mono">${s.cie_score}%</strong> &bull; Att: <strong class="text-dark font-mono">${s.attendance_pct}%</strong>
                </div>
                <div class="d-flex flex-wrap gap-1">
                    ${(s.reasons || []).map(r => `<span class="badge bg-white text-danger border" style="font-size:0.7rem;">${escapeHtml(r)}</span>`).join('')}
                </div>
            </div>
        </div>
    `).join('');
}

// 3. Render Subject Attendance Table
function renderSubjectAttendance(subjects) {
    const tbody = document.getElementById('studentSubjectAttendanceBody');
    if (!subjects.length) {
        tbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-muted">No course subjects enrolled.</td></tr>`;
        return;
    }

    tbody.innerHTML = subjects.map(s => {
        let badgeClass = 'bg-success-subtle text-success border border-success-subtle';
        if (s.status === 'Critical Shortage') badgeClass = 'bg-danger text-white';
        else if (s.status === 'Shortage Warning') badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';

        let targetCol = '<span class="text-success small"><i class="bi bi-check2 me-1"></i>Cutoff Met</span>';
        if (s.shortage) {
            targetCol = `<span class="badge bg-danger-subtle text-danger font-mono fw-bold">${s.periods_needed_to_pass} period(s)</span>`;
        }

        return `
            <tr>
                <td>
                    <div class="fw-bold text-dark">${escapeHtml(s.subject_code)}</div>
                    <small class="text-muted">${escapeHtml(s.subject_name)}</small>
                </td>
                <td><span class="badge bg-light text-dark font-mono border">${s.credits}</span></td>
                <td><small class="text-secondary">${escapeHtml(s.faculty_name)}</small></td>
                <td><span class="font-mono text-dark">${s.conducted}</span></td>
                <td><span class="font-mono text-success">${s.attended}</span></td>
                <td><span class="font-mono text-danger">${s.absent}</span></td>
                <td>
                    <span class="display-7 fw-bold font-mono ${s.shortage ? 'text-danger' : 'text-success'}">${s.percentage}%</span>
                </td>
                <td><span class="badge ${badgeClass} small">${escapeHtml(s.status)}</span></td>
                <td class="text-end">${targetCol}</td>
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
