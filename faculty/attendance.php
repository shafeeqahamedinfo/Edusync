<?php
/**
 * EduSync Faculty – My Period Attendance
 * Timetable-Integrated Period-Wise Attendance Dashboard
 * 
 * Complies with Specifications:
 * - Period-wise attendance session generation for every scheduled class
 * - Faculty role isolation: Instructors can only view/take attendance for assigned periods
 * - Dynamic QR Code, 6-Digit Temporary PIN, and Manual Attendance Roster
 * - Post-finalization changes require audit reason and record log
 * - Status states: Upcoming, Not Started, Active, Completed, Attendance Not Taken
 * - Present, Absent, and Total enrolled tallies
 */
$pageTitle = 'My Period Attendance';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!$facultyId) {
    echo '<div class="alert alert-danger m-4">Faculty account profile not found. Please contact the administrator.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$db = getDBConnection();

// Selected Teaching Day (defaults to today)
$selectedDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

// Fetch schedule data for selected date
require_once __DIR__ . '/../services/AttendanceService.php';
$schedule = AttendanceService::getFacultyPeriodSchedule($facultyId, $selectedDate);
$weeklySchedule = AttendanceService::getFacultyWeeklySchedule($facultyId, $selectedDate);

// Preload subjects and sections for the historical logs tab
$subStmt = $db->prepare("SELECT sub.* FROM subjects sub 
                         JOIN faculty_subjects fs ON sub.id = fs.subject_id 
                         WHERE fs.faculty_id = ?
                         UNION
                         SELECT * FROM subjects WHERE status='active'
                         ORDER BY subject_name");
$subStmt->execute([$facultyId]);
$subjects = $subStmt->fetchAll();
$sections = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
?>

<style>
/* Modern Period Attendance Cards & Components */
.period-card {
    border-radius: 14px;
    border: 1px solid rgba(226, 232, 240, 0.9);
    background: #ffffff;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -2px rgba(0, 0, 0, 0.03);
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    overflow: hidden;
}
.period-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -4px rgba(0, 0, 0, 0.04);
}
.period-card.status-active {
    border-left: 6px solid #10b981;
    background: linear-gradient(to right, rgba(16, 185, 129, 0.03), #ffffff);
}
.period-card.status-completed {
    border-left: 6px solid #3b82f6;
}
.period-card.status-not_started {
    border-left: 6px solid #f59e0b;
}
.period-card.status-upcoming {
    border-left: 6px solid #94a3b8;
}
.period-card.status-not_taken {
    border-left: 6px solid #64748b;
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

.pin-display-box {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    width: 46px;
    height: 56px;
    font-size: 2rem;
    font-weight: 800;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    background: rgba(15, 23, 42, 0.9);
    border: 2px solid #38bdf8;
    border-radius: 10px;
    color: #38bdf8;
    text-shadow: 0 0 10px rgba(56, 189, 248, 0.5);
    margin: 0 3px;
}

.status-badge-pill {
    font-size: 0.8rem;
    font-weight: 600;
    letter-spacing: 0.3px;
    padding: 0.4rem 0.8rem;
    border-radius: 30px;
}
</style>

<!-- Top Bar: Header and Teaching Day Selector -->
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h2 class="fw-bold mb-0 text-dark">My Period Attendance</h2>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 rounded-pill small">Timetable Sync</span>
        </div>
        <p class="text-muted mb-0 small mt-1">Automatic period-wise attendance sessions based on your scheduled teaching timetable.</p>
    </div>

    <!-- Teaching Day Navigation Controls -->
    <div class="d-flex flex-wrap align-items-center gap-2 bg-white p-2 rounded-3 border shadow-sm">
        <a href="?date=<?= date('Y-m-d', strtotime($selectedDate . ' -1 day')) ?>" class="btn btn-outline-secondary btn-sm" title="Previous Teaching Day">
            <i class="bi bi-chevron-left"></i>
        </a>
        <a href="?date=<?= date('Y-m-d') ?>" class="btn <?= ($schedule['is_today'] ? 'btn-primary' : 'btn-outline-primary') ?> btn-sm fw-semibold">
            <i class="bi bi-calendar-check me-1"></i>Today
        </a>
        <a href="?date=<?= date('Y-m-d', strtotime($selectedDate . ' +1 day')) ?>" class="btn btn-outline-secondary btn-sm" title="Next Teaching Day">
            <i class="bi bi-chevron-right"></i>
        </a>
        <div class="vr mx-1"></div>
        <div class="input-group input-group-sm" style="width: auto;">
            <span class="input-group-text bg-light text-muted"><i class="bi bi-calendar3"></i></span>
            <input type="date" id="dayPicker" class="form-control form-control-sm font-mono fw-semibold" value="<?= htmlspecialchars($selectedDate) ?>" onchange="onDateSelected(this.value)">
        </div>
        <span class="badge bg-light text-dark border px-2 py-1 font-mono small d-none d-md-inline" id="serverClockBadge">
            <i class="bi bi-clock me-1 text-primary"></i><span id="liveClock"><?= date('h:i:s A') ?></span>
        </span>
    </div>
</div>

<!-- Day Summary Banner -->
<div class="card card-custom p-3 mb-4 shadow-sm border-0 bg-light">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                <i class="bi bi-calendar-week fs-4"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-dark"><?= $schedule['day_name'] ?>, <?= $schedule['formatted'] ?></h5>
                <small class="text-muted">Instructor: <strong><?= htmlspecialchars($user['profile']['name'] ?? $user['username']) ?></strong> • <?= count($schedule['periods']) ?> Scheduled Teaching Periods</small>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill shadow-xs">
                <span class="text-muted small">Total Periods:</span> <strong><?= $schedule['counts']['total_periods'] ?></strong>
            </span>
            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill shadow-xs">
                <span class="pulse-indicator me-1"></span>Active: <strong><?= $schedule['counts']['active'] ?></strong>
            </span>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill shadow-xs">
                <i class="bi bi-check-circle me-1"></i>Completed: <strong><?= $schedule['counts']['completed'] ?></strong>
            </span>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 rounded-pill shadow-xs">
                <i class="bi bi-clock me-1"></i>Pending/Upcoming: <strong><?= $schedule['counts']['upcoming'] + $schedule['counts']['not_started'] ?></strong>
            </span>
        </div>
    </div>
</div>

<!-- Navigation Tabs: Today's Period Timetable vs Historical Verification Logs -->
<ul class="nav nav-pills mb-4 no-print" id="attendanceTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active fw-semibold" id="tab-period-btn" data-bs-toggle="pill" data-bs-target="#tab-periods" type="button" role="tab">
            <i class="bi bi-calendar2-day me-1"></i>Day Schedule (<?= count($schedule['periods']) ?>)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-week-btn" data-bs-toggle="pill" data-bs-target="#tab-week" type="button" role="tab">
            <i class="bi bi-calendar-week me-1"></i>Weekly Schedule Overview
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-history-btn" data-bs-toggle="pill" data-bs-target="#tab-history" type="button" role="tab">
            <i class="bi bi-clock-history me-1"></i>Attendance Verification Reports & Logs
        </button>
    </li>
</ul>

<div class="tab-content" id="attendanceTabsContent">

    <!-- ============================================================== -->
    <!-- TAB 1: PERIOD-WISE ATTENDANCE LIST (Requirements 1, 2, 3, 5)   -->
    <!-- ============================================================== -->
    <div class="tab-pane fade show active" id="tab-periods" role="tabpanel">
        
        <?php if (empty($schedule['periods'])): ?>
            <div class="card card-custom p-5 text-center shadow-sm">
                <div class="py-4">
                    <i class="bi bi-calendar-x text-muted display-4 mb-3 d-block"></i>
                    <h5 class="fw-bold text-dark">No Scheduled Teaching Periods</h5>
                    <p class="text-muted mb-4" style="max-width: 500px; margin: 0 auto;">
                        You have no class periods scheduled in the timetable for <strong><?= $schedule['day_name'] ?>, <?= $schedule['formatted'] ?></strong>.
                        Use the date navigator above to select a scheduled teaching day (Monday to Saturday).
                    </p>
                    <a href="?date=<?= date('Y-m-d') ?>" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-calendar-check me-1"></i>Go to Today
                    </a>
                </div>
            </div>
        <?php else: ?>

            <div class="row g-3">
                <?php foreach ($schedule['periods'] as $period): 
                    $statusClass = 'status-upcoming';
                    $statusBadge = 'bg-secondary';
                    $statusIcon = 'bi-clock';

                    switch ($period['period_status']) {
                        case 'Active':
                            $statusClass = 'status-active';
                            $statusBadge = 'bg-success';
                            $statusIcon = 'bi-broadcast';
                            break;
                        case 'Completed':
                            $statusClass = 'status-completed';
                            $statusBadge = 'bg-primary';
                            $statusIcon = 'bi-check-circle-fill';
                            break;
                        case 'Not Started':
                            $statusClass = 'status-not_started';
                            $statusBadge = 'bg-warning text-dark';
                            $statusIcon = 'bi-play-circle';
                            break;
                        case 'Attendance Not Taken':
                            $statusClass = 'status-not_taken';
                            $statusBadge = 'bg-dark text-white';
                            $statusIcon = 'bi-dash-circle';
                            break;
                        case 'Cancelled':
                            $statusClass = 'status-cancelled';
                            $statusBadge = 'bg-danger';
                            $statusIcon = 'bi-x-circle';
                            break;
                        default:
                            $statusClass = 'status-upcoming';
                            $statusBadge = 'bg-secondary';
                            $statusIcon = 'bi-clock';
                    }
                ?>
                <div class="col-12 col-xl-6">
                    <div class="period-card <?= $statusClass ?> p-3 h-100 d-flex flex-column justify-content-between">
                        
                        <!-- Top Row: Period Number, Timings, and Real-time Status Badge -->
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-dark-subtle text-dark font-mono px-2 py-1 fw-bold fs-6">
                                        Period <?= $period['period_number'] ?>
                                    </span>
                                    <span class="text-muted small fw-semibold font-mono">
                                        <i class="bi bi-clock me-1 text-primary"></i><?= $period['start_time_formatted'] ?> – <?= $period['end_time_formatted'] ?>
                                    </span>
                                </div>
                                <div>
                                    <span class="badge <?= $statusBadge ?> status-badge-pill shadow-xs">
                                        <?php if ($period['period_status'] === 'Active'): ?>
                                            <span class="pulse-indicator me-1"></span>
                                        <?php else: ?>
                                            <i class="bi <?= $statusIcon ?> me-1"></i>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($period['period_status']) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Subject & Class Details -->
                            <div class="row g-2 mb-3">
                                <div class="col-8">
                                    <h5 class="fw-bold text-dark mb-1">
                                        <?= htmlspecialchars($period['subject_name']) ?>
                                    </h5>
                                    <div class="text-muted small">
                                        <span class="badge bg-light text-secondary border font-mono"><?= htmlspecialchars($period['subject_code']) ?></span>
                                        <span class="mx-1">•</span>
                                        <strong><?= htmlspecialchars($period['class_name']) ?></strong> (<?= htmlspecialchars($period['section_name']) ?>)
                                    </div>
                                </div>
                                <div class="col-4 text-end">
                                    <div class="small fw-semibold text-dark">
                                        <i class="bi bi-geo-alt-fill text-danger me-1"></i><?= htmlspecialchars($period['classroom_name']) ?>
                                    </div>
                                    <small class="text-muted d-block"><?= htmlspecialchars($period['building_name'] ?? 'Main Block') ?></small>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Row: Present/Absent Headcount & Action Buttons -->
                        <div class="bg-light p-2 rounded-3 border d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                            <!-- Headcount -->
                            <div>
                                <?php if ($period['period_status'] === 'Completed' || $period['period_status'] === 'Active'): ?>
                                    <div class="d-flex flex-wrap align-items-center gap-1">
                                        <span class="badge bg-success px-2 py-1">
                                            <i class="bi bi-person-check-fill me-1"></i><?= $period['present_count'] ?> Present
                                        </span>
                                        <span class="badge bg-danger px-2 py-1">
                                            <i class="bi bi-person-x-fill me-1"></i><?= $period['absent_count'] ?> Absent
                                        </span>
                                        <span class="badge bg-warning text-dark px-2 py-1">
                                            <i class="bi bi-clock-history me-1"></i><?= $period['late_count'] ?? 0 ?> Late
                                        </span>
                                        <span class="badge bg-info px-2 py-1">
                                            <i class="bi bi-shield-check me-1"></i><?= $period['excused_count'] ?? 0 ?> Excused
                                        </span>
                                        <span class="text-muted small font-mono ms-1">(<?= $period['total_enrolled'] ?> Enrolled)</span>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small">
                                        <i class="bi bi-people me-1"></i><?= $period['total_enrolled'] ?> Students Enrolled
                                        <?php if ($period['period_status'] === 'Attendance Not Taken'): ?>
                                            <span class="text-danger fw-bold ms-1">• Attendance Not Taken</span>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Contextual Action Buttons -->
                            <div class="d-flex align-items-center gap-2">
                                
                                <!-- START ATTENDANCE (when Not Started, Upcoming, or Attendance Not Taken) -->
                                <?php if ($period['can_start']): ?>
                                    <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold shadow-xs" 
                                            onclick="openStartModal(<?= $period['session_id'] ?>, <?= $period['period_number'] ?>, '<?= htmlspecialchars(addslashes($period['subject_name'])) ?>', '<?= htmlspecialchars($period['subject_code']) ?>', '<?= htmlspecialchars($period['section_name']) ?>', '<?= htmlspecialchars($period['classroom_name']) ?>', '<?= $period['start_time_formatted'] ?> - <?= $period['end_time_formatted'] ?>')">
                                        <i class="bi bi-play-circle-fill me-1"></i>Start Attendance
                                    </button>
                                <?php endif; ?>

                                <!-- ACTIVE PERIOD ACTIONS -->
                                <?php if ($period['period_status'] === 'Active'): ?>
                                    <button type="button" class="btn btn-success btn-sm px-3 fw-semibold shadow-xs" 
                                            onclick="openLiveConsole(<?= $period['session_id'] ?>)">
                                        <i class="bi bi-broadcast me-1"></i>Live Console
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" 
                                            onclick="openRosterModal(<?= $period['session_id'] ?>, false)">
                                        <i class="bi bi-pencil-square me-1"></i>Roster
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" 
                                            onclick="promptCloseSession(<?= $period['session_id'] ?>, 'Period <?= $period['period_number'] ?>')">
                                        <i class="bi bi-stop-circle-fill me-1"></i>Close
                                    </button>
                                <?php endif; ?>

                                <!-- COMPLETED PERIOD ACTIONS -->
                                <?php if ($period['period_status'] === 'Completed'): ?>
                                    <button type="button" class="btn btn-outline-primary btn-sm px-3 fw-semibold" 
                                            onclick="openRosterModal(<?= $period['session_id'] ?>, true)">
                                        <i class="bi bi-eye-fill me-1"></i>View Attendance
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
    <!-- TAB: WEEKLY TIMETABLE OVERVIEW (Section 3 Requirement)         -->
    <!-- ============================================================== -->
    <div class="tab-pane fade" id="tab-week" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="fw-bold text-dark mb-0">Weekly Period Schedule Overview</h5>
                <small class="text-muted">Week of <?= date('d M Y', strtotime($weeklySchedule['week_start'])) ?> to <?= date('d M Y', strtotime($weeklySchedule['week_end'])) ?></small>
            </div>
            <div class="d-flex gap-2">
                <a href="?date=<?= date('Y-m-d', strtotime($weeklySchedule['week_start'] . ' -7 days')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-chevron-left me-1"></i>Prev Week</a>
                <a href="?date=<?= date('Y-m-d') ?>" class="btn btn-outline-primary btn-sm">Current Week</a>
                <a href="?date=<?= date('Y-m-d', strtotime($weeklySchedule['week_start'] . ' +7 days')) ?>" class="btn btn-outline-secondary btn-sm">Next Week<i class="bi bi-chevron-right ms-1"></i></a>
            </div>
        </div>

        <div class="row g-3">
            <?php foreach ($weeklySchedule['days'] as $day): ?>
                <div class="col-12 col-lg-6">
                    <div class="card card-custom p-3 border shadow-xs h-100 <?= $day['is_today'] ? 'border-primary' : '' ?>" style="<?= $day['is_today'] ? 'border-width: 2px !important;' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                            <div>
                                <strong class="text-dark fs-6"><?= $day['day_name'] ?></strong>
                                <small class="text-muted font-mono ms-2"><?= $day['formatted'] ?></small>
                            </div>
                            <?php if ($day['is_today']): ?>
                                <span class="badge bg-primary px-2 py-1 small">Today</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark border small"><?= count($day['periods']) ?> Periods</span>
                            <?php endif; ?>
                        </div>

                        <?php if (empty($day['periods'])): ?>
                            <div class="text-center py-4 text-muted small">No classes scheduled</div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-2">
                                <?php foreach ($day['periods'] as $wp): 
                                    $stBadge = match($wp['period_status']) {
                                        'Completed'             => 'bg-primary',
                                        'Active'                => 'bg-success',
                                        'Attendance Not Taken'  => 'bg-danger',
                                        'Not Started'           => 'bg-warning text-dark',
                                        default                 => 'bg-secondary'
                                    };
                                ?>
                                <div class="p-2 rounded bg-light border d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="d-flex align-items-center gap-1 mb-1">
                                            <span class="badge bg-dark font-mono small">P<?= $wp['period_number'] ?></span>
                                            <span class="font-mono small text-muted"><?= $wp['start_time_formatted'] ?> – <?= $wp['end_time_formatted'] ?></span>
                                            <span class="badge <?= $stBadge ?> ms-1" style="font-size: 0.7rem;"><?= $wp['period_status'] ?></span>
                                        </div>
                                        <strong class="text-dark small d-block"><?= htmlspecialchars($wp['subject_name']) ?></strong>
                                        <small class="text-muted"><?= htmlspecialchars($wp['section_name']) ?> • <?= htmlspecialchars($wp['classroom_name']) ?></small>
                                    </div>
                                    <div class="text-end">
                                        <div class="small font-mono text-dark mb-1">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $wp['present_count'] ?>P</span>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= $wp['absent_count'] ?>A</span>
                                        </div>
                                        <a href="?date=<?= $wp['session_date'] ?>" class="btn btn-xs btn-outline-primary py-0 px-2 small">Select Day</a>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: ATTENDANCE HISTORY & VERIFICATION REPORTS (Section 19)  -->
    <!-- ============================================================== -->
    <div class="tab-pane fade" id="tab-history" role="tabpanel">
        
        <!-- Filter Card -->
        <div class="card card-custom p-3 mb-4 shadow-sm bg-light no-print">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Filter Date</label>
                    <input type="date" class="form-control form-control-sm" id="hist_date" value="<?= htmlspecialchars($selectedDate) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Filter Subject</label>
                    <select class="form-select form-select-sm" id="hist_subject">
                        <option value="">All Subjects</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['subject_code']) ?> - <?= htmlspecialchars($s['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Filter Section</label>
                    <select class="form-select form-select-sm" id="hist_section">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?= $sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="button" class="btn btn-primary btn-sm flex-fill" onclick="loadHistoricalLogs()">
                        <i class="bi bi-search me-1"></i>Filter Logs
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="exportCurrentCSV()">
                        <i class="bi bi-file-earmark-excel me-1"></i>CSV
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="exportPDF()">
                        <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- History Records Table -->
        <div class="card card-custom p-3 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0" id="historyTable">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Register No</th>
                            <th>Subject</th>
                            <th>Section</th>
                            <th>Method</th>
                            <th>GPS Distance</th>
                            <th>Status</th>
                            <th>Marked At</th>
                            <th>Remarks / Audit</th>
                        </tr>
                    </thead>
                    <tbody id="historyTableBody">
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">
                                <div class="spinner-border spinner-border-sm me-2 text-primary"></div>Loading attendance verification records...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

</div>

<!-- ============================================================== -->
<!-- MODAL 1: START PERIOD ATTENDANCE (Method Selection: QR / PIN / MANUAL) -->
<!-- ============================================================== -->
<div class="modal fade" id="startPeriodModal" tabindex="-1" aria-labelledby="startPeriodModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
            <div class="modal-header bg-primary text-white border-0 rounded-top-4">
                <h5 class="modal-title fw-bold" id="startPeriodModalLabel">
                    <i class="bi bi-play-circle-fill me-2"></i>Start Period Attendance
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                
                <!-- Period Overview Header -->
                <div class="bg-light p-3 rounded-3 mb-3 border">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <strong class="text-primary font-mono" id="modalPeriodNum">Period 1</strong>
                        <span class="text-muted small font-mono" id="modalPeriodTiming">08:30 AM - 09:30 AM</span>
                    </div>
                    <h6 class="fw-bold mb-1 text-dark" id="modalSubjectName">Subject Name</h6>
                    <div class="small text-muted">
                        <span id="modalSectionName">Section A</span> • <span id="modalClassroomName">LH-101</span>
                    </div>
                </div>

                <form id="startPeriodForm" onsubmit="submitStartPeriod(event)">
                    <input type="hidden" id="modalSessionId" name="session_id">

                    <!-- Attendance Method Selector -->
                    <label class="form-label small fw-bold mb-2">Select Attendance Method *</label>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="card card-custom p-3 text-center border cursor-pointer h-100" id="cardMethodQR" onclick="selectMethod('QR')">
                                <input type="radio" name="attendance_method" value="QR" class="d-none" checked>
                                <i class="bi bi-qr-code text-primary fs-3 d-block mb-1"></i>
                                <strong class="small d-block text-dark">Dynamic QR</strong>
                                <span class="text-muted" style="font-size: 0.72rem;">Student camera scan</span>
                            </label>
                        </div>
                        <div class="col-6">
                            <label class="card card-custom p-3 text-center border cursor-pointer h-100" id="cardMethodPIN" onclick="selectMethod('PIN')">
                                <input type="radio" name="attendance_method" value="PIN" class="d-none">
                                <i class="bi bi-key-fill text-warning fs-3 d-block mb-1"></i>
                                <strong class="small d-block text-dark">6-Digit PIN</strong>
                                <span class="text-muted" style="font-size: 0.72rem;">Secure temporary code</span>
                            </label>
                        </div>
                        <div class="col-6">
                            <label class="card card-custom p-3 text-center border cursor-pointer h-100" id="cardMethodQR_PIN" onclick="selectMethod('QR_PIN')">
                                <input type="radio" name="attendance_method" value="QR_PIN" class="d-none">
                                <i class="bi bi-shield-lock-fill text-info fs-3 d-block mb-1"></i>
                                <strong class="small d-block text-dark">QR + PIN</strong>
                                <span class="text-muted" style="font-size: 0.72rem;">Highest dual security</span>
                            </label>
                        </div>
                        <div class="col-6">
                            <label class="card card-custom p-3 text-center border cursor-pointer h-100" id="cardMethodMANUAL" onclick="selectMethod('MANUAL')">
                                <input type="radio" name="attendance_method" value="MANUAL" class="d-none">
                                <i class="bi bi-person-lines-fill text-success fs-3 d-block mb-1"></i>
                                <strong class="small d-block text-dark">Manual Roll Call</strong>
                                <span class="text-muted" style="font-size: 0.72rem;">Mark roster directly</span>
                            </label>
                        </div>
                    </div>

                    <!-- Expiration Window Setting (for QR / PIN) -->
                    <div id="expirationSettingGroup" class="mb-3">
                        <label class="form-label small fw-bold">Code Expiration Rotation Window</label>
                        <select class="form-select form-select-sm" name="expiration_seconds" id="modalExpiration">
                            <option value="30">30 seconds (High Anti-Replay Security)</option>
                            <option value="60" selected>60 seconds (Standard Recommended)</option>
                            <option value="120">120 seconds (Large Lecture Hall)</option>
                        </select>
                        <small class="text-muted" style="font-size: 0.72rem;">New QR tokens and PIN codes rotate automatically when expired.</small>
                    </div>

                    <div class="d-grid mt-4">
                        <button type="submit" id="btnSubmitStart" class="btn btn-primary fw-bold py-2 shadow-sm">
                            <i class="bi bi-play-circle-fill me-2"></i>Open Attendance Session
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- MODAL 2: ACTIVE LIVE ATTENDANCE CONSOLE (QR / PIN / Telemetry) -->
<!-- ============================================================== -->
<div class="modal fade" id="liveConsoleModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0 rounded-4">
            <div class="modal-header bg-dark text-white border-0 rounded-top-4">
                <div class="d-flex align-items-center gap-2">
                    <span class="pulse-indicator"></span>
                    <h5 class="modal-title fw-bold mb-0">Active Period Attendance Console</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                
                <!-- Telemetry Row: Live Counters -->
                <div class="row g-2 mb-3 text-center">
                    <div class="col-4">
                        <div class="p-2 bg-light rounded-3 border">
                            <div class="small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Present</div>
                            <h3 class="fw-bold text-success mb-0 font-mono" id="liveCountPresent">0</h3>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 bg-light rounded-3 border">
                            <div class="small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Pending</div>
                            <h3 class="fw-bold text-warning-emphasis mb-0 font-mono" id="liveCountPending">0</h3>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 bg-light rounded-3 border">
                            <div class="small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Total Enrolled</div>
                            <h3 class="fw-bold text-dark mb-0 font-mono" id="liveCountTotal">0</h3>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <!-- Left: QR / PIN Display Box -->
                    <div class="col-md-6 text-center border-end">
                        
                        <!-- Dynamic QR Card Box -->
                        <div id="liveQRBox" class="p-3 bg-white rounded-3 border shadow-xs mb-3" style="display:none;">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-2">Dynamic Anti-Replay QR</span>
                            <div class="d-flex justify-content-center p-2 bg-white rounded border mx-auto" style="width: 220px; height: 220px;">
                                <div id="liveQRContainer"></div>
                            </div>
                            <div class="mt-2 font-mono small text-primary fw-bold" id="liveQRCountdown">
                                <i class="bi bi-clock-history me-1"></i>Expires in: <span id="liveQRSeconds">60</span>s
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm mt-2 px-3" onclick="refreshLiveToken()">
                                <i class="bi bi-arrow-repeat me-1"></i>Refresh QR
                            </button>
                        </div>

                        <!-- 6-Digit PIN Display Box -->
                        <div id="livePINBox" class="p-3 bg-dark text-white rounded-3 shadow-sm mb-3" style="display:none;">
                            <span class="badge bg-warning text-dark mb-2 fw-bold">6-Digit Temporary PIN</span>
                            <div class="d-flex justify-content-center align-items-center my-2" id="livePINContainer">
                                <span class="pin-display-box">-</span>
                                <span class="pin-display-box">-</span>
                                <span class="pin-display-box">-</span>
                                <span class="pin-display-box">-</span>
                                <span class="pin-display-box">-</span>
                                <span class="pin-display-box">-</span>
                            </div>
                            <div class="font-mono small text-warning fw-semibold mt-2" id="livePINCountdown">
                                <i class="bi bi-clock-history me-1"></i>PIN expires in: <span id="livePINSeconds">60</span>s
                            </div>
                            <button type="button" class="btn btn-outline-light btn-sm mt-2 px-3" onclick="rotateLivePIN()">
                                <i class="bi bi-arrow-clockwise me-1"></i>Rotate PIN
                            </button>
                        </div>

                    </div>

                    <!-- Right: Live Attendees Feed -->
                    <div class="col-md-6">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-dark"><i class="bi bi-person-check me-1"></i>Live Attendees Feed</span>
                            <span class="badge bg-success-subtle text-success small">Real-time GPS Verified</span>
                        </div>
                        <div class="table-responsive rounded-3 border bg-white" style="max-height: 310px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.78rem;">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Student</th>
                                        <th>Method</th>
                                        <th>Distance</th>
                                        <th>Time</th>
                                    </tr>
                                </thead>
                                <tbody id="liveAttendeesBody">
                                    <tr><td colspan="4" class="text-center py-4 text-muted">Waiting for students to check in...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
            <div class="modal-footer bg-light border-0 rounded-bottom-4 d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                    Keep Active in Background
                </button>
                <button type="button" class="btn btn-danger btn-sm px-4 fw-bold shadow-xs" onclick="closeActiveLiveSession()">
                    <i class="bi bi-stop-circle-fill me-1"></i>Finalize & Close Period Attendance
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- MODAL 3: VIEW & MANUAL ATTENDANCE ROSTER (With Audit Trail)    -->
<!-- ============================================================== -->
<div class="modal fade" id="rosterModal" tabindex="-1" aria-labelledby="rosterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content shadow-lg border-0 rounded-4">
            <div class="modal-header bg-primary text-white border-0 rounded-top-4">
                <h5 class="modal-title fw-bold" id="rosterModalLabel">
                    <i class="bi bi-person-lines-fill me-2"></i>Class Attendance Roster
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                
                <!-- Session Context Info -->
                <div class="d-flex flex-wrap justify-content-between align-items-center bg-light p-3 rounded-3 mb-3 border">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark" id="rosterSubjectName">Subject</h6>
                        <small class="text-muted" id="rosterMetaText">Section • Classroom</small>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-success btn-sm" onclick="markAllRoster('Present')">
                            <i class="bi bi-check-all me-1"></i>Mark All Present
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="markAllRoster('Absent')">
                            <i class="bi bi-x-circle me-1"></i>Mark All Absent
                        </button>
                    </div>
                </div>

                <!-- Post-Finalization Notice & Mandatory Audit Reason (Requirement 3 & 5) -->
                <div id="auditReasonBox" class="alert alert-warning border border-warning shadow-xs mb-3" style="display:none;">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-shield-exclamation text-warning fs-5"></i>
                        <strong class="text-dark">Attendance Already Finalized – Audit Trail Required</strong>
                    </div>
                    <p class="small text-muted mb-2">
                        This session is completed. As per institutional security regulations, any change to finalized records requires a documented reason that will be permanently logged in the audit trail.
                    </p>
                    <label class="form-label small fw-bold text-dark">Reason / Justification for Change *</label>
                    <textarea class="form-control form-control-sm" id="rosterAuditReason" rows="2" placeholder="e.g. Approved medical certificate submitted, student attendance verified via roll call..."></textarea>
                </div>

                <!-- Students Roster Table -->
                <div class="table-responsive border rounded-3 bg-white">
                    <table class="table table-hover align-middle mb-0" id="rosterTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Student Details</th>
                                <th>Attendance Status</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody id="rosterTableBody">
                            <tr><td colspan="4" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2 text-primary"></div>Loading class roster...</td></tr>
                        </tbody>
                    </table>
                </div>

            </div>
            <div class="modal-footer bg-light border-0 rounded-bottom-4 d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary btn-sm px-4 fw-bold shadow-xs" onclick="saveRosterChanges(false)">
                        <i class="bi bi-save me-1"></i>Save Attendance
                    </button>
                    <button type="button" class="btn btn-success btn-sm px-4 fw-bold shadow-xs" onclick="saveRosterChanges(true)">
                        <i class="bi bi-check-circle-fill me-1"></i>Save & Finalize Session
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Global State
let currentActiveSessionId = null;
let currentRosterSessionId = null;
let isCurrentRosterFinalized = false;
let liveConsoleInterval = null;
let liveCountdownInterval = null;
let qrInstance = null;
let currentMethod = 'QR';

// Date picker change
function onDateSelected(val) {
    if (val) {
        window.location.href = `?date=${val}`;
    }
}

// Live Clock Updater
setInterval(() => {
    const clock = document.getElementById('liveClock');
    if (clock) {
        const d = new Date();
        clock.textContent = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    }
}, 1000);

// Open Start Attendance Modal
function openStartModal(sessionId, periodNum, subjectName, subjectCode, sectionName, classroomName, timings) {
    document.getElementById('modalSessionId').value = sessionId;
    document.getElementById('modalPeriodNum').textContent = `Period ${periodNum}`;
    document.getElementById('modalPeriodTiming').textContent = timings;
    document.getElementById('modalSubjectName').textContent = `${subjectCode} - ${subjectName}`;
    document.getElementById('modalSectionName').textContent = sectionName;
    document.getElementById('modalClassroomName').textContent = classroomName;
    
    selectMethod('QR');
    const modal = new bootstrap.Modal(document.getElementById('startPeriodModal'));
    modal.show();
}

function selectMethod(method) {
    currentMethod = method;
    ['QR', 'PIN', 'QR_PIN', 'MANUAL'].forEach(m => {
        const card = document.getElementById(`cardMethod${m}`);
        if (!card) return;
        const radio = card.querySelector('input[type="radio"]');
        if (m === method) {
            card.classList.add('border-primary', 'bg-primary-subtle');
            radio.checked = true;
        } else {
            card.classList.remove('border-primary', 'bg-primary-subtle');
            radio.checked = false;
        }
    });

    // Hide expiration option for manual mode
    const expGroup = document.getElementById('expirationSettingGroup');
    if (expGroup) {
        expGroup.style.display = (method === 'MANUAL') ? 'none' : 'block';
    }
}

// Submit Start Period
async function submitStartPeriod(e) {
    e.preventDefault();
    const sessionId = document.getElementById('modalSessionId').value;
    const expiration = document.getElementById('modalExpiration').value;
    const btn = document.getElementById('btnSubmitStart');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Starting...';

    try {
        const res = await fetch('/edu/api/attendance/start-period.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id: sessionId,
                attendance_method: currentMethod,
                expiration_seconds: parseInt(expiration, 10)
            })
        });
        const data = await res.json();
        if (!data.success) {
            alert(data.message || 'Failed to start attendance.');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-play-circle-fill me-2"></i>Open Attendance Session';
            return;
        }

        // Close start modal
        const startModalEl = document.getElementById('startPeriodModal');
        const startModal = bootstrap.Modal.getInstance(startModalEl);
        if (startModal) startModal.hide();

        if (currentMethod === 'MANUAL') {
            // Open roster modal immediately for roll call
            openRosterModal(sessionId, false);
        } else {
            // Open Live Telemetry Console
            openLiveConsole(sessionId, data.data);
        }

    } catch (err) {
        alert('Error connecting to attendance server: ' + err.message);
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-play-circle-fill me-2"></i>Open Attendance Session';
    }
}

// Open Active Live Telemetry Console
async function openLiveConsole(sessionId, initialData = null) {
    currentActiveSessionId = sessionId;
    const modalEl = document.getElementById('liveConsoleModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();

    if (initialData) {
        renderLiveConsoleData(initialData);
    } else {
        await pollLiveStatus();
    }

    // Start live polling every 3 seconds
    clearInterval(liveConsoleInterval);
    liveConsoleInterval = setInterval(pollLiveStatus, 3000);
}

// Clean up intervals when modal closes
document.getElementById('liveConsoleModal').addEventListener('hidden.bs.modal', () => {
    clearInterval(liveConsoleInterval);
    clearInterval(liveCountdownInterval);
    window.location.reload(); // Refresh dashboard to show up-to-date counters
});

async function pollLiveStatus() {
    if (!currentActiveSessionId) return;
    try {
        const res = await fetch(`/edu/api/attendance/status.php?session_id=${currentActiveSessionId}`);
        const data = await res.json();
        if (data.success && data.data) {
            renderLiveConsoleData(data.data);
        }
    } catch (err) {
        console.error('Polling error', err);
    }
}

function renderLiveConsoleData(data) {
    document.getElementById('liveCountPresent').textContent = data.students_present || 0;
    document.getElementById('liveCountPending').textContent = data.students_pending || 0;
    document.getElementById('liveCountTotal').textContent = data.total_students || 0;

    const method = data.attendance_method || 'QR';
    const qrBox = document.getElementById('liveQRBox');
    const pinBox = document.getElementById('livePINBox');

    // Handle QR display
    if (method === 'QR' || method === 'QR_PIN') {
        qrBox.style.display = 'block';
        const qrContainer = document.getElementById('liveQRContainer');
        qrContainer.innerHTML = '';
        if (typeof QRCode !== 'undefined' && data.token) {
            new QRCode(qrContainer, {
                text: data.qr_payload || data.token,
                width: 200,
                height: 200,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        }
        startCountdown('liveQRSeconds', data.qr_seconds_remaining || data.expiration_seconds || 60);
    } else {
        qrBox.style.display = 'none';
    }

    // Handle PIN display
    if (method === 'PIN' || method === 'QR_PIN') {
        pinBox.style.display = 'block';
        const pinCode = data.pin_code || '------';
        const pinContainer = document.getElementById('livePINContainer');
        pinContainer.innerHTML = '';
        for (let i = 0; i < 6; i++) {
            const ch = pinCode[i] || '-';
            const span = document.createElement('span');
            span.className = 'pin-display-box';
            span.textContent = ch;
            pinContainer.appendChild(span);
        }
        startCountdown('livePINSeconds', data.pin_seconds_remaining || data.expiration_seconds || 60);
    } else {
        pinBox.style.display = 'none';
    }

    // Render Attendees table
    const tbody = document.getElementById('liveAttendeesBody');
    if (data.attendees && data.attendees.length > 0) {
        tbody.innerHTML = data.attendees.map(a => `
            <tr>
                <td><strong>${escapeHtml(a.student_name)}</strong><br><span class="text-muted font-mono" style="font-size:0.7rem;">${escapeHtml(a.register_number)}</span></td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(a.attendance_method || 'QR')}</span></td>
                <td><span class="badge bg-success-subtle text-success">${Math.round(a.distance_meters || 0)}m</span></td>
                <td class="font-mono">${escapeHtml(a.marked_at_formatted || a.time || '')}</td>
            </tr>
        `).join('');
    } else {
        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2 text-primary"></div>Waiting for students to check in...</td></tr>';
    }
}

function startCountdown(elementId, seconds) {
    let rem = parseInt(seconds, 10);
    const el = document.getElementById(elementId);
    if (!el) return;
    el.textContent = rem;

    clearInterval(liveCountdownInterval);
    liveCountdownInterval = setInterval(() => {
        rem--;
        if (rem <= 0) {
            el.textContent = '0';
            clearInterval(liveCountdownInterval);
            pollLiveStatus(); // Auto-refresh when expired
        } else {
            el.textContent = rem;
        }
    }, 1000);
}

async function refreshLiveToken() {
    if (!currentActiveSessionId) return;
    try {
        const res = await fetch('/edu/api/attendance/refresh-token.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: currentActiveSessionId })
        });
        const d = await res.json();
        if (d.success && d.data) {
            renderLiveConsoleData(d.data);
        }
    } catch (e) {
        console.error('Refresh token failed', e);
    }
}

async function rotateLivePIN() {
    if (!currentActiveSessionId) return;
    try {
        const res = await fetch('/edu/api/attendance/rotate-pin.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: currentActiveSessionId })
        });
        const d = await res.json();
        if (d.success && d.data) {
            renderLiveConsoleData(d.data);
        }
    } catch (e) {
        console.error('Rotate PIN failed', e);
    }
}

// Close session prompt from list
function promptCloseSession(sessionId, label) {
    if (confirm(`Are you sure you want to conclude and close attendance for ${label}? Once closed, the session will be finalized.`)) {
        closeSessionDirect(sessionId);
    }
}

async function closeActiveLiveSession() {
    if (!currentActiveSessionId) return;
    if (confirm('Conclude and finalize this period attendance session?')) {
        await closeSessionDirect(currentActiveSessionId);
        const modalEl = document.getElementById('liveConsoleModal');
        const modal = bootstrap.Modal.getInstance(modalEl);
        if (modal) modal.hide();
        window.location.reload();
    }
}

async function closeSessionDirect(sessionId) {
    try {
        const res = await fetch('/edu/api/attendance/close-period.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: sessionId })
        });
        const d = await res.json();
        if (d.success) {
            window.location.reload();
        } else {
            alert(d.message || 'Failed to close session.');
        }
    } catch (e) {
        alert('Error closing session: ' + e.message);
    }
}

// Open Roster Modal for View / Manual Attendance
async function openRosterModal(sessionId, isFinalized) {
    currentRosterSessionId = sessionId;
    isCurrentRosterFinalized = isFinalized;

    const modalEl = document.getElementById('rosterModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();

    const auditBox = document.getElementById('auditReasonBox');
    const reasonInput = document.getElementById('rosterAuditReason');
    if (isFinalized) {
        auditBox.style.display = 'block';
        reasonInput.value = '';
    } else {
        auditBox.style.display = 'none';
        reasonInput.value = '';
    }

    const tbody = document.getElementById('rosterTableBody');
    tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2 text-primary"></div>Loading class roster...</td></tr>';

    try {
        const res = await fetch(`/edu/api/attendance/roster.php?session_id=${sessionId}`);
        const data = await res.json();
        if (!data.success) {
            tbody.innerHTML = `<tr><td colspan="4" class="text-danger text-center py-3">${escapeHtml(data.message)}</td></tr>`;
            return;
        }

        const sess = data.data.session;
        document.getElementById('rosterSubjectName').textContent = sess.subject_name;
        document.getElementById('rosterMetaText').textContent = `${sess.section_name} • ${sess.classroom_name} • ${sess.start_time} - ${sess.end_time}`;

        const roster = data.data.roster;
        if (!roster || roster.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted">No students currently enrolled in this section.</td></tr>';
            return;
        }

        tbody.innerHTML = roster.map((s, idx) => {
            const currentStatus = (s.marked_status || 'Present').toUpperCase();
            return `
                <tr data-student-id="${s.student_id}">
                    <td>${idx + 1}</td>
                    <td>
                        <strong class="text-dark">${escapeHtml(s.name)}</strong>
                        <div class="text-muted font-mono" style="font-size:0.75rem;">${escapeHtml(s.register_number)}</div>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm" role="group">
                            <input type="radio" class="btn-check" name="status_${s.student_id}" id="st_pres_${s.student_id}" value="Present" ${currentStatus === 'PRESENT' ? 'checked' : ''}>
                            <label class="btn btn-outline-success" for="st_pres_${s.student_id}">Present</label>

                            <input type="radio" class="btn-check" name="status_${s.student_id}" id="st_abs_${s.student_id}" value="Absent" ${currentStatus === 'ABSENT' ? 'checked' : ''}>
                            <label class="btn btn-outline-danger" for="st_abs_${s.student_id}">Absent</label>

                            <input type="radio" class="btn-check" name="status_${s.student_id}" id="st_late_${s.student_id}" value="Late" ${currentStatus === 'LATE' ? 'checked' : ''}>
                            <label class="btn btn-outline-warning" for="st_late_${s.student_id}">Late</label>

                            <input type="radio" class="btn-check" name="status_${s.student_id}" id="st_exc_${s.student_id}" value="Excused" ${currentStatus === 'EXCUSED' ? 'checked' : ''}>
                            <label class="btn btn-outline-info" for="st_exc_${s.student_id}">Excused</label>
                        </div>
                    </td>
                    <td>
                        <input type="text" class="form-control form-control-sm student-remarks" placeholder="Optional remark" value="${escapeHtml(s.remarks || '')}">
                    </td>
                </tr>
            `;
        }).join('');

    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="4" class="text-danger text-center py-3">Error: ${escapeHtml(e.message)}</td></tr>`;
    }
}

function markAllRoster(status) {
    const rows = document.querySelectorAll('#rosterTableBody tr[data-student-id]');
    rows.forEach(r => {
        const studentId = r.getAttribute('data-student-id');
        const radio = r.querySelector(`input[name="status_${studentId}"][value="${status}"]`);
        if (radio) radio.checked = true;
    });
}

async function saveRosterChanges(finalize = false) {
    if (!currentRosterSessionId) return;

    const reason = document.getElementById('rosterAuditReason').value.trim();
    if (isCurrentRosterFinalized && !reason) {
        alert('Audit Requirement: A reason for modifying finalized attendance is mandatory. Please enter a justification.');
        document.getElementById('rosterAuditReason').focus();
        return;
    }

    const rows = document.querySelectorAll('#rosterTableBody tr[data-student-id]');
    const records = [];
    rows.forEach(r => {
        const studentId = parseInt(r.getAttribute('data-student-id'), 10);
        const selRadio = r.querySelector(`input[name="status_${studentId}"]:checked`);
        const status = selRadio ? selRadio.value : 'Present';
        const remarks = r.querySelector('.student-remarks').value.trim();
        records.push({ student_id: studentId, status: status, remarks: remarks });
    });

    try {
        const res = await fetch('/edu/api/attendance/manual-mark.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id: currentRosterSessionId,
                records: records,
                reason: reason,
                finalize: finalize
            })
        });
        const data = await res.json();
        if (data.success) {
            alert(data.message || 'Attendance saved successfully.');
            const modalEl = document.getElementById('rosterModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            window.location.reload();
        } else {
            alert(data.message || 'Failed to save attendance.');
        }
    } catch (e) {
        alert('Error saving roster attendance: ' + e.message);
    }
}

// Load historical verification logs tab
async function loadHistoricalLogs() {
    const tbody = document.getElementById('historyTableBody');
    tbody.innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2 text-primary"></div>Loading records...</td></tr>';

    const d = document.getElementById('hist_date').value;
    const sub = document.getElementById('hist_subject').value;
    const sec = document.getElementById('hist_section').value;

    let url = `/edu/api/attendance/sessions.php?action=records&date=${d}`;
    if (sub) url += `&subject_id=${sub}`;
    if (sec) url += `&section_id=${sec}`;

    try {
        const res = await fetch(url);
        const data = await res.json();
        const records = data.data?.records || data.records || [];

        if (records.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center py-4 text-muted">No attendance logs found matching the filter criteria.</td></tr>';
            return;
        }

        tbody.innerHTML = records.map((r, i) => `
            <tr>
                <td>${i + 1}</td>
                <td><strong>${escapeHtml(r.student_name || 'Student')}</strong></td>
                <td class="font-mono">${escapeHtml(r.register_number || '-')}</td>
                <td>${escapeHtml(r.subject_name || '-')}</td>
                <td>${escapeHtml(r.section_name || '-')}</td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(r.verification_method || r.attendance_method || 'QR')}</span></td>
                <td><span class="badge bg-success-subtle text-success">${Math.round(r.distance_meters || 0)}m</span></td>
                <td><span class="badge ${r.status === 'Present' ? 'bg-success' : 'bg-danger'}">${escapeHtml(r.status || 'Present')}</span></td>
                <td class="font-mono">${escapeHtml(r.marked_at || '')}</td>
                <td class="text-muted small">${escapeHtml(r.remarks || 'Standard')}</td>
            </tr>
        `).join('');
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="10" class="text-danger text-center py-3">Error loading logs: ${escapeHtml(err.message)}</td></tr>`;
    }
}

// Load history when tab is clicked
document.getElementById('tab-history-btn').addEventListener('shown.bs.tab', () => {
    loadHistoricalLogs();
});

function exportCurrentCSV() {
    window.location.href = `/edu/api/reports/export-csv.php?type=attendance&date=${document.getElementById('dayPicker').value}`;
}

function exportPDF() {
    window.print();
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
