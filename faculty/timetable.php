<?php
/**
 * EduSync Staff/Faculty Timetable
 * Strictly restricted to assigned teaching periods for the logged-in staff member.
 * Features:
 * - Weekly schedule & Daily agenda views
 * - Highlight current & upcoming teaching periods
 * - Quick attendance launch
 * - Free periods display
 * - Zero access to all-class timetables or other instructors
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../middleware/role.php';
$user = requireAnyRole(['Faculty', 'Admin']);

$pageTitle = 'Faculty Timetable';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../services/TimetableService.php';

$db = getDBConnection();

if ($user['role_name'] === 'Faculty') {
    $facultyId    = (int)($user['faculty_id'] ?? 0);
    $facultyName  = $user['profile']['name'] ?? 'Faculty Member';
    $facultyEmpId = $user['profile']['employee_id'] ?? 'EMP101';
    $facultyDept  = $user['profile']['department_name'] ?? 'Computer Science and Engineering';
    $facultyDesig = $user['profile']['designation'] ?? 'Professor';
} else {
    // Admin viewing faculty timetable perspective (defaults to Faculty ID 1)
    $facultyId = isset($_GET['faculty_id']) ? (int)$_GET['faculty_id'] : 1;
    $fStmt = $db->prepare("SELECT f.*, d.name as department_name FROM faculty f JOIN departments d ON f.department_id = d.id WHERE f.id = ?");
    $fStmt->execute([$facultyId]);
    $fRow = $fStmt->fetch();
    $facultyName  = $fRow['name'] ?? 'Dr. Alan Turing';
    $facultyEmpId = $fRow['employee_id'] ?? 'EMP101';
    $facultyDept  = $fRow['department_name'] ?? 'Computer Science and Engineering';
    $facultyDesig = $fRow['designation'] ?? 'Professor & Head of Computing';
}

// 1. Fetch ONLY periods assigned to this faculty member
$filters = ['faculty_id' => $facultyId];
$facultyClasses = TimetableService::listEntries($filters);
$upcomingData   = TimetableService::getUpcomingClasses('Faculty', $facultyId);
$weeklyGrid     = TimetableService::getWeeklyGrid(['faculty_id' => $facultyId]);

$today = date('l');
$nowTime = date('H:i:s');
$currentClass = $upcomingData['current_class'];
$nextClass    = $upcomingData['next_class'];
$todayClasses = $upcomingData['today_classes'];

$periods = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC")->fetchAll();
$totalTeachingPeriods = count($facultyClasses);
?>

<style>
/* Modern Staff Timetable Styles */
.faculty-tt-header {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1.5rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.tt-grid-wrapper {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
    overflow: hidden;
}
.fac-grid-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
}
.fac-grid-table thead th:not(.fac-period-col),
.fac-grid-table tbody td:not(.fac-period-label) {
    min-width: 150px;
}
.fac-grid-table thead th {
    background: #1e293b;
    color: #ffffff;
    font-weight: 600;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    padding: 12px 10px;
    text-align: center;
    border-right: 1px solid rgba(255,255,255,0.1);
}
.fac-grid-table thead th.today-header {
    background: #2563eb;
    color: #ffffff;
}
.fac-grid-table thead th.today-header::after {
    content: "TODAY";
    display: block;
    font-size: 0.65rem;
    background: rgba(255,255,255,0.25);
    padding: 1px 6px;
    border-radius: 4px;
    margin-top: 2px;
    letter-spacing: 0.05em;
}
.fac-period-col {
    width: 130px;
    background: #0f172a;
}
.fac-period-label {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    padding: 14px 10px;
    text-align: center;
    vertical-align: middle;
}
.fac-period-num {
    font-size: 0.85rem;
    font-weight: 700;
    color: #1e293b;
}
.fac-period-time {
    font-size: 0.75rem;
    color: #64748b;
    font-family: monospace;
}
.fac-grid-cell {
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    padding: 8px;
    vertical-align: top;
    min-height: 110px;
    background: #ffffff;
    transition: background-color 0.15s;
}
.fac-grid-cell.today-cell {
    background: #f8fbff;
}
.fac-grid-cell:last-child {
    border-right: none;
}

/* Teaching Period Card */
.teaching-card {
    background: #ffffff;
    border: 1px solid #bfdbfe;
    border-left: 4px solid #2563eb;
    border-radius: 8px;
    padding: 8px 10px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: transform 0.15s, box-shadow 0.15s;
    height: 100%;
}
.teaching-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(37,99,235,0.15);
}
.teaching-card.is-current-teaching {
    border: 2px solid #2563eb !important;
    border-left: 5px solid #2563eb !important;
    background: #f0f7ff !important;
    box-shadow: 0 0 12px rgba(37, 99, 235, 0.25) !important;
}
.teaching-card.is-upcoming-teaching {
    border-color: #38bdf8 !important;
    background: #f0f9ff !important;
}

