<?php
/**
 * EduSync Admin: Timetable Management
 * Complete class timetable orchestrator with searchable class list,
 * weekly grid (days as columns, periods as rows), conflict prevention,
 * copy utility, periods & break configuration, and publication control.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../middleware/role.php';
$user = requireRole('Admin');

$pageTitle = 'Timetable Management';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../services/TimetableService.php';

$db = getDBConnection();
$departments   = $db->query("SELECT * FROM departments WHERE status='active' ORDER BY name")->fetchAll();
$academicYears = $db->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
$semesters     = $db->query("SELECT * FROM semesters ORDER BY semester_number ASC")->fetchAll();
$sections      = $db->query("SELECT s.*, d.name as department_name, d.code as department_code, ay.year_name, sem.semester_name,
                                    COALESCE(c.name, CONCAT('B.E ', d.name)) as class_name
                             FROM sections s
                             JOIN departments d ON s.department_id = d.id
                             JOIN academic_years ay ON s.academic_year_id = ay.id
                             JOIN semesters sem ON s.semester_id = sem.id
                             LEFT JOIN classes c ON (s.class_id = c.id OR s.department_id = c.department_id)
                             ORDER BY d.name, s.name")->fetchAll();
$subjects      = $db->query("SELECT * FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
$facultyList   = $db->query("SELECT * FROM faculty WHERE status='active' ORDER BY name")->fetchAll();
$classrooms    = $db->query("SELECT *, COALESCE(classroom_name, room_number) as display_name FROM classrooms WHERE status='active' ORDER BY room_number")->fetchAll();
$periods       = $db->query("SELECT * FROM timetable_periods ORDER BY period_number ASC")->fetchAll();

// Statistics
$totalSlots = (int)$db->query("SELECT COUNT(*) FROM timetables WHERE status != 'cancelled'")->fetchColumn();
$totalClasses = count($sections);
$totalFaculty = count($facultyList);
$totalRooms = count($classrooms);
?>

<style>
/* Modern Academic Timetable Styles */
.timetable-header {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 1.5rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.stat-pill {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 1rem 1.25rem;
    display: flex;
    align-items: center;
    gap: 1rem;
    transition: transform 0.2s, box-shadow 0.2s;
}
.stat-pill:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
}
.stat-icon-wrap {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
}

/* Class Overview Cards */
.class-tt-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 1.25rem;
    transition: all 0.2s ease;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.class-tt-card:hover {
    border-color: #3b82f6;
    box-shadow: 0 6px 18px rgba(37, 99, 235, 0.08);
}
.class-tt-card.active-selected {
    border-color: #2563eb;
    background: #f0f7ff;
    box-shadow: 0 0 0 2px #2563eb;
}

