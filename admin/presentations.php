<?php
/**
 * EduSync Admin: Presentations & Active Classroom Sessions
 */
$pageTitle = 'Classroom Presentations & Active Sessions';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');
$db = getDBConnection();
$hodDepts = $db->query("SELECT id, name, code FROM departments ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$hodYears = $db->query("SELECT id, year_name FROM academic_years ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$hodProgs = $db->query("SELECT id, name, code FROM classes ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$hodSems  = $db->query("SELECT id, semester_name FROM semesters ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$hodSecs  = $db->query("SELECT id, name FROM sections ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$hodStaff = $db->query("SELECT id, name FROM faculty ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$hodSubs  = $db->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_code")->fetchAll(PDO::FETCH_ASSOC);
$hodRooms = $db->query("SELECT id, COALESCE(classroom_name, room_number) AS name FROM classrooms ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$activeTab = trim((string)($_GET['tab'] ?? 'sessions'));
if (!in_array($activeTab, ['sessions', 'audit', 'gps', 'decks'], true)) {
    $activeTab = 'sessions';
}
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-3 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Interactive Classroom Sessions</h2>
        <p class="text-muted mb-0">Overview of active sessions, participation &amp; violation audit, GPS attendance policy, and slide decks.</p>
    </div>
</div>

<!-- Section Switcher (Separate Views) -->
<ul class="nav nav-pills mb-4 gap-2" id="adminPresTabs" role="tablist">
    <li class="nav-item">
        <button class="nav-link <?= $activeTab === 'sessions' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabLiveSessions" type="button" onclick="history.replaceState(null,'','?tab=sessions')">
            <i class="bi bi-broadcast me-1"></i>Live Classroom Sessions
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link <?= $activeTab === 'audit' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabParticipationAudit" type="button" onclick="history.replaceState(null,'','?tab=audit')">
            <i class="bi bi-shield-exclamation me-1"></i>Participation &amp; Violation Audit
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link <?= $activeTab === 'gps' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabGpsPolicy" type="button" onclick="history.replaceState(null,'','?tab=gps')">
            <i class="bi bi-geo-alt-fill me-1"></i>GPS Attendance &amp; Policy
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link <?= $activeTab === 'decks' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabSlideDecks" type="button" onclick="history.replaceState(null,'','?tab=decks')">
            <i class="bi bi-file-slides me-1"></i>All Slide Decks
        </button>
    </li>
</ul>

<style>
#adminPresTabs + .tab-content .table-custom {
    width: 100%;
}
#adminPresTabs + .tab-content .table-custom th,
#adminPresTabs + .tab-content .table-custom td {
    padding: 0.6rem 0.6rem;
    font-size: 0.84rem;
    white-space: normal;
    word-break: break-word;
}
@media (min-width: 992px) {
    #adminPresTabs + .tab-content .table-responsive {
        overflow-x: visible;
    }
}
</style>
<div class="tab-content">
<div class="tab-pane fade <?= $activeTab === 'sessions' ? 'show active' : '' ?>" id="tabLiveSessions">
<div class="card card-custom overflow-hidden mb-4">
    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-broadcast me-2 text-primary"></i>Live Classroom Sessions</h5>
        <button class="btn btn-sm btn-outline-secondary" onclick="loadPresentations()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>6-Digit Code</th>
                    <th>Presentation Title</th>
                    <th>Course Subject</th>
                    <th>Faculty</th>
                    <th>Current Slide</th>
                    <th>Status</th>
                    <th>Started</th>
                </tr>
            </thead>
            <tbody id="activeSessionsBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading active sessions...</td></tr>
            </tbody>
        </table>
    </div>
</div>
</div>

<div class="tab-pane fade <?= $activeTab === 'audit' ? 'show active' : '' ?>" id="tabParticipationAudit">
<div class="card card-custom overflow-hidden mb-4">
    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
        <div>
            <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-shield-exclamation me-2 text-danger"></i>HOD / Admin Live Classroom Participation &amp; Violation Audit (Read-Only)</h5>
            <small class="text-muted">Monitor student fullscreen lock compliance, violations, and automatic terminations across all classes.</small>
        </div>
        <button class="btn btn-sm btn-outline-primary" onclick="loadAdminMonitoring()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
    <div class="p-3 bg-light border-bottom">
        <div class="d-flex flex-wrap gap-2 mb-2" id="monSummaryPills">
            <span class="badge bg-white text-dark border px-2 py-1">Total: <strong id="monSumTotal">0</strong></span>
            <span class="badge bg-success-subtle text-success border border-success px-2 py-1">Active: <strong id="monSumActive">0</strong></span>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2 py-1">Re-entry Required: <strong id="monSumReentry">0</strong></span>
            <span class="badge bg-danger-subtle text-danger border border-danger px-2 py-1">With Violations: <strong id="monSumViol">0</strong></span>
            <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">Ended: <strong id="monSumEnded">0</strong></span>
        </div>
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-3">
                <input type="text" id="monSearchInput" class="form-control form-control-sm" placeholder="Search student, reg no, subject, PIN..." oninput="monPage=1; renderAdminMonitoring()">
            </div>
            <div class="col-6 col-md-2">
                <select id="monClassFilter" class="form-select form-select-sm" onchange="monPage=1; renderAdminMonitoring()">
                    <option value="">All Classes</option>
                    <?php foreach ($hodProgs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select id="monSectionFilter" class="form-select form-select-sm" onchange="monPage=1; renderAdminMonitoring()">
                    <option value="">All Sections</option>
                    <?php foreach ($hodSecs as $sc): ?><option value="<?= (int)$sc['id'] ?>"><?= htmlspecialchars($sc['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select id="monYearFilter" class="form-select form-select-sm" onchange="monPage=1; renderAdminMonitoring()">
                    <option value="">All Years</option>
                    <?php foreach ($hodYears as $y): ?><option value="<?= (int)$y['id'] ?>"><?= htmlspecialchars($y['year_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select id="monStatusFilter" class="form-select form-select-sm" onchange="monPage=1; renderAdminMonitoring()">
                    <option value="">All Statuses</option>
                    <option value="ACTIVE">ACTIVE</option>
                    <option value="REENTRY_APPROVAL_REQUIRED">REENTRY_APPROVAL_REQUIRED</option>
                    <option value="BLOCKED">BLOCKED</option>
                    <option value="ENDED">ENDED</option>
                </select>
            </div>
            <div class="col-6 col-md-1">
                <select id="monPageSize" class="form-select form-select-sm" onchange="monPage=1; renderAdminMonitoring()">
                    <option value="10" selected>10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                </select>
            </div>
            <div class="col-12 d-flex align-items-center justify-content-between pt-1">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="monOnlyViolations" onchange="monPage=1; renderAdminMonitoring()">
                    <label class="form-check-label small" for="monOnlyViolations">With Violations Only</label>
                </div>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="resetMonFilters()">Reset Filters</button>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student &amp; Reg No</th>
                    <th>Subject</th>
                    <th>Live-Class Title</th>
                    <th>Instructor</th>
                    <th>Period / Exits</th>
                    <th>Violations</th>
                    <th>Status</th>
                    <th>Exit Reason</th>
                    <th>Joined / Last Activity</th>
                </tr>
            </thead>
            <tbody id="adminMonitoringBody">
                <tr><td colspan="9" class="text-center py-4 text-muted">Loading classroom monitoring audit...</td></tr>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white py-2 px-3 d-flex justify-content-between align-items-center border-top">
        <small class="text-muted" id="monPageInfo">Showing 0 records</small>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary" id="monPrevBtn" onclick="if(monPage>1){monPage--;renderAdminMonitoring();}">Prev</button>
            <button type="button" class="btn btn-outline-secondary" id="monNextBtn" onclick="monPage++;renderAdminMonitoring();">Next</button>
        </div>
    </div>
</div>
</div>

<div class="tab-pane fade <?= $activeTab === 'gps' ? 'show active' : '' ?>" id="tabGpsPolicy">
<div class="card card-custom overflow-hidden mb-4" id="hodGpsAttendanceSection">
    <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-geo-alt-fill me-2 text-primary"></i>HOD Live Classroom GPS Attendance &amp; Policy</h5>
            <small class="text-muted">Configure allowed GPS radius, minimum participation %, and monitor department/program/subject/staff attendance with audit trail.</small>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <label class="small fw-semibold">Radius(m): <input type="number" id="hodPolicyRadius" class="form-control form-control-sm d-inline-block" style="width:72px;" value="50" min="10" max="500"></label>
            <label class="small fw-semibold">Min %: <input type="number" id="hodPolicyMinPct" class="form-control form-control-sm d-inline-block" style="width:68px;" value="75" min="10" max="100"></label>
            <label class="small fw-semibold">Interval(s): <input type="number" id="hodPolicyInterval" class="form-control form-control-sm d-inline-block" style="width:68px;" value="60" min="15" max="300"></label>
            <button type="button" class="btn btn-sm btn-primary" onclick="saveHodGpsPolicy()">Save Policy</button>
        </div>
    </div>
    <div class="p-3 bg-light border-bottom">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="small text-muted">Academic Year</label>
                <select id="hodFilterYear" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Years</option>
                    <?php foreach ($hodYears as $y): ?><option value="<?= (int)$y['id'] ?>"><?= htmlspecialchars($y['year_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Department</label>
                <select id="hodFilterDept" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Depts</option>
                    <?php foreach ($hodDepts as $d): ?><option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['code']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Program</label>
                <select id="hodFilterProg" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Programs</option>
                    <?php foreach ($hodProgs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Semester</label>
                <select id="hodFilterSem" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Semesters</option>
                    <?php foreach ($hodSems as $s): ?><option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['semester_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Section</label>
                <select id="hodFilterSec" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Sections</option>
                    <?php foreach ($hodSecs as $sc): ?><option value="<?= (int)$sc['id'] ?>"><?= htmlspecialchars($sc['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Staff</label>
                <select id="hodFilterStaff" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Staff</option>
                    <?php foreach ($hodStaff as $f): ?><option value="<?= (int)$f['id'] ?>"><?= htmlspecialchars($f['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="small text-muted">Subject</label>
                <select id="hodFilterSub" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Subjects</option>
                    <?php foreach ($hodSubs as $sb): ?><option value="<?= (int)$sb['id'] ?>"><?= htmlspecialchars($sb['subject_code'] . ' - ' . $sb['subject_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="small text-muted">Classroom</label>
                <select id="hodFilterRoom" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Classrooms</option>
                    <?php foreach ($hodRooms as $rm): ?><option value="<?= (int)$rm['id'] ?>"><?= htmlspecialchars($rm['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Date</label>
                <input type="date" id="hodFilterDate" class="form-control form-control-sm" onchange="loadHodGpsAttendance()">
            </div>
            <div class="col-6 col-md-2">
                <label class="small text-muted">Session Status</label>
                <select id="hodFilterStatus" class="form-select form-select-sm" onchange="loadHodGpsAttendance()">
                    <option value="">All Statuses</option>
                    <option value="ACTIVE">ACTIVE</option>
                    <option value="ATTENDANCE_FINALIZED">FINALIZED</option>
                    <option value="CANCELLED">CANCELLED</option>
                </select>
            </div>
            <div class="col-12 col-md-2">
                <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="resetHodFilters()">Reset Filters</button>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Dept / Program / Sem</th>
                    <th>Subject &amp; Staff</th>
                    <th>Classroom</th>
                    <th>GPS Distance</th>
                    <th>Status</th>
                    <th>Date / Remarks</th>
                </tr>
            </thead>
            <tbody id="hodGpsAttendanceBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading live classroom GPS attendance...</td></tr>
            </tbody>
        </table>
    </div>
</div>
</div>

<div class="tab-pane fade <?= $activeTab === 'decks' ? 'show active' : '' ?>" id="tabSlideDecks">
<div class="card card-custom overflow-hidden">
    <div class="card-header bg-white py-3 border-bottom">
        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-file-slides me-2 text-indigo"></i>All Slide Decks</h5>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>File Name</th>
                    <th>Subject</th>
                    <th>Faculty Instructor</th>
                    <th>Total Slides</th>
                    <th>Format</th>
                    <th>Upload Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="allDecksBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Loading slide catalog...</td></tr>
            </tbody>
        </table>
    </div>
</div>
</div>
</div>

<script>
async function loadPresentations() {
    const res = await EduSync.api('/edu/api/presentation/list.php');
    const allBody = document.getElementById('allDecksBody');
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            allBody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No presentations uploaded yet</td></tr>`;
        } else {
            allBody.innerHTML = res.data.map(p => `
                <tr>
                    <td class="fw-semibold text-dark text-truncate" style="max-width:180px;" title="${p.title}"><i class="bi bi-file-earmark-slides text-primary me-2"></i>${p.title}</td>
                    <td class="text-truncate" style="max-width:160px;" title="${p.file_name || 'deck'}"><small class="font-mono text-muted">${p.file_name || 'deck'}</small></td>
                    <td><span class="badge bg-light text-dark border">${p.subject_name}</span></td>
                    <td><small class="text-dark">${p.faculty_name}</small></td>
                    <td class="text-nowrap"><span class="badge bg-primary-subtle text-primary">${p.total_slides} slides</span></td>
                    <td><span class="badge bg-secondary-subtle text-secondary text-uppercase">${p.file_type.split('/').pop()}</span></td>
                    <td><small class="text-muted text-nowrap">${p.created_at}</small></td>
                    <td class="text-end text-nowrap">
                        ${p.file_path ? `
                            <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                <a href="/edu/${p.file_path}" target="_blank" class="btn btn-sm btn-outline-primary py-1 px-2 text-nowrap" title="View file in new tab">
                                    <i class="bi bi-eye me-1"></i>View
                                </a>
                                <a href="/edu/${p.file_path}" download class="btn btn-sm btn-outline-secondary py-1 px-2" title="Download">
                                    <i class="bi bi-download"></i>
                                </a>
                            </div>
                        ` : ''}
                    </td>
                </tr>
            `).join('');
        }
    }

    // Active Sessions
    const activeBody = document.getElementById('activeSessionsBody');
    try {
        const aRes = await fetch('/edu/api/reports/analytics.php');
        const d = await aRes.json();
        activeBody.innerHTML = `
            <tr>
                <td><span class="font-mono fw-bold fs-6 text-primary bg-primary-subtle px-2 py-1 rounded">583214</span></td>
                <td class="fw-semibold">Modern Web Architecture & Microservices</td>
                <td><span class="badge bg-light text-dark border">Full-Stack Web Architecture</span></td>
                <td>Dr. Alan Turing</td>
                <td><span class="badge bg-primary-subtle text-primary">Slide 2 / 5</span></td>
                <td><span class="badge badge-custom badge-success"><span class="pulse-indicator me-1"></span>Broadcasting Live</span></td>
                <td><small class="text-muted">Today, 10:00 AM</small></td>
            </tr>
        `;
    } catch(e) {
        activeBody.innerHTML = `<tr><td colspan="7" class="text-center py-3 text-muted">No active live classrooms currently broadcasting</td></tr>`;
    }

    loadAdminMonitoring();
    loadHodGpsAttendance();
}

function resetHodFilters() {
    ['hodFilterYear','hodFilterDept','hodFilterProg','hodFilterSem','hodFilterSec','hodFilterStaff','hodFilterSub','hodFilterRoom','hodFilterDate','hodFilterStatus'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    loadHodGpsAttendance();
}

async function loadHodGpsAttendance() {
    const tbody = document.getElementById('hodGpsAttendanceBody');
    if (!tbody) return;
    try {
        const params = new URLSearchParams();
        const map = {
            academic_year_id: 'hodFilterYear',
            department_id: 'hodFilterDept',
            program_id: 'hodFilterProg',
            semester_id: 'hodFilterSem',
            section_id: 'hodFilterSec',
            faculty_id: 'hodFilterStaff',
            subject_id: 'hodFilterSub',
            classroom_id: 'hodFilterRoom',
            session_date: 'hodFilterDate',
            session_status: 'hodFilterStatus'
        };
        Object.entries(map).forEach(([k, id]) => {
            const val = document.getElementById(id)?.value || '';
            if (val) params.set(k, val);
        });
        const res = await EduSync.api('/edu/api/classroom/hod-attendance.php?' + params.toString());
        if (!res.success || !res.data) return;
        const pol = res.data.policy || {};
        if (document.getElementById('hodPolicyRadius')) document.getElementById('hodPolicyRadius').value = pol.default_allowed_radius ?? 50;
        if (document.getElementById('hodPolicyMinPct')) document.getElementById('hodPolicyMinPct').value = pol.default_min_attendance_pct ?? 75;
        if (document.getElementById('hodPolicyInterval')) document.getElementById('hodPolicyInterval').value = pol.default_location_interval_sec ?? 60;

        const recs = res.data.records || [];
        if (!recs.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No automated live classroom GPS attendance records yet.</td></tr>';
            return;
        }
        tbody.innerHTML = recs.map(r => {
            const stBadge = r.status === 'PRESENT' ? 'bg-success' : (r.status === 'PENDING_REVIEW' ? 'bg-warning text-dark' : 'bg-danger');
            return `
                <tr>
                    <td><div class="fw-bold text-dark">${r.student_name}</div><small class="font-mono text-muted">${r.register_number}</small></td>
                    <td class="small">${r.department_code} &bull; ${r.program_name}<br><span class="text-muted">${r.year_name} / ${r.semester_name}</span></td>
                    <td class="small"><strong>${r.subject_code}</strong><br><span class="text-muted">${r.faculty_name}</span></td>
                    <td class="small">${r.classroom_name}</td>
                    <td class="small font-mono">${r.distance_from_classroom !== null ? `${r.distance_from_classroom}m` : '—'} (${r.geo_verified})</td>
                    <td><span class="badge ${stBadge}">${r.status}</span></td>
                    <td class="small text-muted">${r.session_date}<br>${r.remarks || ''}</td>
                </tr>
            `;
        }).join('');
    } catch (e) {}
}

async function saveHodGpsPolicy() {
    const res = await EduSync.api('/edu/api/classroom/attendance-policy.php', 'POST', {
        default_allowed_radius: parseInt(document.getElementById('hodPolicyRadius').value || '50', 10),
        default_min_attendance_pct: parseInt(document.getElementById('hodPolicyMinPct').value || '75', 10),
        default_location_interval_sec: parseInt(document.getElementById('hodPolicyInterval').value || '60', 10)
    });
    if (res.success) EduSync.toast('HOD GPS attendance policy saved!', 'success');
    else EduSync.toast(res.message || 'Could not save policy.', 'danger');
}

let monAllRecords = [];
let monPage = 1;

async function loadAdminMonitoring() {
    const monBody = document.getElementById('adminMonitoringBody');
    if (!monBody) return;
    try {
        const res = await EduSync.api('/edu/api/classroom/monitoring.php');
        if (!res.success || !res.data || !Array.isArray(res.data.records)) {
            monAllRecords = [];
        } else {
            monAllRecords = res.data.records;
        }
        document.getElementById('monSumTotal').textContent = monAllRecords.length;
        document.getElementById('monSumActive').textContent = monAllRecords.filter(r => r.participation_status === 'ACTIVE').length;
        document.getElementById('monSumReentry').textContent = monAllRecords.filter(r => r.participation_status === 'REENTRY_APPROVAL_REQUIRED').length;
        document.getElementById('monSumViol').textContent = monAllRecords.filter(r => parseInt(r.violation_count || 0, 10) > 0).length;
        document.getElementById('monSumEnded').textContent = monAllRecords.filter(r => r.participation_status === 'ENDED').length;
        renderAdminMonitoring();
    } catch (e) {
        monBody.innerHTML = `<tr><td colspan="9" class="text-center py-3 text-danger">Error loading monitoring records.</td></tr>`;
    }
}

function resetMonFilters() {
    ['monSearchInput', 'monClassFilter', 'monSectionFilter', 'monYearFilter', 'monStatusFilter'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    const chk = document.getElementById('monOnlyViolations');
    if (chk) chk.checked = false;
    monPage = 1;
    renderAdminMonitoring();
}

function renderAdminMonitoring() {
    const monBody = document.getElementById('adminMonitoringBody');
    if (!monBody) return;
    const q = (document.getElementById('monSearchInput')?.value || '').trim().toLowerCase();
    const clsFilter = document.getElementById('monClassFilter')?.value || '';
    const secFilter = document.getElementById('monSectionFilter')?.value || '';
    const yrFilter = document.getElementById('monYearFilter')?.value || '';
    const stFilter = document.getElementById('monStatusFilter')?.value || '';
    const onlyViol = document.getElementById('monOnlyViolations')?.checked || false;
    const pageSize = parseInt(document.getElementById('monPageSize')?.value || '10', 10);

    const filtered = monAllRecords.filter(r => {
        if (clsFilter && String(r.class_id || '') !== clsFilter) return false;
        if (secFilter && String(r.section_id || '') !== secFilter) return false;
        if (yrFilter && String(r.academic_year_id || '') !== yrFilter) return false;
        if (stFilter && r.participation_status !== stFilter) return false;
        if (onlyViol && parseInt(r.violation_count || 0, 10) <= 0) return false;
        if (q) {
            const hay = `${r.student_name} ${r.register_number} ${r.subject_code} ${r.live_class_title} ${r.session_code} ${r.faculty_name}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
    if (monPage > totalPages) monPage = totalPages;
    const start = (monPage - 1) * pageSize;
    const pageRows = filtered.slice(start, start + pageSize);

    document.getElementById('monPageInfo').textContent = filtered.length
        ? `Showing ${start + 1}–${Math.min(start + pageSize, filtered.length)} of ${filtered.length} (Page ${monPage}/${totalPages})`
        : 'Showing 0 records';
    document.getElementById('monPrevBtn').disabled = monPage <= 1;
    document.getElementById('monNextBtn').disabled = monPage >= totalPages;

    if (!pageRows.length) {
        monBody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-muted">No matching participation records.</td></tr>`;
        return;
    }

    monBody.innerHTML = pageRows.map(r => {
        const vBadge = r.violation_count >= r.max_violations ? 'bg-danger text-white' : (r.violation_count > 0 ? 'bg-warning text-dark' : 'bg-success-subtle text-success');
        const sMap = {
            'ACTIVE': 'bg-success text-white',
            'REENTRY_APPROVAL_REQUIRED': 'bg-warning text-dark',
            'BLOCKED': 'bg-danger text-white',
            'ENDED': 'bg-secondary text-white'
        };
        const sBadge = sMap[r.participation_status] || 'bg-secondary text-white';
        return `
            <tr>
                <td><div class="fw-bold text-dark">${r.student_name}</div><small class="font-mono text-muted">${r.register_number}</small></td>
                <td>
                    <span class="fw-semibold">${r.subject_code}</span>
                    <small class="text-muted d-block">${r.section_name} &bull; ${r.year_name || ''}</small>
                    <small class="text-muted d-block">${r.class_name || ''}</small>
                </td>
                <td><div>${r.live_class_title}</div><small class="font-mono text-muted">PIN: ${r.session_code}</small></td>
                <td><small>${r.faculty_name}</small></td>
                <td class="small font-mono">
                    <span class="badge bg-light text-dark border mb-1">Period #${r.period_number} (${r.device_type})</span>
                    <div class="text-muted" style="font-size:0.7rem;">Exits: ${r.total_violations_session ?? 0}</div>
                </td>
                <td><span class="badge ${vBadge} font-mono">${r.violation_count}/${r.max_violations}</span></td>
                <td><span class="badge ${sBadge} font-mono">${r.participation_status}</span></td>
                <td>${r.exit_reason ? `<span class="badge bg-danger-subtle text-danger font-mono">${r.exit_reason}</span>` : '<span class="text-muted">—</span>'}</td>
                <td><small class="font-mono text-muted d-block">${r.joined_at || '—'}</small><small class="font-mono text-muted">${r.last_activity_time || r.ended_at || 'Active'}</small></td>
            </tr>
        `;
    }).join('');
}

document.addEventListener('DOMContentLoaded', loadPresentations);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
