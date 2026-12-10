<?php
/**
 * EduSync Student Timetable Schedule
 * Strictly restricted to enrolled class & section.
 * Modern, responsive weekly & daily schedule with current day/period highlight,
 * break cards, and publication notice.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../middleware/role.php';
$user = requireRole('Student');

$pageTitle = 'My Class Timetable';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../services/TimetableService.php';

$studentId      = (int)($user['student_id'] ?? 0);
$studentProfile = $user['profile'] ?? [];
$sectionId      = (int)($studentProfile['section_id'] ?? 1);
$departmentId   = (int)($studentProfile['department_id'] ?? 1);
$semesterId     = (int)($studentProfile['semester_id'] ?? 5);
$academicYearId = (int)($studentProfile['academic_year_id'] ?? 2);

$db = getDBConnection();

// Fetch section metadata
$secStmt = $db->prepare("SELECT s.*, d.name as dept_name, d.code as dept_code,
                                 COALESCE(c.name, CONCAT('B.E ', d.name)) as class_name
                          FROM sections s 
                          JOIN departments d ON s.department_id = d.id 
                          LEFT JOIN classes c ON (s.class_id = c.id OR s.department_id = c.department_id)
                          WHERE s.id = ?");
$secStmt->execute([$sectionId]);
$currentSec = $secStmt->fetch();
$currentSecName = $currentSec['name'] ?? 'CSE-A';
$className = $currentSec['class_name'] ?? 'B.E Computer Science and Engineering';

// Check if class timetable is published
$pubStmt = $db->prepare("SELECT COALESCE(MIN(is_published), 1) FROM timetables WHERE section_id = ? AND status != 'cancelled'");
$pubStmt->execute([$sectionId]);
$pubVal = $pubStmt->fetchColumn();
$isPublished = ($pubVal !== false && $pubVal !== null) ? (int)$pubVal : 1;

// Fetch timetable entries for this student's section only
$entries = [];
$weeklyGrid = [];
$todayClasses = [];
$currentClass = null;
$nextClass = null;

if ($isPublished) {
    $filters = [
        'section_id'       => $sectionId,
        'department_id'    => $departmentId,
        'semester_id'      => $semesterId,
        'academic_year_id' => $academicYearId
    ];
    $entries = TimetableService::listEntries($filters);
    $upcomingData = TimetableService::getUpcomingClasses('Student', $studentId);
    $weeklyGrid = TimetableService::getWeeklyGrid(['section_id' => $sectionId]);
    
    $currentClass = $upcomingData['current_class'];
    $nextClass    = $upcomingData['next_class'];
    $todayClasses = $upcomingData['today_classes'];
}

$today = date('l');
$nowTime = date('H:i:s');
$periods = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC")->fetchAll();

// Check for live presentation session
$actPresStmt = $db->prepare("SELECT ps.*, pf.title, sub.subject_name, fac.name as faculty_name 
                             FROM presentation_sessions ps
                             JOIN presentation_files pf ON ps.presentation_id = pf.id
                             JOIN subjects sub ON ps.subject_id = sub.id
                             JOIN faculty fac ON ps.faculty_id = fac.id
                             WHERE ps.section_id = ? AND ps.status IN ('active', 'paused')
                             ORDER BY ps.started_at DESC LIMIT 1");
$actPresStmt->execute([$sectionId]);
$livePresentation = $actPresStmt->fetch();
?>

<style>
/* Modern Student Timetable Styles */
.student-tt-header {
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
.student-grid-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
}
.student-grid-table thead th {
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
.student-grid-table thead th.today-header {
    background: #2563eb;
    color: #ffffff;
    position: relative;
}
.student-grid-table thead th.today-header::after {
    content: "TODAY";
    display: block;
    font-size: 0.65rem;
    background: rgba(255,255,255,0.25);
    padding: 1px 6px;
    border-radius: 4px;
    margin-top: 2px;
    letter-spacing: 0.05em;
}
.student-grid-table thead th.period-time-header {
    width: 130px;
    background: #0f172a;
}
.period-meta-cell {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    padding: 14px 10px;
    text-align: center;
    vertical-align: middle;
}
.period-meta-num {
    font-size: 0.85rem;
    font-weight: 700;
    color: #1e293b;
}
.period-meta-time {
    font-size: 0.75rem;
    color: #64748b;
    font-family: monospace;
}
.student-grid-cell {
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    padding: 8px;
    vertical-align: top;
    min-height: 100px;
    background: #ffffff;
    transition: background-color 0.15s;
}
.student-grid-cell.today-cell {
    background: #f8fbff;
}
.student-grid-cell:last-child {
    border-right: none;
}

/* Card for Scheduled Period */
.student-period-card {
    background: #ffffff;
    border: 1px solid #bfdbfe;
    border-left: 4px solid #2563eb;
    border-radius: 8px;
    padding: 8px 10px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: transform 0.15s, box-shadow 0.15s;
    height: 100%;
}
.student-period-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(37,99,235,0.12);
}
.student-period-card.is-live-now {
    border: 2px solid #2563eb !important;
    border-left: 5px solid #2563eb !important;
    background: #f0f7ff !important;
    box-shadow: 0 0 12px rgba(37, 99, 235, 0.25) !important;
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

/* Free Period & Break Indicators */
.free-period-box {
    color: #94a3b8;
    font-size: 0.75rem;
    text-align: center;
    padding: 18px 4px;
    border-radius: 6px;
    background: #fafafa;
    border: 1px dashed #e2e8f0;
}
.student-break-cell {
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

/* Day Tabs for Mobile / Tablet */
.day-pill-nav .nav-link {
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.85rem;
    padding: 6px 14px;
    color: #64748b;
    border: 1px solid #e2e8f0;
    background: #ffffff;
}
.day-pill-nav .nav-link.active {
    background: #2563eb;
    color: #ffffff;
    border-color: #2563eb;
}
</style>

<!-- Header & Student Context Banner -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm no-print">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                <h3 class="fw-bold text-dark mb-0">My Class Timetable</h3>
                <span class="badge bg-primary-subtle text-primary fw-bold">Student Schedule</span>
                <span class="badge bg-light text-dark border font-mono">Roll: <?= htmlspecialchars($studentProfile['register_number'] ?? 'REG2026001') ?></span>
            </div>
            <p class="text-muted small mb-0">
                <?= htmlspecialchars($className) ?> &bull; 
                Section <span class="badge bg-primary-subtle text-primary fw-bold"><?= htmlspecialchars($currentSecName) ?></span> &bull; 
                <?= htmlspecialchars($studentProfile['semester_name'] ?? ('Semester ' . $semesterId)) ?> &bull; 
                Academic Year <?= htmlspecialchars($studentProfile['academic_year_name'] ?? '2026-2027') ?>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-light text-primary border py-2 px-3 fw-bold">
                <i class="bi bi-calendar3 me-1 text-primary"></i>Today is <?= $today ?>
            </span>
            <button class="btn btn-outline-dark btn-sm px-3 fw-semibold shadow-sm" onclick="window.print();">
                <i class="bi bi-printer-fill me-1"></i>Print Timetable
            </button>
            <a href="<?= APP_BASE_PATH ?>/student/scan-attendance.php" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                <i class="bi bi-qr-code-scan me-1"></i>Scan Attendance
            </a>
        </div>
    </div>
</div>

<!-- Live Presentation Alert (if broadcasting now) -->
<?php if ($livePresentation): ?>
    <div class="card border-0 shadow-sm p-3 mb-4 text-white no-print" style="background: linear-gradient(135deg, #2563eb, #1d4ed8); border-radius: 12px;">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="bg-white text-primary rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                    <i class="bi bi-broadcast fs-4"></i>
                </div>
                <div>
                    <span class="badge bg-danger text-white mb-1"><i class="bi bi-circle-fill me-1 small"></i>Live Classroom Session</span>
                    <h5 class="fw-bold mb-0 text-white"><?= htmlspecialchars($livePresentation['title']) ?></h5>
                    <div class="small text-white-50"><?= htmlspecialchars($livePresentation['subject_name']) ?> &bull; Instructor: <?= htmlspecialchars($livePresentation['faculty_name']) ?></div>
                </div>
            </div>
            <a href="/student/classroom.php?session_id=<?= $livePresentation['id'] ?>" class="btn btn-light text-primary fw-bold btn-sm px-4 shadow">
                <i class="bi bi-display me-1"></i>Join Live Class
            </a>
        </div>
    </div>
<?php endif; ?>

<?php if (!$isPublished): ?>
    <!-- Timetable Not Published Notice -->
    <div class="card card-custom p-5 text-center my-4 border-0 shadow-sm bg-white">
        <div class="mb-3 text-warning">
            <i class="bi bi-clock-history" style="font-size: 3.5rem;"></i>
        </div>
        <h4 class="fw-bold text-dark mb-2">Timetable Under Preparation</h4>
        <p class="text-muted mx-auto mb-4" style="max-width: 550px;">
            The academic timetable for <strong>Section <?= htmlspecialchars($currentSecName) ?></strong> has not been published yet. 
            Your department administrator is finalizing the schedule. Please check back later or contact your department office.
        </p>
        <div>
            <button class="btn btn-primary btn-sm px-4 fw-semibold" onclick="location.reload();">
                <i class="bi bi-arrow-clockwise me-1"></i>Refresh Page
            </button>
        </div>
    </div>
<?php else: ?>

    <!-- View Modes / Day Switcher for Mobile & Tablet -->
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2 no-print">
        <ul class="nav nav-pills day-pill-nav gap-1" id="studentViewNav" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" id="tab-all-week-btn" onclick="switchStudentTab('weekly')">
                    <i class="bi bi-calendar-week me-1"></i>Full Week
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="tab-today-btn" onclick="switchStudentTab('today')">
                    <i class="bi bi-calendar-day me-1"></i>Today (<?= substr($today, 0, 3) ?>)
                </button>
            </li>
            <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $d): ?>
                <li class="nav-item d-none d-md-block">
                    <button class="nav-link <?= ($d === $today) ? 'text-primary fw-bold' : '' ?>" id="tab-day-<?= strtolower($d) ?>" onclick="switchStudentTab('<?= $d ?>')">
                        <?= substr($d, 0, 3) ?> <?= ($d === $today) ? '•' : '' ?>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="small text-muted">
            <span class="d-inline-block p-1 bg-primary rounded-circle me-1" style="width: 8px; height: 8px;"></span>
            Current Day: <strong><?= $today ?></strong>
        </div>
    </div>

    <!-- WEEKLY GRID TABLE (Days as Columns, Periods as Rows) -->
    <div id="studentWeeklyWrapper" class="tt-grid-wrapper mb-4">
        <div class="table-responsive">
            <table class="student-grid-table">
                <thead>
                    <tr>
                        <th class="period-time-header">Periods</th>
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
                            <td class="period-meta-cell">
                                <div class="period-meta-num text-warning"><i class="bi bi-cup-hot-fill me-1"></i><?= htmlspecialchars($p['period_name']) ?></div>
                                <div class="period-meta-time"><?= $timeStr ?></div>
                            </td>
                            <td colspan="6" class="student-break-cell">
                                <i class="bi bi-cup-hot-fill me-2"></i><?= strtoupper(htmlspecialchars($p['period_name'])) ?> (<?= $timeStr ?>)
                            </td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td class="period-meta-cell">
                                <div class="period-meta-num"><?= htmlspecialchars($p['period_name']) ?></div>
                                <div class="period-meta-time"><?= $timeStr ?></div>
                            </td>
                            <?php foreach ($days as $d): 
                                $slots = $grid[$d][$pNum]['classes'] ?? [];
                                $isTodayCol = ($d === $today);
                            ?>
                                <td class="student-grid-cell <?= $isTodayCol ? 'today-cell' : '' ?>">
                                    <?php if (!empty($slots)): ?>
                                        <?php foreach ($slots as $s): 
                                            // Check if ongoing right now
                                            $isLive = ($d === $today && $nowTime >= $s['start_time'] && $nowTime <= $s['end_time']);
                                        ?>
                                            <div class="student-period-card <?= $isLive ? 'is-live-now' : '' ?>">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="badge bg-primary-subtle text-primary fw-bold font-mono"><?= htmlspecialchars($s['subject_code']) ?></span>
                                                    <?php if ($isLive): ?>
                                                        <span class="badge-live-pulse"><i class="bi bi-record-circle me-1"></i>LIVE</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-dark border font-mono small"><?= htmlspecialchars($s['room_number'] ?? 'Hall') ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="fw-bold text-dark small mb-1 lh-sm" title="<?= htmlspecialchars($s['subject_name']) ?>">
                                                    <?= htmlspecialchars($s['subject_name']) ?>
                                                </div>
                                                <div class="small text-muted d-flex flex-column gap-1" style="font-size: 0.72rem;">
                                                    <div class="text-truncate">
                                                        <i class="bi bi-person text-secondary me-1"></i><?= htmlspecialchars($s['faculty_name']) ?>
                                                    </div>
                                                    <div>
                                                        <i class="bi bi-clock text-secondary me-1"></i><?= substr($s['start_time'], 0, 5) ?> - <?= substr($s['end_time'], 0, 5) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="free-period-box">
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

    <!-- DAILY ACCORDION / CARD VIEW (Shown when switching to Day view) -->
    <div id="studentDailyWrapper" class="mb-4" style="display: none;">
        <div class="card card-custom p-4 border-0 shadow-sm bg-white">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2" id="dailyViewTitle">
                    <i class="bi bi-calendar2-day text-primary"></i>Today's Class Schedule (<?= $today ?>)
                </h5>
                <button class="btn btn-sm btn-outline-primary" onclick="switchStudentTab('weekly')">
                    <i class="bi bi-arrow-left me-1"></i>Back to Full Week
                </button>
            </div>
            <div id="dailyCardsContainer" class="row g-3">
                <!-- Rendered dynamically -->
            </div>
        </div>
    </div>

<?php endif; ?>

<script>
const studentWeeklyData = <?= json_encode($weeklyGrid) ?>;
const studentPeriods    = <?= json_encode($periods) ?>;
const currentTodayDay   = '<?= $today ?>';
const currentTimeNow    = '<?= $nowTime ?>';

// Switch Between Full Week and Day Views
function switchStudentTab(target) {
    document.querySelectorAll('.day-pill-nav .nav-link').forEach(el => el.classList.remove('active'));

    const weekWrap = document.getElementById('studentWeeklyWrapper');
    const dayWrap  = document.getElementById('studentDailyWrapper');

    if (target === 'weekly') {
        document.getElementById('tab-all-week-btn').classList.add('active');
        if (weekWrap) weekWrap.style.display = 'block';
        if (dayWrap) dayWrap.style.display   = 'none';
    } else {
        const day = (target === 'today') ? currentTodayDay : target;
        if (target === 'today') {
            document.getElementById('tab-today-btn').classList.add('active');
        } else {
            const btn = document.getElementById(`tab-day-${day.toLowerCase()}`);
            if (btn) btn.classList.add('active');
        }

        if (weekWrap) weekWrap.style.display = 'none';
        if (dayWrap) dayWrap.style.display   = 'block';

        renderDailyDayView(day);
    }
}

// Render Day-by-Day Cards
function renderDailyDayView(dayName) {
    const container = document.getElementById('dailyCardsContainer');
    document.getElementById('dailyViewTitle').innerHTML = `<i class="bi bi-calendar2-day text-primary"></i>${dayName}'s Class Schedule`;

    const dayGrid = (studentWeeklyData.grid && studentWeeklyData.grid[dayName]) ? studentWeeklyData.grid[dayName] : {};
    let hasClasses = false;
    let html = '';

    studentPeriods.forEach(p => {
        const pNum = p.period_number;
        const isBrk = (parseInt(p.is_break) === 1);
        const timeLabel = `${p.start_time.substring(0, 5)} - ${p.end_time.substring(0, 5)}`;
        const slots = (dayGrid[pNum] && dayGrid[pNum].classes) ? dayGrid[pNum].classes : [];

        if (isBrk) {
            html += `
                <div class="col-12">
                    <div class="p-3 bg-warning-subtle text-warning-emphasis rounded-3 d-flex align-items-center justify-content-between border border-warning-subtle">
                        <div><i class="bi bi-cup-hot-fill me-2 fs-5"></i><strong>${p.period_name}</strong></div>
                        <span class="badge bg-white text-dark border font-mono">${timeLabel}</span>
                    </div>
                </div>
            `;
        } else if (slots.length > 0) {
            hasClasses = true;
            slots.forEach(s => {
                const isLive = (dayName === currentTodayDay && currentTimeNow >= s.start_time && currentTimeNow <= s.end_time);
                html += `
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 border ${isLive ? 'border-primary shadow' : 'border-light-subtle shadow-sm'} p-3" style="${isLive ? 'background: #f0f7ff; border-left: 5px solid #2563eb !important;' : ''}">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="badge bg-primary-subtle text-primary fw-bold font-mono">${s.subject_code}</span>
                                <div>
                                    ${isLive ? '<span class="badge-live-pulse me-1">LIVE NOW</span>' : ''}
                                    <span class="badge bg-light text-dark border">${s.room_number || 'Room'}</span>
                                </div>
                            </div>
                            <h6 class="fw-bold text-dark mb-2">${s.subject_name}</h6>
                            <div class="small text-muted mb-1"><i class="bi bi-person me-1 text-secondary"></i>Instructor: <strong>${s.faculty_name}</strong></div>
                            <div class="small text-muted"><i class="bi bi-clock me-1 text-secondary"></i>Timing: <strong>${s.start_time.substring(0, 5)} - ${s.end_time.substring(0, 5)}</strong> (Period ${pNum})</div>
                        </div>
                    </div>
                `;
            });
        } else {
            html += `
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border border-dashed p-3 text-center bg-light">
                        <div class="text-muted small fw-semibold">Period ${pNum} (${timeLabel})</div>
                        <div class="text-muted my-2"><i class="bi bi-journal-check fs-4"></i></div>
                        <div class="small text-muted">Free Period &bull; Self-Study</div>
                    </div>
                </div>
            `;
        }
    });

    container.innerHTML = html;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