.badge-live-pulse {
    background: #ef4444;
    color: #ffffff;
    font-size: 0.65rem;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
    animation: livePulse 1.8s infinite;
}
@keyframes livePulse {
    0% { opacity: 1; }
    50% { opacity: 0.5; }
    100% { opacity: 1; }
}

.fac-break-cell {
    background: #fffbeb !important;
    color: #92400e;
    font-weight: 600;
    font-size: 0.8rem;
    text-align: center;
    vertical-align: middle;
    letter-spacing: 0.05em;
    padding: 10px !important;
    border-bottom: 1px solid #fde68a !important;
}
.fac-free-period {
    color: #94a3b8;
    font-size: 0.75rem;
    text-align: center;
    padding: 18px 4px;
    border-radius: 6px;
    background: #fafafa;
    border: 1px dashed #e2e8f0;
}
</style>

<!-- Header & Staff Context -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm no-print">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                <h3 class="fw-bold text-dark mb-0">My Teaching Timetable</h3>
                <span class="badge bg-primary-subtle text-primary fw-bold">Staff Portal</span>
                <span class="badge bg-light text-dark border font-mono">ID: <?= htmlspecialchars($facultyEmpId) ?></span>
            </div>
            <p class="text-muted small mb-0">
                Instructor: <strong><?= htmlspecialchars($facultyName) ?></strong> &bull; 
                <?= htmlspecialchars($facultyDesig) ?> &bull; 
                Department of <?= htmlspecialchars($facultyDept) ?>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-primary-subtle text-primary py-2 px-3 fw-bold">
                <i class="bi bi-clock-history me-1"></i><?= $totalTeachingPeriods ?> Teaching Periods Scheduled
            </span>
            <span class="badge bg-light text-primary border py-2 px-3 fw-bold">
                <i class="bi bi-calendar3 me-1"></i>Today is <?= $today ?>
            </span>
            <button class="btn btn-outline-dark btn-sm px-3 fw-semibold shadow-sm" onclick="window.print();">
                <i class="bi bi-printer-fill me-1"></i>Print Schedule
            </button>
        </div>
    </div>
</div>

<!-- Telemetry: Current Period & Next Upcoming Period -->
<?php if ($currentClass || $nextClass): ?>
    <div class="row g-3 mb-4 no-print">
        <?php if ($currentClass): ?>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm p-3 bg-white" style="border-left: 5px solid #2563eb !important;">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge-live-pulse"><i class="bi bi-broadcast me-1"></i>CURRENT TEACHING PERIOD</span>
                        <span class="badge bg-primary-subtle text-primary fw-bold"><?= htmlspecialchars($currentClass['room_number'] ?? 'Room') ?></span>
                    </div>
                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($currentClass['subject_name']) ?></h5>
                    <div class="small text-muted mb-2">
                        <strong><?= htmlspecialchars($currentClass['section_name']) ?></strong> &bull; 
                        Timing: <strong><?= substr($currentClass['start_time'], 0, 5) ?> - <?= substr($currentClass['end_time'], 0, 5) ?></strong>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="/edu/faculty/start-classroom.php?timetable_id=<?= $currentClass['id'] ?>" class="btn btn-dark btn-sm px-3 shadow-sm fw-semibold">
                            <i class="bi bi-terminal me-1"></i>Command Console
                        </a>
                        <a href="/edu/faculty/attendance.php?timetable_id=<?= $currentClass['id'] ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                            <i class="bi bi-qr-code me-1"></i>Take Attendance
                        </a>
                        <a href="/edu/faculty/presentation.php?timetable_id=<?= $currentClass['id'] ?>" class="btn btn-outline-primary btn-sm px-3 fw-semibold">
                            <i class="bi bi-display me-1"></i>Launch Presentation
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($nextClass): ?>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm p-3 bg-white" style="border-left: 5px solid #38bdf8 !important;">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-info-subtle text-info fw-bold"><i class="bi bi-clock me-1"></i>UPCOMING NEXT TODAY</span>
                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($nextClass['room_number'] ?? 'Room') ?></span>
                    </div>
                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($nextClass['subject_name']) ?></h5>
                    <div class="small text-muted mb-2">
                        <strong><?= htmlspecialchars($nextClass['section_name']) ?></strong> &bull; 
                        Starts at <strong><?= substr($nextClass['start_time'], 0, 5) ?></strong> (<?= substr($nextClass['start_time'], 0, 5) ?> - <?= substr($nextClass['end_time'], 0, 5) ?>)
                    </div>
                    <div>
                        <span class="badge bg-light text-secondary border">Prepare Lesson Materials</span>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($totalTeachingPeriods === 0): ?>
    <!-- Empty State: No Teaching Periods Assigned -->
    <div class="card card-custom p-5 text-center my-4 border-0 shadow-sm bg-white">
        <div class="mb-3 text-secondary">
            <i class="bi bi-calendar-x" style="font-size: 3.5rem;"></i>
        </div>
        <h4 class="fw-bold text-dark mb-2">No teaching periods assigned.</h4>
        <p class="text-muted mx-auto mb-0" style="max-width: 500px;">
            You currently do not have any teaching periods scheduled for this academic semester. 
            When periods are allocated by the academic administration, your weekly teaching schedule will appear here.
        </p>
    </div>