/* Weekly Grid Table (Days as Columns, Periods as Rows) */
.weekly-timetable-wrapper {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
    overflow: hidden;
}
.tt-grid-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
}
.tt-grid-table thead th {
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
.tt-grid-table thead th:last-child {
    border-right: none;
}
.tt-grid-table thead th.period-col-header {
    width: 140px;
    background: #0f172a;
}
.tt-period-label {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    padding: 14px 10px;
    text-align: center;
    vertical-align: middle;
}
.tt-period-num {
    font-size: 0.85rem;
    font-weight: 700;
    color: #1e293b;
}
.tt-period-time {
    font-size: 0.75rem;
    color: #64748b;
    font-family: monospace;
}
.tt-grid-cell {
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    padding: 8px;
    vertical-align: top;
    min-height: 105px;
    background: #ffffff;
    position: relative;
    transition: background-color 0.15s;
}
.tt-grid-cell:last-child {
    border-right: none;
}
.tt-grid-cell:hover {
    background-color: #f8fafc;
}
.tt-grid-cell:hover .btn-quick-add {
    opacity: 1;
}

/* Period Slot Card */
.slot-card {
    background: #ffffff;
    border: 1px solid #bfdbfe;
    border-left: 4px solid #2563eb;
    border-radius: 8px;
    padding: 8px 10px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: transform 0.15s, box-shadow 0.15s;
}
.slot-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(37,99,235,0.15);
}
.slot-sub-code {
    font-size: 0.75rem;
    font-weight: 700;
    color: #1d4ed8;
    background: #eff6ff;
    padding: 2px 6px;
    border-radius: 4px;
    display: inline-block;
}
.slot-sub-name {
    font-size: 0.8rem;
    font-weight: 600;
    color: #0f172a;
    line-height: 1.25;
    margin: 4px 0;
    white-space: normal;
    word-break: break-word;
}
.slot-meta {
    font-size: 0.72rem;
    color: #475569;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.slot-meta-item {
    display: flex;
    align-items: center;
    gap: 4px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.slot-actions {
    margin-top: 6px;
    display: flex;
    gap: 4px;
    justify-content: flex-end;
}
.slot-btn {
    padding: 2px 5px;
    font-size: 0.7rem;
    border-radius: 4px;
    line-height: 1;
}

/* Break Row */
.break-row-cell {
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

/* Free Period Cell */
.btn-quick-add {
    opacity: 0;
    transition: opacity 0.2s;
    font-size: 0.75rem;
    color: #3b82f6;
    background: #eff6ff;
    border: 1px dashed #93c5fd;
    border-radius: 6px;
    width: 100%;
    padding: 8px 4px;
    text-align: center;
    cursor: pointer;
}
.btn-quick-add:hover {
    background: #dbeafe;
    color: #1d4ed8;
}

/* View Mode Toggles */
.view-mode-pill {
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.85rem;
    padding: 6px 14px;
}
</style>

<!-- Top Title Bar -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4 no-print">
    <div>
        <h2 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
            <i class="bi bi-calendar3 text-primary"></i>Timetable Management
        </h2>
        <p class="text-muted mb-0 small">Create, view, edit, and organize weekly class schedules with automatic conflict detection.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-outline-secondary btn-sm" onclick="exportCurrentCSV()">
            <i class="bi bi-file-earmark-spreadsheet me-1 text-success"></i>Export CSV
        </button>
        <button class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Print
        </button>
        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#periodsModal">
            <i class="bi bi-clock-history me-1"></i>Periods & Breaks
        </button>
        <button class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#copyModal">
            <i class="bi bi-copy me-1"></i>Copy Timetable
        </button>
        <button class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold" onclick="openAddModal()">
            <i class="bi bi-plus-circle-fill me-1"></i>+ Add Timetable
        </button>
    </div>
</div>

<!-- Quick Statistics Bar -->
<div class="row g-3 mb-4 no-print">
    <div class="col-6 col-lg-3">
        <div class="stat-pill">
            <div class="stat-icon-wrap bg-primary-subtle text-primary">
                <i class="bi bi-calendar-check-fill"></i>
            </div>
            <div>
                <div class="text-muted small fw-medium">Active Slots</div>
                <div class="h4 mb-0 fw-bold text-dark" id="stat-slots-count"><?= $totalSlots ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-pill">
            <div class="stat-icon-wrap bg-info-subtle text-info">
                <i class="bi bi-collection-fill"></i>
            </div>
            <div>
                <div class="text-muted small fw-medium">Classes & Sections</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $totalClasses ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-pill">
            <div class="stat-icon-wrap bg-success-subtle text-success">
                <i class="bi bi-person-video3"></i>
            </div>
            <div>
                <div class="text-muted small fw-medium">Teaching Faculty</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $totalFaculty ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-pill">
            <div class="stat-icon-wrap bg-warning-subtle text-warning">
                <i class="bi bi-geo-alt-fill"></i>
            </div>
            <div>
                <div class="text-muted small fw-medium">Classrooms</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $totalRooms ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Section 1: Search & Filter Toolbar -->
<div class="card card-custom p-3 mb-4 no-print shadow-sm">
    <div class="row g-2 align-items-center">
        <div class="col-md-4 col-lg-3">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="filterSearch" class="form-control border-start-0 ps-0" placeholder="Search class, section, subject..." onkeyup="handleSearchFilter()">
            </div>
        </div>
        <div class="col-md-3 col-lg-2">
            <select id="filterDept" class="form-select form-select-sm" onchange="applyFilters()">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['code'] . ' - ' . $d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-lg-2">
            <select id="filterSem" class="form-select form-select-sm" onchange="applyFilters()">
                <option value="">All Semesters</option>
                <?php foreach ($semesters as $sm): ?>
                    <option value="<?= $sm['id'] ?>"><?= htmlspecialchars($sm['semester_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 col-lg-2">
            <select id="filterYear" class="form-select form-select-sm" onchange="applyFilters()">
                <option value="">All Academic Years</option>
                <?php foreach ($academicYears as $ay): ?>
                    <option value="<?= $ay['id'] ?>" <?= $ay['is_current'] ? 'selected' : '' ?>><?= htmlspecialchars($ay['year_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 col-lg-3 ms-auto text-end d-flex justify-content-end gap-2">
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-outline-primary view-mode-pill active" id="btnViewCards" onclick="switchMainView('cards')">
                    <i class="bi bi-grid-fill me-1"></i>Classes
                </button>
                <button type="button" class="btn btn-outline-primary view-mode-pill" id="btnViewWeekly" onclick="switchMainView('weekly')">
                    <i class="bi bi-calendar-week-fill me-1"></i>Weekly Grid
                </button>
                <button type="button" class="btn btn-outline-primary view-mode-pill" id="btnViewList" onclick="switchMainView('list')">
                    <i class="bi bi-list-ul me-1"></i>All Slots Table
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- VIEW 1: CLASS TIMETABLE CARDS & DIRECTORY                                  -->
<!-- ========================================================================= -->
<div id="viewModeCards" class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
            <i class="bi bi-collection text-primary"></i>Class Timetables
            <span class="badge bg-secondary-subtle text-secondary small" id="classCountBadge">Loading...</span>
        </h5>
        <div class="small text-muted">Click <strong>View</strong> to open a class's individual weekly timetable.</div>
    </div>

    <!-- Class Timetable Cards Grid -->
    <div class="row g-3" id="classCardsContainer">
        <!-- Rendered dynamically via JS -->
    </div>

    <!-- Class Timetable Summary Table (Alternative compact view) -->
    <div class="card card-custom p-0 mt-4 overflow-hidden shadow-sm">
        <div class="card-header bg-light py-3 px-4 border-bottom">
            <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-table me-2 text-primary"></i>Class Timetable Summary Table</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Class & Department</th>
                        <th>Section</th>
                        <th>Semester</th>
                        <th>Academic Year</th>
                        <th>Periods Scheduled</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody id="classTableBody">
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">
                            <div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading class timetables...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- VIEW 2: INDIVIDUAL CLASS WEEKLY TIMETABLE GRID                             -->
<!-- ========================================================================= -->
<div id="viewModeWeekly" class="mb-4" style="display: none;">
    <!-- Active Class Banner & Controls -->
    <div class="card border-0 shadow-sm p-3 mb-3 bg-white" style="border-left: 5px solid #2563eb !important;">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <button class="btn btn-sm btn-outline-secondary py-1 px-2" onclick="switchMainView('cards')">
                        <i class="bi bi-arrow-left me-1"></i>All Classes
                    </button>
                    <h4 class="fw-bold text-dark mb-0" id="weeklyClassTitle">CSE-A Weekly Timetable</h4>
                    <span class="badge bg-primary-subtle text-primary fw-bold" id="weeklySectionBadge">Section CSE-A</span>
                    <span class="badge bg-success-subtle text-success fw-bold" id="weeklyPublishBadge"><i class="bi bi-check-circle me-1"></i>Published</span>
                </div>
                <p class="text-muted small mb-0" id="weeklyClassMeta">
                    Department of Computer Science and Engineering &bull; Semester 5 &bull; Academic Year 2026-2027
                </p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <!-- Class Selector Switcher -->
                <div class="d-flex align-items-center gap-1">
                    <label class="small text-muted fw-semibold me-1">Switch Class:</label>
                    <select id="weeklyClassSelector" class="form-select form-select-sm" style="min-width: 180px;" onchange="selectClassTimetable(this.value)">
                        <?php foreach ($sections as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name'] . ' (' . $s['department_code'] . ' - Sem ' . $s['semester_id'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-outline-success btn-sm" id="btnTogglePublishClass" onclick="togglePublishCurrentClass()">
                    <i class="bi bi-eye-fill me-1"></i>Publish / Unpublish
                </button>
                <button class="btn btn-outline-danger btn-sm" onclick="confirmDeleteClassTimetable()">
                    <i class="bi bi-trash3-fill me-1"></i>Delete Class Timetable
                </button>
                <button class="btn btn-primary btn-sm fw-semibold" onclick="openAddModalForCurrentClass()">
                    <i class="bi bi-plus-lg me-1"></i>Add Period Slot
                </button>
            </div>
        </div>
    </div>

    <!-- Weekly Grid (Days as Columns, Periods as Rows) -->
    <div class="weekly-timetable-wrapper">
        <div class="table-responsive">
            <table class="tt-grid-table" id="adminWeeklyGridTable">
                <thead>
                    <tr>
                        <th class="period-col-header">Periods & Timings</th>
                        <th>Monday</th>
                        <th>Tuesday</th>
                        <th>Wednesday</th>
                        <th>Thursday</th>
                        <th>Friday</th>
                        <th>Saturday</th>
                    </tr>
                </thead>
                <tbody id="adminWeeklyGridBody">
                    <!-- Populated dynamically via JS -->
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading weekly timetable grid...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- VIEW 3: ALL SLOTS DATA MANAGEMENT TABLE                                    -->
<!-- ========================================================================= -->
<div id="viewModeList" class="mb-4" style="display: none;">
    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-list-task me-2 text-primary"></i>All Scheduled Period Entries</h6>
            <span class="badge bg-light text-dark border" id="allSlotsCountBadge">0 entries</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Day</th>
                        <th>Period & Time</th>
                        <th>Class & Section</th>
                        <th>Subject</th>
                        <th>Faculty</th>
                        <th>Classroom</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody id="allSlotsTableBody">
                    <tr><td colspan="8" class="text-center py-4 text-muted">Loading entries...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL: ADD / EDIT TIMETABLE ENTRY (+ Add Timetable)                        -->
<!-- ========================================================================= -->
<div class="modal fade" id="timetableModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="timetableModalTitle">
                    <i class="bi bi-calendar-plus-fill me-2"></i>Schedule Timetable Period
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="timetableForm" onsubmit="saveTimetableEntry(event)">
                <input type="hidden" id="entry_id" name="id" value="">
                <div class="modal-body p-4">
                    <!-- Conflict Alert Notice -->
                    <div id="conflictAlertBox" class="alert alert-danger d-none mb-3 py-2 px-3 small" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><span id="conflictAlertMsg"></span>
                    </div>

                    <div class="row g-3">
                        <!-- Class / Section Selection -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Class & Section <span class="text-danger">*</span></label>
                            <select id="entry_section_id" name="section_id" class="form-select" required onchange="handleSectionChange(this.value)">
                                <option value="">-- Select Class / Section --</option>
                                <?php foreach ($sections as $s): ?>
                                    <option value="<?= $s['id'] ?>" 
                                            data-dept="<?= $s['department_id'] ?>" 
                                            data-sem="<?= $s['semester_id'] ?>" 
                                            data-year="<?= $s['academic_year_id'] ?>">
                                        <?= htmlspecialchars($s['name'] . ' - ' . $s['class_name'] . ' (Sem ' . $s['semester_id'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Day of Week -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Day of Week <span class="text-danger">*</span></label>
                            <select id="entry_day_of_week" name="day_of_week" class="form-select" required onchange="checkConflictPreview()">
                                <option value="Monday">Monday</option>
                                <option value="Tuesday">Tuesday</option>
                                <option value="Wednesday">Wednesday</option>
                                <option value="Thursday">Thursday</option>
                                <option value="Friday">Friday</option>
                                <option value="Saturday">Saturday</option>
                            </select>
                        </div>

                        <!-- Period Number Preset -->
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Period <span class="text-danger">*</span></label>
                            <select id="entry_period_number" name="period_number" class="form-select" required onchange="handlePeriodPreset(this.value)">
                                <?php foreach ($periods as $p): ?>
                                    <option value="<?= $p['period_number'] ?>" 
                                            data-start="<?= $p['start_time'] ?>" 
                                            data-end="<?= $p['end_time'] ?>"
                                            data-break="<?= $p['is_break'] ?>">
                                        <?= htmlspecialchars($p['period_name']) ?> (<?= substr($p['start_time'], 0, 5) ?> - <?= substr($p['end_time'], 0, 5) ?>) <?= $p['is_break'] ? '☕ Break' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Start Time -->
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Start Time <span class="text-danger">*</span></label>
                            <input type="time" id="entry_start_time" name="start_time" class="form-control" required onchange="checkConflictPreview()">
                        </div>

                        <!-- End Time -->
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">End Time <span class="text-danger">*</span></label>
                            <input type="time" id="entry_end_time" name="end_time" class="form-control" required onchange="checkConflictPreview()">
                        </div>

                        <!-- Subject -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Subject <span class="text-danger">*</span></label>
                            <select id="entry_subject_id" name="subject_id" class="form-select" required onchange="checkConflictPreview()">
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($subjects as $sub): ?>
                                    <option value="<?= $sub['id'] ?>">
                                        <?= htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Faculty / Staff Member -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Faculty / Instructor <span class="text-danger">*</span></label>
                            <select id="entry_faculty_id" name="faculty_id" class="form-select" required onchange="checkConflictPreview()">
                                <option value="">-- Select Instructor --</option>
                                <?php foreach ($facultyList as $fac): ?>
                                    <option value="<?= $fac['id'] ?>">
                                        <?= htmlspecialchars($fac['name'] . ' (' . $fac['employee_id'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Classroom -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Classroom / Hall <span class="text-danger">*</span></label>
                            <select id="entry_classroom_id" name="classroom_id" class="form-select" required onchange="checkConflictPreview()">
                                <option value="">-- Select Classroom --</option>
                                <?php foreach ($classrooms as $rm): ?>
                                    <option value="<?= $rm['id'] ?>">
                                        <?= htmlspecialchars($rm['room_number'] . ' - ' . ($rm['building_name'] ?? $rm['building'] ?? 'Academic Block')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Status & Publication -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Status</label>
                            <select id="entry_status" name="status" class="form-select">
                                <option value="scheduled">Scheduled (Active)</option>
                                <option value="rescheduled">Rescheduled</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-3">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSaveEntry" class="btn btn-primary btn-sm px-4 fw-semibold shadow-sm">
                        <i class="bi bi-check2-circle me-1"></i>Save Timetable Entry
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL: COPY TIMETABLE BETWEEN CLASSES                                      -->
<!-- ========================================================================= -->
<div class="modal fade" id="copyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-copy me-2"></i>Copy Class Timetable</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form onsubmit="handleCopyTimetable(event)">
                <div class="modal-body p-4">
                    <p class="text-muted small">Duplicate all scheduled periods from a source class to a target class. Non-conflicting periods will be copied.</p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Source Class (From):</label>
                        <select id="copy_source_id" class="form-select" required>
                            <option value="">-- Select Source Class --</option>
                            <?php foreach ($sections as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name'] . ' (' . $s['class_name'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Target Class (To):</label>
                        <select id="copy_target_id" class="form-select" required>
                            <option value="">-- Select Target Class --</option>
                            <?php foreach ($sections as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name'] . ' (' . $s['class_name'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="copy_confirm_check" required>
                        <label class="form-check-label small text-muted" for="copy_confirm_check">
                            I confirm that I want to copy timetable entries to the target class.
                        </label>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info text-white btn-sm px-3 fw-semibold">
                        <i class="bi bi-clipboard-check me-1"></i>Copy Timetable Now
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL: CONFIGURE PERIODS & BREAKS                                          -->
<!-- ========================================================================= -->
<div class="modal fade" id="periodsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-clock-history me-2"></i>Configure Working Periods & Breaks</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form onsubmit="handleSavePeriods(event)">
                <div class="modal-body p-4">
                    <p class="text-muted small">Configure institutional periods, lunch breaks, and short intervals. Overlaps with lunch breaks are automatically detected and prevented.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 70px;">Period #</th>
                                    <th>Period Name</th>
                                    <th>Start Time</th>
                                    <th>End Time</th>
                                    <th style="width: 120px;" class="text-center">Is Break?</th>
                                </tr>
                            </thead>
                            <tbody id="periodsConfigTableBody">
                                <?php foreach ($periods as $p): ?>
                                    <tr>
                                        <td class="text-center fw-bold">
                                            <?= $p['period_number'] ?>
                                            <input type="hidden" name="period_number[]" value="<?= $p['period_number'] ?>">
                                        </td>
                                        <td>
                                            <input type="text" name="period_name[]" class="form-control form-control-sm" value="<?= htmlspecialchars($p['period_name']) ?>" required>
                                        </td>
                                        <td>
                                            <input type="time" name="start_time[]" class="form-control form-control-sm" value="<?= substr($p['start_time'], 0, 5) ?>" required>
                                        </td>
                                        <td>
                                            <input type="time" name="end_time[]" class="form-control form-control-sm" value="<?= substr($p['end_time'], 0, 5) ?>" required>
                                        </td>
                                        <td class="text-center">
                                            <div class="form-check form-switch d-inline-block">
                                                <input class="form-check-input" type="checkbox" name="is_break_<?= $p['period_number'] ?>" <?= $p['is_break'] ? 'checked' : '' ?>>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Save Period Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- JAVASCRIPT: MASTER ADMIN CONTROLLER                                        -->
<!-- ========================================================================= -->
<script>
// State
let allClassSummaries = [];
let currentSelectedClassId = <?= !empty($sections[0]['id']) ? (int)$sections[0]['id'] : 1 ?>;
let periodsData = <?= json_encode($periods) ?>;
let allSlotsList = [];

// Initialize on Load
document.addEventListener('DOMContentLoaded', () => {
    loadClassSummaries();
    loadAllSlots();
});

// Switch Main Dashboard View
function switchMainView(mode) {
    document.getElementById('viewModeCards').style.display  = (mode === 'cards') ? 'block' : 'none';
    document.getElementById('viewModeWeekly').style.display = (mode === 'weekly') ? 'block' : 'none';
    document.getElementById('viewModeList').style.display   = (mode === 'list') ? 'block' : 'none';

    document.getElementById('btnViewCards').classList.toggle('active', mode === 'cards');
    document.getElementById('btnViewWeekly').classList.toggle('active', mode === 'weekly');
    document.getElementById('btnViewList').classList.toggle('active', mode === 'list');

    if (mode === 'weekly') {
        renderWeeklyGridForClass(currentSelectedClassId);
    }
}

// 1. Load All Class Summaries (API: /api/timetable/classes.php)
async function loadClassSummaries() {
    try {
        const res = await EduSync.api('/edu/api/timetable/classes.php');
        if (res.success) {
            allClassSummaries = res.data;
            renderClassCards(allClassSummaries);
            renderClassSummaryTable(allClassSummaries);
            document.getElementById('classCountBadge').innerText = allClassSummaries.length + ' Classes';
        }
    } catch (e) {
        console.error('Error loading classes:', e);
    }
}

// Render Class Overview Cards
function renderClassCards(classes) {
    const container = document.getElementById('classCardsContainer');
    if (!classes || classes.length === 0) {
        container.innerHTML = `<div class="col-12 text-center py-5 text-muted">No class timetables found matching your search.</div>`;
        return;
    }

    container.innerHTML = classes.map(c => {
        const isPub = (parseInt(c.is_published) === 1);
        const slotsCount = parseInt(c.active_periods) || 0;
        const isSelected = (c.section_id == currentSelectedClassId);

        return `
            <div class="col-md-6 col-lg-4 col-xl-3">
                <div class="class-tt-card ${isSelected ? 'active-selected' : ''}" id="card-sec-${c.section_id}">
                    <div>
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge ${isPub ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'} border">
                                <i class="bi ${isPub ? 'bi-check-circle-fill' : 'bi-dash-circle'} me-1"></i>${isPub ? 'Published' : 'Draft'}
                            </span>
                            <span class="badge bg-light text-dark border font-mono small">${c.department_code}</span>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">${c.name || c.section_name}</h6>
                        <div class="small text-muted mb-2">${c.class_name || 'B.E ' + c.department_name}</div>
                        <div class="small text-muted">
                            <i class="bi bi-mortarboard me-1 text-primary"></i>${c.semester_name} &bull; ${c.academic_year_name}
                        </div>
                        <div class="mt-2 text-primary fw-semibold small">
                            <i class="bi bi-clock me-1"></i><strong>${slotsCount}</strong> Active Periods
                        </div>
                    </div>
                    <div class="pt-3 border-top mt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <button class="btn btn-sm btn-outline-primary fw-semibold" onclick="selectClassTimetable(${c.section_id})">
                            <i class="bi bi-calendar-week me-1"></i>View
                        </button>
                        <div class="d-flex gap-1">
                            <button class="btn btn-sm btn-light border text-muted" title="Add Slot" onclick="openAddModalForSection(${c.section_id})">
                                <i class="bi bi-plus-lg text-primary"></i>
                            </button>
                            <button class="btn btn-sm btn-light border text-muted" title="Toggle Publish" onclick="togglePublishSection(${c.section_id}, ${isPub ? 0 : 1})">
                                <i class="bi ${isPub ? 'bi-eye-slash' : 'bi-eye'} text-success"></i>
                            </button>
                            <button class="btn btn-sm btn-light border text-muted" title="Delete Timetable" onclick="deleteClassTimetable(${c.section_id}, '${c.section_name}')">
                                <i class="bi bi-trash3 text-danger"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

// Render Class Summary Table
function renderClassSummaryTable(classes) {
    const tbody = document.getElementById('classTableBody');
    if (!classes || classes.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No classes found</td></tr>`;
        return;
    }

    tbody.innerHTML = classes.map(c => {
        const isPub = (parseInt(c.is_published) === 1);
        const slotsCount = parseInt(c.active_periods) || 0;

        return `
            <tr>
                <td class="ps-4">
                    <div class="fw-bold text-dark">${c.class_name}</div>
                    <div class="small text-muted">${c.department_name}</div>
                </td>
                <td><span class="badge bg-primary-subtle text-primary fw-bold">${c.section_name}</span></td>
                <td>${c.semester_name}</td>
                <td>${c.academic_year_name}</td>
                <td><span class="fw-semibold text-dark">${slotsCount}</span> periods</td>
                <td>
                    <span class="badge ${isPub ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'} border">
                        ${isPub ? 'Published' : 'Draft'}
                    </span>
                </td>
                <td class="text-end pe-4 text-nowrap">
                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                        <button class="btn btn-sm btn-outline-primary fw-semibold" onclick="selectClassTimetable(${c.section_id})">
                            <i class="bi bi-calendar-week me-1"></i>View
                        </button>
                        <button class="btn btn-sm btn-outline-secondary" title="Add Slot" onclick="openAddModalForSection(${c.section_id})">
                            <i class="bi bi-plus-lg"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger" title="Delete Timetable" onclick="deleteClassTimetable(${c.section_id}, '${c.section_name}')">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </div>
                </td>
            </tr>
        `;
    }).join('');
}

// 2. Select Individual Class & Open Weekly Timetable Grid
async function selectClassTimetable(sectionId) {
    currentSelectedClassId = parseInt(sectionId);

    // Update switcher dropdown
    const sel = document.getElementById('weeklyClassSelector');
    if (sel) sel.value = currentSelectedClassId;

    // Switch view
    switchMainView('weekly');

    // Update card selection state
    document.querySelectorAll('.class-tt-card').forEach(el => el.classList.remove('active-selected'));
    const targetCard = document.getElementById(`card-sec-${currentSelectedClassId}`);
    if (targetCard) targetCard.classList.add('active-selected');

    // Render Weekly Grid
    await renderWeeklyGridForClass(currentSelectedClassId);
}

// 3. Render Weekly Grid for Selected Class
async function renderWeeklyGridForClass(sectionId) {
    const tbody = document.getElementById('adminWeeklyGridBody');
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading timetable grid...</td></tr>`;

    try {
        const res = await EduSync.api(`/edu/api/timetable/weekly.php?section_id=${sectionId}`);
        if (!res.success) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-danger">${res.message}</td></tr>`;
            return;
        }

        const data = res.data;
        const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const grid = data.grid || {};
        const periods = data.periods || periodsData;

        // Update header banner
        const activeClass = allClassSummaries.find(c => c.section_id == sectionId);
        if (activeClass) {
            document.getElementById('weeklyClassTitle').innerText = `${activeClass.section_name} Weekly Timetable`;
            document.getElementById('weeklySectionBadge').innerText = `Section ${activeClass.section_name}`;
            document.getElementById('weeklyClassMeta').innerText = `${activeClass.class_name} • ${activeClass.semester_name} • ${activeClass.academic_year_name}`;
            
            const isPub = (parseInt(activeClass.is_published) === 1);
            const pubBadge = document.getElementById('weeklyPublishBadge');
            pubBadge.className = `badge ${isPub ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'} fw-bold`;
            pubBadge.innerHTML = `<i class="bi ${isPub ? 'bi-check-circle-fill' : 'bi-dash-circle'} me-1"></i>${isPub ? 'Published' : 'Draft'}`;
        }

        // Build Rows (Periods as rows, Days as columns)
        let html = '';
        periods.forEach(p => {
            const pNum = p.period_number;
            const isBreak = (parseInt(p.is_break) === 1);
            const timeLabel = `${p.start_time.substring(0, 5)} - ${p.end_time.substring(0, 5)}`;

            if (isBreak) {
                // Continuous Break Row
                html += `
                    <tr>
                        <td class="tt-period-label">
                            <div class="tt-period-num text-warning"><i class="bi bi-cup-hot-fill me-1"></i>${p.period_name}</div>
                            <div class="tt-period-time">${timeLabel}</div>
                        </td>
                        <td colspan="6" class="break-row-cell">
                            <i class="bi bi-cup-hot-fill me-2"></i>${p.period_name.toUpperCase()} INTERVAL (${timeLabel})
                        </td>
                    </tr>
                `;
            } else {
                html += `<tr>`;
                // Period timing header
                html += `
                    <td class="tt-period-label">
                        <div class="tt-period-num">${p.period_name}</div>
                        <div class="tt-period-time">${timeLabel}</div>
                    </td>
                `;

                // Columns for Monday to Saturday
                days.forEach(day => {
                    const cellSlots = (grid[day] && grid[day][pNum] && grid[day][pNum].classes) ? grid[day][pNum].classes : [];

                    html += `<td class="tt-grid-cell">`;
                    if (cellSlots.length > 0) {
                        cellSlots.forEach(s => {
                            html += `
                                <div class="slot-card">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="slot-sub-code">${s.subject_code}</span>
                                        <span class="badge bg-light text-dark font-mono small">${s.room_number || 'Room'}</span>
                                    </div>
                                    <div class="slot-sub-name" title="${s.subject_name}">${s.subject_name}</div>
                                    <div class="slot-meta">
                                        <div class="slot-meta-item" title="${s.faculty_name}">
                                            <i class="bi bi-person text-secondary"></i>${s.faculty_name}
                                        </div>
                                        <div class="slot-meta-item text-muted">
                                            <i class="bi bi-clock text-secondary"></i>${s.start_time.substring(0, 5)} - ${s.end_time.substring(0, 5)}
                                        </div>
                                    </div>
                                    <div class="slot-actions">
                                        <button class="btn btn-outline-primary slot-btn" title="Edit" onclick="editSlot(${s.id})">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-outline-danger slot-btn" title="Delete" onclick="deleteSlot(${s.id})">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                </div>
                            `;
                        });
                    } else {
                        // Empty slot with quick add
                        html += `
                            <button class="btn-quick-add" onclick="quickAddSlot('${day}', ${pNum}, '${p.start_time}', '${p.end_time}')">
                                <i class="bi bi-plus me-1"></i>Add Slot
                            </button>
                        `;
                    }
                    html += `</td>`;
                });
                html += `</tr>`;
            }
        });

        tbody.innerHTML = html;
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-danger">Error rendering grid</td></tr>`;
        console.error(e);
    }
}

// 4. Load All Slots Table (API: /api/timetable/list.php)
async function loadAllSlots() {
    try {
        const res = await EduSync.api('/edu/api/timetable/list.php');
        if (res.success) {
            allSlotsList = res.data;
            document.getElementById('allSlotsCountBadge').innerText = allSlotsList.length + ' slots';
            document.getElementById('stat-slots-count').innerText = allSlotsList.length;
            renderAllSlotsTable(allSlotsList);
        }
    } catch (e) {
        console.error('Error loading all slots:', e);
    }
}

function renderAllSlotsTable(slots) {
    const tbody = document.getElementById('allSlotsTableBody');
    if (!slots || slots.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No scheduled slots found</td></tr>`;
        return;
    }

    tbody.innerHTML = slots.map(s => `
        <tr>
            <td class="ps-4 fw-semibold">${s.day_of_week}</td>
            <td>
                <span class="badge bg-light text-dark border font-mono">P${s.period_number || 1}</span>
                <span class="small text-muted ms-1">${s.start_time.substring(0, 5)} - ${s.end_time.substring(0, 5)}</span>
            </td>
            <td>
                <span class="badge bg-primary-subtle text-primary fw-bold">${s.section_name}</span>
                <div class="small text-muted">${s.class_name || ''}</div>
            </td>
            <td>
                <div class="fw-semibold text-dark">${s.subject_code}</div>
                <div class="small text-muted">${s.subject_name}</div>
            </td>
            <td>${s.faculty_name}</td>
            <td><span class="badge bg-light text-dark border">${s.room_number || s.classroom_name}</span></td>
            <td><span class="badge bg-success-subtle text-success border">Active</span></td>
            <td class="text-end pe-4">
                <button class="btn btn-sm btn-outline-primary me-1" onclick="editSlot(${s.id})"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-outline-danger" onclick="deleteSlot(${s.id})"><i class="bi bi-trash3"></i></button>
            </td>
        </tr>
    `).join('');
}

// 5. Open Add Modal
function openAddModal() {
    document.getElementById('timetableForm').reset();
    document.getElementById('entry_id').value = '';
    document.getElementById('timetableModalTitle').innerHTML = '<i class="bi bi-calendar-plus-fill me-2"></i>Schedule Timetable Period';
    document.getElementById('conflictAlertBox').classList.add('d-none');
    
    if (currentSelectedClassId) {
        document.getElementById('entry_section_id').value = currentSelectedClassId;
    }

    // Set default period
    handlePeriodPreset(1);

    const modal = new bootstrap.Modal(document.getElementById('timetableModal'));
    modal.show();
}

function openAddModalForCurrentClass() {
    openAddModal();
    document.getElementById('entry_section_id').value = currentSelectedClassId;
}

function openAddModalForSection(sectionId) {
    currentSelectedClassId = sectionId;
    openAddModal();
    document.getElementById('entry_section_id').value = sectionId;
}

function quickAddSlot(day, periodNum, startTime, endTime) {
    openAddModal();
    document.getElementById('entry_section_id').value = currentSelectedClassId;
    document.getElementById('entry_day_of_week').value = day;
    document.getElementById('entry_period_number').value = periodNum;
    document.getElementById('entry_start_time').value = startTime.substring(0, 5);
    document.getElementById('entry_end_time').value = endTime.substring(0, 5);
}

// Handle Period Preset Timings
function handlePeriodPreset(periodNum) {
    const sel = document.getElementById('entry_period_number');
    const opt = sel.options[sel.selectedIndex];
    if (opt) {
        const start = opt.dataset.start;
        const end = opt.dataset.end;
        if (start) document.getElementById('entry_start_time').value = start.substring(0, 5);
        if (end) document.getElementById('entry_end_time').value = end.substring(0, 5);
    }
    checkConflictPreview();
}

function handleSectionChange(secId) {
    checkConflictPreview();
}

// Conflict Detection Preview Before Saving
async function checkConflictPreview() {
    const secId  = document.getElementById('entry_section_id').value;
    const day    = document.getElementById('entry_day_of_week').value;
    const sTime  = document.getElementById('entry_start_time').value;
    const eTime  = document.getElementById('entry_end_time').value;
    const subId  = document.getElementById('entry_subject_id').value;
    const facId  = document.getElementById('entry_faculty_id').value;
    const roomId = document.getElementById('entry_classroom_id').value;
    const editId = document.getElementById('entry_id').value || 0;

    const box = document.getElementById('conflictAlertBox');
    const msg = document.getElementById('conflictAlertMsg');

    if (!secId || !day || !sTime || !eTime || !facId || !roomId) {
        box.classList.add('d-none');
        return;
    }

    try {
        const payload = {
            section_id: secId,
            day_of_week: day,
            start_time: sTime,
            end_time: eTime,
            subject_id: subId,
            faculty_id: facId,
            classroom_id: roomId,
            exclude_id: editId
        };
        const res = await EduSync.api('/edu/api/timetable/check-conflict.php', 'POST', payload);
        if (res && res.data && res.data.conflict) {
            box.classList.remove('d-none');
            msg.innerText = res.data.message;
        } else {
            box.classList.add('d-none');
        }
    } catch (e) {
        // Silent catch for live check
    }
}

// Save Timetable Entry (Create / Update)
async function saveTimetableEntry(e) {
    e.preventDefault();
    const form = document.getElementById('timetableForm');
    const formData = new FormData(form);
    const data = Object.fromEntries(formData.entries());

    const btn = document.getElementById('btnSaveEntry');
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span>Checking conflicts & saving...`;

    try {
        const res = await EduSync.api('/edu/api/timetable/save.php', 'POST', data);
        if (res.success) {
            EduSync.toast(res.message || 'Timetable scheduled successfully!', 'success');
            bootstrap.Modal.getInstance(document.getElementById('timetableModal')).hide();
            
            // Reload datasets
            await loadClassSummaries();
            await loadAllSlots();
            if (document.getElementById('viewModeWeekly').style.display !== 'none') {
                await renderWeeklyGridForClass(currentSelectedClassId);
            }
        } else {
            EduSync.toast(res.message, 'danger');
            document.getElementById('conflictAlertBox').classList.remove('d-none');
            document.getElementById('conflictAlertMsg').innerText = res.message;
        }
    } catch (err) {
        EduSync.toast(err.message, 'danger');
    } finally {
        btn.disabled = false;
        btn.innerHTML = `<i class="bi bi-check2-circle me-1"></i>Save Timetable Entry`;
    }
}

// Edit Existing Slot
async function editSlot(id) {
    try {
        const slot = allSlotsList.find(s => s.id == id);
        if (!slot) {
            EduSync.toast('Slot details not found.', 'warning');
            return;
        }

        document.getElementById('entry_id').value = slot.id;
        document.getElementById('entry_section_id').value = slot.section_id;
        document.getElementById('entry_day_of_week').value = slot.day_of_week;
        document.getElementById('entry_period_number').value = slot.period_number;
        document.getElementById('entry_start_time').value = slot.start_time.substring(0, 5);
        document.getElementById('entry_end_time').value = slot.end_time.substring(0, 5);
        document.getElementById('entry_subject_id').value = slot.subject_id;
        document.getElementById('entry_faculty_id').value = slot.faculty_id;
        document.getElementById('entry_classroom_id').value = slot.classroom_id;
        document.getElementById('entry_status').value = slot.status || 'scheduled';

        document.getElementById('timetableModalTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Scheduled Period';
        document.getElementById('conflictAlertBox').classList.add('d-none');

        const modal = new bootstrap.Modal(document.getElementById('timetableModal'));
        modal.show();
    } catch (e) {
        console.error(e);
    }
}

// Delete Individual Slot
async function deleteSlot(id) {
    if (!confirm('Are you sure you want to delete this scheduled class entry? Students and faculty will be notified.')) {
        return;
    }

    try {
        const res = await EduSync.api(`/edu/api/timetable/delete.php?id=${id}`, 'DELETE');
        if (res.success) {
            EduSync.toast(res.message, 'success');
            await loadClassSummaries();
            await loadAllSlots();
            if (document.getElementById('viewModeWeekly').style.display !== 'none') {
                await renderWeeklyGridForClass(currentSelectedClassId);
            }
        } else {
            EduSync.toast(res.message, 'danger');
        }
    } catch (err) {
        EduSync.toast(err.message, 'danger');
    }
}

// Delete Entire Class Timetable
async function deleteClassTimetable(sectionId, secName) {
    if (!confirm(`CAUTION: Are you sure you want to delete the ENTIRE timetable for ${secName}? All scheduled period slots will be permanently removed.`)) {
        return;
    }

    try {
        const res = await EduSync.api(`/edu/api/timetable/delete.php?section_id=${sectionId}&action=delete_all`, 'POST');
        if (res.success) {
            EduSync.toast(res.message, 'success');
            await loadClassSummaries();
            await loadAllSlots();
            if (currentSelectedClassId == sectionId) {
                await renderWeeklyGridForClass(sectionId);
            }
        } else {
            EduSync.toast(res.message, 'danger');
        }
    } catch (e) {
        EduSync.toast(e.message, 'danger');
    }
}

function confirmDeleteClassTimetable() {
    const active = allClassSummaries.find(c => c.section_id == currentSelectedClassId);
    const name = active ? active.section_name : 'current class';
    deleteClassTimetable(currentSelectedClassId, name);
}

// Toggle Publish Status for Class
async function togglePublishSection(sectionId, newStatus) {
    try {
        const res = await EduSync.api('/edu/api/timetable/publish.php', 'POST', {
            section_id: sectionId,
            is_published: newStatus
        });
        if (res.success) {
            EduSync.toast(res.message, 'success');
            await loadClassSummaries();
            if (currentSelectedClassId == sectionId) {
                await renderWeeklyGridForClass(sectionId);
            }
        }
    } catch (e) {
        EduSync.toast(e.message, 'danger');
    }
}

function togglePublishCurrentClass() {
    const active = allClassSummaries.find(c => c.section_id == currentSelectedClassId);
    const currentStatus = active ? parseInt(active.is_published) : 1;
    togglePublishSection(currentSelectedClassId, currentStatus === 1 ? 0 : 1);
}

// Handle Copy Timetable Form
async function handleCopyTimetable(e) {
    e.preventDefault();
    const sourceId = document.getElementById('copy_source_id').value;
    const targetId = document.getElementById('copy_target_id').value;

    if (!sourceId || !targetId) {
        EduSync.toast('Please select both source and target classes.', 'warning');
        return;
    }
    if (sourceId === targetId) {
        EduSync.toast('Source and target classes cannot be the same.', 'warning');
        return;
    }

    try {
        const res = await EduSync.api('/edu/api/timetable/copy.php', 'POST', {
            source_section_id: sourceId,
            target_section_id: targetId
        });
        if (res.success) {
            EduSync.toast(res.message, 'success');
            bootstrap.Modal.getInstance(document.getElementById('copyModal')).hide();
            await loadClassSummaries();
            await loadAllSlots();
            selectClassTimetable(targetId);
        } else {
            EduSync.toast(res.message, 'danger');
        }
    } catch (err) {
        EduSync.toast(err.message, 'danger');
    }
}

// Handle Save Periods Form
async function handleSavePeriods(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);

    const pNums  = formData.getAll('period_number[]');
    const pNames = formData.getAll('period_name[]');
    const sTimes = formData.getAll('start_time[]');
    const eTimes = formData.getAll('end_time[]');

    const periodsList = [];
    for (let i = 0; i < pNums.length; i++) {
        const pNum = pNums[i];
        const isBrk = formData.get(`is_break_${pNum}`) ? 1 : 0;
        periodsList.push({
            period_number: parseInt(pNum),
            period_name: pNames[i],
            start_time: sTimes[i],
            end_time: eTimes[i],
            is_break: isBrk
        });
    }

    try {
        const res = await EduSync.api('/edu/api/timetable/periods.php', 'POST', { periods: periodsList });
        if (res.success) {
            EduSync.toast('Periods & break schedule updated successfully.', 'success');
            periodsData = res.data;
            bootstrap.Modal.getInstance(document.getElementById('periodsModal')).hide();
            if (document.getElementById('viewModeWeekly').style.display !== 'none') {
                renderWeeklyGridForClass(currentSelectedClassId);
            }
        } else {
            EduSync.toast(res.message, 'danger');
        }
    } catch (err) {
        EduSync.toast(err.message, 'danger');
    }
}

// Search and Dropdown Filters
function handleSearchFilter() {
    applyFilters();
}

function applyFilters() {
    const q     = document.getElementById('filterSearch').value.toLowerCase().trim();
    const dept  = document.getElementById('filterDept').value;
    const sem   = document.getElementById('filterSem').value;
    const year  = document.getElementById('filterYear').value;

    let filtered = allClassSummaries.filter(c => {
        let match = true;
        if (q) {
            const str = `${c.section_name} ${c.class_name} ${c.department_name} ${c.department_code}`.toLowerCase();
            if (!str.includes(q)) match = false;
        }
        if (dept && c.department_id != dept) match = false;
        if (sem && c.semester_id != sem) match = false;
        if (year && c.academic_year_id != year) match = false;
        return match;
    });

    renderClassCards(filtered);
    renderClassSummaryTable(filtered);
}

// Export CSV
function exportCurrentCSV() {
    if (!allSlotsList || allSlotsList.length === 0) {
        EduSync.toast('No timetable data to export.', 'warning');
        return;
    }
    let csv = "ID,Day,Period,Start Time,End Time,Class,Section,Semester,Department,Subject Code,Subject Name,Faculty Name,Classroom,Status\n";
    allSlotsList.forEach(s => {
        csv += `"${s.id}","${s.day_of_week}","${s.period_number}","${s.start_time}","${s.end_time}","${s.class_name || ''}","${s.section_name}","${s.semester_name || ''}","${s.department_name || ''}","${s.subject_code}","${s.subject_name}","${s.faculty_name}","${s.room_number || s.classroom_name}","${s.status}"\n`;
    });
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = `EduSync_Timetables_${new Date().toISOString().slice(0,10)}.csv`;
    link.click();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