<?php else: ?>

    <!-- View Mode Switcher -->
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2 no-print">
        <ul class="nav nav-pills gap-1" id="staffViewNav" role="tablist">
            <li class="nav-item">
                <button class="nav-link active px-3 py-2 fw-semibold" id="tab-staff-week-btn" onclick="switchStaffTab('weekly')">
                    <i class="bi bi-calendar-week me-1"></i>Weekly Schedule
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link px-3 py-2 fw-semibold" id="tab-staff-today-btn" onclick="switchStaffTab('today')">
                    <i class="bi bi-calendar2-day me-1"></i>Today's Agenda (<?= count($todayClasses) ?> Today)
                </button>
            </li>
        </ul>
        <div class="small text-muted">
            Displaying only periods assigned to: <strong><?= htmlspecialchars($facultyName) ?></strong>
        </div>
    </div>

    <!-- 1. WEEKLY TEACHING SCHEDULE GRID -->
    <div id="staffWeeklyWrapper" class="tt-grid-wrapper mb-4">
        <div class="table-responsive">
            <table class="fac-grid-table">
                <thead>
                    <tr>
                        <th class="fac-period-col">Periods</th>
                        <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $d): ?>
                            <th class="<?= ($d === $today) ? 'today-header' : '' ?>">
                                <?= $d ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                    $grid = $weeklyGrid['grid'] ?? [];

                    foreach ($periods as $p): 
                        $pNum = (int)$p['period_number'];
                        $isBreak = (int)$p['is_break'] === 1;
                        $timeStr = substr($p['start_time'], 0, 5) . ' - ' . substr($p['end_time'], 0, 5);

                        if ($isBreak): 
                    ?>
                        <tr>
                            <td class="fac-period-label">
                                <div class="fac-period-num text-warning"><i class="bi bi-cup-hot-fill me-1"></i><?= htmlspecialchars($p['period_name']) ?></div>
                                <div class="fac-period-time"><?= $timeStr ?></div>
                            </td>
                            <td colspan="6" class="fac-break-cell">
                                <i class="bi bi-cup-hot-fill me-2"></i><?= strtoupper(htmlspecialchars($p['period_name'])) ?> (<?= $timeStr ?>)
                            </td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td class="fac-period-label">
                                <div class="fac-period-num"><?= htmlspecialchars($p['period_name']) ?></div>
                                <div class="fac-period-time"><?= $timeStr ?></div>
                            </td>
                            <?php foreach ($days as $d): 
                                $slots = $grid[$d][$pNum]['classes'] ?? [];
                                $isTodayCol = ($d === $today);
                            ?>
                                <td class="fac-grid-cell <?= $isTodayCol ? 'today-cell' : '' ?>">
                                    <?php if (!empty($slots)): ?>
                                        <?php foreach ($slots as $s): 
                                            $isLive = ($d === $today && $nowTime >= $s['start_time'] && $nowTime <= $s['end_time']);
                                        ?>
                                            <div class="teaching-card <?= $isLive ? 'is-current-teaching' : '' ?>">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="badge bg-primary text-white fw-bold font-mono">P<?= $pNum ?></span>
                                                    <?php if ($isLive): ?>
                                                        <span class="badge-live-pulse"><i class="bi bi-record-circle me-1"></i>TEACHING NOW</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-dark border font-mono small"><?= htmlspecialchars($s['room_number'] ?? 'Room') ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="fw-bold text-dark small mb-1 lh-sm" title="<?= htmlspecialchars($s['subject_name']) ?>">
                                                    <?= htmlspecialchars($s['subject_name']) ?>
                                                </div>
                                                <div class="small text-muted d-flex flex-column gap-1" style="font-size: 0.72rem;">
                                                    <div class="fw-semibold text-primary">
                                                        <i class="bi bi-people-fill me-1"></i><?= htmlspecialchars($s['section_name']) ?>
                                                    </div>
                                                    <div>
                                                        <i class="bi bi-clock text-secondary me-1"></i><?= substr($s['start_time'], 0, 5) ?> - <?= substr($s['end_time'], 0, 5) ?>
                                                    </div>
                                                </div>
                                                <div class="mt-2 pt-1 border-top d-flex justify-content-end gap-1">
                                                    <a href="/edu/faculty/attendance.php?timetable_id=<?= $s['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.7rem;" title="Start Attendance">
                                                        <i class="bi bi-qr-code me-1"></i>Attendance
                                                    </a>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="fac-free-period">
                                            <span>Free Period</span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endif; endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 2. DAILY TEACHING AGENDA (Today View) -->
    <div id="staffTodayWrapper" class="mb-4" style="display: none;">
        <div class="card card-custom p-4 border-0 shadow-sm bg-white">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-calendar2-day text-primary"></i>Today's Teaching Agenda (<?= $today ?>)
                </h5>
                <button class="btn btn-sm btn-outline-primary" onclick="switchStaffTab('weekly')">
                    <i class="bi bi-arrow-left me-1"></i>Back to Weekly Schedule
                </button>
            </div>

            <?php if (empty($todayClasses)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-check2-circle fs-1 text-success mb-2 d-block"></i>
                    <h6 class="fw-bold text-dark">No teaching periods scheduled for today.</h6>
                    <p class="small text-muted mb-0">Use this time for student office hours, research, and lesson preparation.</p>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($todayClasses as $c): 
                        $isLive = ($nowTime >= $c['start_time'] && $nowTime <= $c['end_time']);
                    ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="card h-100 border p-3 <?= $isLive ? 'border-primary shadow' : 'border-light-subtle shadow-sm' ?>" style="<?= $isLive ? 'background: #f0f7ff; border-left: 5px solid #2563eb !important;' : '' ?>">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="badge bg-primary text-white fw-bold">Period <?= $c['period_number'] ?></span>
                                    <div>
                                        <?php if ($isLive): ?><span class="badge-live-pulse me-1">LIVE NOW</span><?php endif; ?>
                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($c['room_number'] ?? 'Room') ?></span>
                                    </div>
                                </div>
                                <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($c['subject_name']) ?></h6>
                                <div class="small text-primary fw-semibold mb-2">
                                    <i class="bi bi-people-fill me-1"></i>Class Section: <?= htmlspecialchars($c['section_name']) ?>
                                </div>
                                <div class="small text-muted mb-3">
                                    <i class="bi bi-clock me-1 text-secondary"></i>Timing: <strong><?= substr($c['start_time'], 0, 5) ?> - <?= substr($c['end_time'], 0, 5) ?></strong>
                                </div>
                                <div class="mt-auto pt-2 border-top d-flex gap-2">
                                    <a href="/edu/faculty/attendance.php?timetable_id=<?= $c['id'] ?>" class="btn btn-primary btn-sm flex-fill fw-semibold">
                                        <i class="bi bi-qr-code me-1"></i>Attendance
                                    </a>
                                    <a href="/edu/faculty/presentation.php?timetable_id=<?= $c['id'] ?>" class="btn btn-outline-primary btn-sm flex-fill fw-semibold">
                                        <i class="bi bi-display me-1"></i>Slides
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>

<script>
function switchStaffTab(target) {
    const weekWrap  = document.getElementById('staffWeeklyWrapper');
    const todayWrap = document.getElementById('staffTodayWrapper');
    const weekBtn   = document.getElementById('tab-staff-week-btn');
    const todayBtn  = document.getElementById('tab-staff-today-btn');

    if (target === 'weekly') {
        if (weekWrap) weekWrap.style.display = 'block';
        if (todayWrap) todayWrap.style.display = 'none';
        if (weekBtn) weekBtn.classList.add('active');
        if (todayBtn) todayBtn.classList.remove('active');
    } else {
        if (weekWrap) weekWrap.style.display = 'none';
        if (todayWrap) todayWrap.style.display = 'block';
        if (weekBtn) weekBtn.classList.remove('active');
        if (todayBtn) todayBtn.classList.add('active');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
