<?php
/**
 * EduSync – Staff / Mentor Dashboard & Mentee Management
 */
$pageTitle = 'Mentor & Mentee – Staff Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$db = getDBConnection();

$departments = $db->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$semesters = $db->query("SELECT id, COALESCE(semester_name, name, CONCAT('Semester ', semester_number)) AS label FROM semesters ORDER BY semester_number")->fetchAll();
$sections = $db->query("SELECT id, name FROM sections ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-people-fill text-primary me-2"></i>Mentor &amp; Mentee Dashboard</h3>
        <p class="text-muted small mb-0">Manage your assigned mentees (5–20 capacity), meeting requests, progress tracking, and private mentoring notes.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Dashboard</a>
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newNoteModal">
            <i class="bi bi-journal-plus me-1"></i>Add Private Note
        </button>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createMeetingModal">
            <i class="bi bi-calendar-plus me-1"></i>Create Meeting
        </button>
    </div>
</div>

<div id="mentorAlertBox"></div>

<!-- A. Mentor Overview Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="text-muted small fw-semibold">Total Assigned Mentees</div>
            <div class="fs-3 fw-bold text-primary mt-1" id="statTotalMentees">0</div>
            <div class="small text-muted">Max Capacity: <span id="statMaxCap">20</span></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="text-muted small fw-semibold">Available Capacity</div>
            <div class="fs-3 fw-bold text-success mt-1" id="statAvailCap">20</div>
            <div class="small text-muted">Slots remaining</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="text-muted small fw-semibold">Pending Requests</div>
            <div class="fs-3 fw-bold text-warning mt-1" id="statPendingReq">0</div>
            <div class="small text-muted">Awaiting action</div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-lg">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="text-muted small fw-semibold">Completed Meetings</div>
            <div class="fs-3 fw-bold text-info mt-1" id="statCompleted">0</div>
            <div class="small text-muted">Logged sessions</div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-lg">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="text-muted small fw-semibold">Upcoming Meetings</div>
            <div class="fs-3 fw-bold text-dark mt-1" id="statUpcoming">0</div>
            <div class="small text-muted">Scheduled / Approved</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<ul class="nav nav-pills mb-3 gap-2" id="mentorTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabMentees" type="button"><i class="bi bi-mortarboard me-1"></i>My Mentees</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabRequests" type="button"><i class="bi bi-inbox me-1"></i>Meeting Requests</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabMeetings" type="button"><i class="bi bi-calendar-event me-1"></i>Meetings</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabNotes" type="button"><i class="bi bi-lock-fill me-1"></i>Private Mentoring Notes</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabUnlockRequests" type="button"><i class="bi bi-shield-lock-fill me-1"></i>Early Logout PIN Requests <span id="unlockPendingBadge" class="badge bg-danger ms-1 d-none">0</span></button></li>
</ul>

<div class="tab-content">
    <!-- B. My Mentees -->
    <div class="tab-pane fade show active" id="tabMentees">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="row g-2 mb-3">
                <div class="col-md-3">
                    <input type="text" id="filterSearch" class="form-control form-control-sm" placeholder="Search name, reg no, email...">
                </div>
                <div class="col-md-2">
                    <select id="filterDept" class="form-select form-select-sm">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="filterSem" class="form-select form-select-sm">
                        <option value="">All Semesters</option>
                        <?php foreach ($semesters as $s): ?>
                            <option value="<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="filterSec" class="form-select form-select-sm">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?= (int)$sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="filterSort" class="form-select form-select-sm">
                        <option value="name_asc">Name (A-Z)</option>
                        <option value="name_desc">Name (Z-A)</option>
                        <option value="reg_asc">Register No</option>
                        <option value="assigned">Recently Assigned</option>
                    </select>
                </div>
                <div class="col-md-1 d-grid">
                    <button type="button" class="btn btn-primary btn-sm" onclick="loadMentees(1)">Filter</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-2">
                    <thead class="table-light small">
                        <tr>
                            <th>Student</th>
                            <th>Register No</th>
                            <th>Dept / Program</th>
                            <th>Year / Sem / Sec</th>
                            <th>Contact</th>
                            <th>Attendance</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="menteesTableBody">
                        <tr><td colspan="8" class="text-center text-muted py-4">Loading mentees...</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-2">
                <small class="text-muted" id="menteesPaginationInfo"></small>
                <div class="btn-group btn-group-sm" id="menteesPaginationBtns"></div>
            </div>
        </div>
    </div>

    <!-- D1. Meeting Requests -->
    <div class="tab-pane fade" id="tabRequests">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Student Meeting Requests</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Student</th>
                            <th>Subject &amp; Agenda</th>
                            <th>Preferred Slot</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="requestsTableBody">
                        <tr><td colspan="6" class="text-center text-muted py-3">Loading requests...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- D2. Mentor Meetings -->
    <div class="tab-pane fade" id="tabMeetings">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Scheduled &amp; Completed Meetings</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Student</th>
                            <th>Topic</th>
                            <th>Date &amp; Time</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Remarks / Follow-up</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="meetingsTableBody">
                        <tr><td colspan="7" class="text-center text-muted py-3">Loading meetings...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- E. Private Mentoring Notes -->
    <div class="tab-pane fade" id="tabNotes">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0"><i class="bi bi-shield-lock text-primary me-2"></i>Private Mentoring Notes</h5>
                    <small class="text-muted">Strictly visible to you (assigned mentor) and authorized HOD.</small>
                </div>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newNoteModal"><i class="bi bi-plus-lg me-1"></i>New Note</button>
            </div>
            <div id="notesListContainer" class="row g-3">
                <div class="col-12 text-center text-muted py-3">Loading private mentoring notes...</div>
            </div>
        </div>
    </div>
</div>

<!-- C & F. Mentee Profile & Progress Modal -->
<div class="modal fade" id="menteeProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-lines-fill text-primary me-2"></i>Mentee Profile &amp; Progress Tracking</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="menteeProfileContent">
                <div class="text-center py-4 text-muted">Loading...</div>
            </div>
        </div>
    </div>
</div>

<!-- Create Meeting Modal -->
<div class="modal fade" id="createMeetingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content border-0 shadow" id="createMeetingForm">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Schedule Mentoring Meeting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Mentee <span class="text-danger">*</span></label>
                    <select class="form-select" name="student_id" id="meetingStudentSelect" required></select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Meeting Title <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="meeting_title" required placeholder="e.g., Mid-Semester Progress Review">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea class="form-control" name="meeting_description" rows="2"></textarea>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" name="meeting_date" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Start <span class="text-danger">*</span></label>
                        <input type="time" class="form-control" name="start_time" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">End</label>
                        <input type="time" class="form-control" name="end_time">
                    </div>
                </div>
                <div>
                    <label class="form-label fw-semibold">Meeting Type</label>
                    <select class="form-select" name="meeting_type">
                        <option value="In-person">In-person</option>
                        <option value="Online">Online</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Schedule Meeting</button>
            </div>
        </form>
    </div>
</div>

<!-- Private Note Modal -->
<div class="modal fade" id="newNoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content border-0 shadow" id="newNoteForm">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-lock-fill text-primary me-2"></i>Add Private Mentoring Note</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Mentee <span class="text-danger">*</span></label>
                        <select class="form-select" name="student_id" id="noteStudentSelect" required></select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Meeting Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" name="note_date" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Follow-Up Date</label>
                        <input type="date" class="form-control" name="follow_up_date">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Discussion Topic <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="discussion_topic" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Student Concerns</label>
                        <textarea class="form-control" name="student_concerns" rows="2"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Academic Guidance</label>
                        <textarea class="form-control" name="academic_guidance" rows="2"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Personal Development Guidance</label>
                        <textarea class="form-control" name="development_guidance" rows="2"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Action Items</label>
                        <textarea class="form-control" name="action_items" rows="2"></textarea>
                    </div>
                </div>
                <div>
                    <label class="form-label fw-semibold">Mentor Remarks</label>
                    <textarea class="form-control" name="mentor_remarks" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Private Note</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentMentees = [];
function esc(v) { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; }
function showAlert(msg, type = 'success') {
    document.getElementById('mentorAlertBox').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
}

async function loadOverview() {
    const res = await fetch('/api/mentor/staff.php?action=overview');
    const j = await res.json();
    if (!j.success) return;
    const d = j.data;
    document.getElementById('statTotalMentees').textContent = d.total_mentees;
    document.getElementById('statMaxCap').textContent = d.max_capacity;
    document.getElementById('statAvailCap').textContent = d.available_capacity;
    document.getElementById('statPendingReq').textContent = d.pending_requests;
    document.getElementById('statCompleted').textContent = d.completed_meetings;
    document.getElementById('statUpcoming').textContent = d.upcoming_meetings;
}

async function loadMentees(page = 1) {
    const params = new URLSearchParams({
        action: 'mentees',
        page,
        search: document.getElementById('filterSearch').value,
        department_id: document.getElementById('filterDept').value,
        semester_id: document.getElementById('filterSem').value,
        section_id: document.getElementById('filterSec').value,
        sort: document.getElementById('filterSort').value
    });
    const res = await fetch('/api/mentor/staff.php?' + params.toString());
    const j = await res.json();
    const tbody = document.getElementById('menteesTableBody');
    if (!j.success || !j.data.items.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No mentees assigned or matching filters.</td></tr>';
        document.getElementById('menteesPaginationInfo').textContent = '';
        document.getElementById('menteesPaginationBtns').innerHTML = '';
        return;
    }

    currentMentees = j.data.items;
    populateMenteeSelects(currentMentees);

    tbody.innerHTML = j.data.items.map(s => {
        const init = (s.name || 'S').charAt(0).toUpperCase();
        const att = s.attendance_pct !== null ? `${s.attendance_pct}%` : 'N/A';
        const attClass = s.attendance_pct === null ? 'bg-light text-dark' : (s.attendance_pct >= 75 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger');
        return `
        <tr>
            <td>
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:34px;height:34px;font-size:0.85rem;">${esc(init)}</div>
                    <div class="fw-semibold">${esc(s.name)}</div>
                </div>
            </td>
            <td class="font-mono small">${esc(s.register_number)}</td>
            <td class="small">${esc(s.department_name || '—')}<div class="text-muted">${esc(s.program_name || '')}</div></td>
            <td class="small">${esc(s.year_name || '—')} &bull; ${esc(s.semester_name || '')} &bull; Sec ${esc(s.section_name || '—')}</td>
            <td class="small">${esc(s.email)}<div class="text-muted">${esc(s.mobile || '')}</div></td>
            <td><span class="badge ${attClass}">${esc(att)}</span></td>
            <td><span class="badge ${s.status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">${esc(s.status)}</span></td>
            <td><button type="button" class="btn btn-sm btn-outline-primary" onclick="viewMenteeProfile(${s.id})"><i class="bi bi-eye me-1"></i>View Profile</button></td>
        </tr>`;
    }).join('');

    document.getElementById('menteesPaginationInfo').textContent = `Showing page ${j.data.page} of ${j.data.total_pages} (${j.data.total} mentees)`;
    let btns = '';
    for (let p = 1; p <= j.data.total_pages; p++) {
        btns += `<button type="button" class="btn ${p === j.data.page ? 'btn-primary' : 'btn-outline-secondary'}" onclick="loadMentees(${p})">${p}</button>`;
    }
    document.getElementById('menteesPaginationBtns').innerHTML = btns;
}

function populateMenteeSelects(items) {
    const opts = items.map(s => `<option value="${s.id}">${esc(s.name)} (${esc(s.register_number)})</option>`).join('');
    document.getElementById('meetingStudentSelect').innerHTML = opts || '<option value="">No mentees</option>';
    document.getElementById('noteStudentSelect').innerHTML = opts || '<option value="">No mentees</option>';
}

async function viewMenteeProfile(studentId) {
    const modal = new bootstrap.Modal(document.getElementById('menteeProfileModal'));
    modal.show();
    const box = document.getElementById('menteeProfileContent');
    box.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading mentee dossier...</div>';
    const res = await fetch(`/api/mentor/staff.php?action=mentee_profile&student_id=${studentId}`);
    const j = await res.json();
    if (!j.success) { box.innerHTML = `<div class="alert alert-danger">${esc(j.message)}</div>`; return; }

    const { student, progress, meetings, notes } = j.data;
    const attPct = progress.attendance_pct !== null ? progress.attendance_pct : 0;
    const marksHtml = progress.marks.length
        ? `<table class="table table-sm table-bordered mb-0"><thead><tr><th>Subject</th><th>CIA 1</th><th>CIA 2</th><th>Assign</th><th>Total</th></tr></thead><tbody>${
            progress.marks.map(m => `<tr><td>${esc(m.subject_code)} - ${esc(m.subject_name)}</td><td>${esc(m.internal_test_1 ?? '—')}</td><td>${esc(m.internal_test_2 ?? '—')}</td><td>${esc(m.assignment_marks ?? '—')}</td><td class="fw-bold">${esc(m.total_marks ?? '—')}</td></tr>`).join('')
          }</tbody></table>`
        : '<div class="text-muted small">No internal marks published yet.</div>';

    box.innerHTML = `
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="p-3 bg-light rounded h-100">
                    <h6 class="fw-bold text-primary mb-2">Personal &amp; Academic Information</h6>
                    <div class="small">
                        <strong>Name:</strong> ${esc(student.name)} (${esc(student.register_number)})<br>
                        <strong>Department:</strong> ${esc(student.department_name || '—')} &bull; ${esc(student.program_name || '')}<br>
                        <strong>Year / Sem / Sec:</strong> ${esc(student.year_name || '—')} / ${esc(student.semester_name || '—')} / ${esc(student.section_name || '—')}<br>
                        <strong>Email / Phone:</strong> ${esc(student.email)} &bull; ${esc(student.mobile || '—')}
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="p-3 bg-light rounded h-100">
                    <h6 class="fw-bold text-success mb-2">Progress Indicators</h6>
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Attendance (${progress.attended_classes}/${progress.total_classes})</span>
                        <strong>${progress.attendance_pct !== null ? progress.attendance_pct + '%' : 'N/A'}</strong>
                    </div>
                    <div class="progress mb-2" style="height:8px;"><div class="progress-bar ${attPct >= 75 ? 'bg-success' : 'bg-danger'}" style="width:${attPct}%"></div></div>
                    <div class="d-flex gap-2 flex-wrap small">
                        <span class="badge bg-primary-subtle text-primary">Assignments Submitted: ${progress.submitted_assignments}</span>
                        <span class="badge bg-info-subtle text-info">Meetings: ${progress.meeting_count}</span>
                        <span class="badge bg-warning-subtle text-warning">Pending Follow-ups: ${progress.pending_followups}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="mb-3"><h6 class="fw-bold">Internal Assessment Marks</h6>${marksHtml}</div>
        <div class="row g-3">
            <div class="col-md-6">
                <h6 class="fw-bold">Meeting History (${meetings.length})</h6>
                <div class="list-group list-group-flush small">${
                    meetings.length ? meetings.map(m => `
                        <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <strong>${esc(m.meeting_title)}</strong> (${esc(m.meeting_date)}) - <span class="badge bg-light text-dark border">${esc(m.completion_status === 'COMPLETED' ? 'COMPLETED' : m.meeting_status)}</span>
                                <div class="text-muted">${esc(m.meeting_summary || m.mentor_remarks || '')}</div>
                            </div>
                            <a href="<?= APP_BASE_PATH ?>/faculty/complete-meeting.php?meeting_id=${m.id}" class="btn btn-sm ${m.completion_status === 'COMPLETED' ? 'btn-outline-primary' : 'btn-success'} text-nowrap">
                                ${m.completion_status === 'COMPLETED' ? 'View / Photos' : 'Complete Meeting'}
                            </a>
                        </div>`).join('') : '<div class="text-muted">No meetings yet.</div>'
                }</div>
            </div>
            <div class="col-md-6">
                <h6 class="fw-bold">Private Mentoring Notes (${notes.length})</h6>
                <div class="list-group list-group-flush small">${
                    notes.length ? notes.map(n => `<div class="list-group-item px-0"><strong>${esc(n.discussion_topic)}</strong> (${esc(n.note_date)})<div class="text-muted">Action: ${esc(n.action_items || '—')} | Follow-up: ${esc(n.follow_up_date || '—')}</div></div>`).join('') : '<div class="text-muted">No private notes yet.</div>'
                }</div>
            </div>
        </div>`;
}

async function loadRequests() {
    const res = await fetch('/api/mentor/staff.php?action=requests');
    const j = await res.json();
    const tbody = document.getElementById('requestsTableBody');
    if (!j.success || !j.data.requests.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No meeting requests found.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.requests.map(r => `
        <tr>
            <td><div class="fw-semibold">${esc(r.student_name)}</div><div class="small font-mono text-muted">${esc(r.register_number)}</div></td>
            <td><div class="fw-semibold">${esc(r.subject)}</div><div class="small text-muted">${esc(r.description || '')}</div></td>
            <td class="small">${esc(r.preferred_date)} &bull; ${esc((r.preferred_time || '').substring(0,5))}</td>
            <td><span class="badge bg-light text-dark border">${esc(r.meeting_type)}</span></td>
            <td><span class="badge bg-secondary-subtle text-dark">${esc(r.request_status)}</span></td>
            <td class="d-flex gap-1 flex-wrap">
                ${r.request_status === 'Pending' ? `
                    <button class="btn btn-success btn-sm" onclick="respondReq(${r.id},'approve')">Approve</button>
                    <button class="btn btn-warning btn-sm" onclick="respondReq(${r.id},'reschedule')">Reschedule</button>
                    <button class="btn btn-danger btn-sm" onclick="respondReq(${r.id},'reject')">Reject</button>
                ` : `<span class="small text-muted">${esc(r.mentor_response || 'Processed')}</span>`}
            </td>
        </tr>`).join('');
}

async function respondReq(id, decision) {
    let payload = { action: 'respond_request', request_id: id, decision };
    if (decision === 'reject') {
        const reason = prompt('Enter rejection reason:');
        if (reason === null) return;
        payload.mentor_response = reason;
    } else if (decision === 'reschedule') {
        const newDate = prompt('Enter new date (YYYY-MM-DD):', '<?= date('Y-m-d') ?>');
        if (!newDate) return;
        const newTime = prompt('Enter new time (HH:MM):', '10:30');
        if (!newTime) return;
        payload.meeting_date = newDate;
        payload.start_time = newTime;
        payload.mentor_response = `Rescheduled to ${newDate} ${newTime}`;
    } else {
        payload.mentor_response = 'Approved by mentor';
    }
    const res = await fetch('/api/mentor/staff.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    const j = await res.json();
    showAlert(j.message, j.success ? 'success' : 'danger');
    loadOverview(); loadRequests(); loadMeetings();
}

async function loadMeetings() {
    const res = await fetch('/api/mentor/staff.php?action=meetings');
    const j = await res.json();
    const tbody = document.getElementById('meetingsTableBody');
    if (!j.success || !j.data.meetings.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No meetings scheduled yet.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.meetings.map(m => `
        <tr>
            <td><div class="fw-semibold">${esc(m.student_name)}</div><div class="small font-mono text-muted">${esc(m.register_number)}</div></td>
            <td class="fw-semibold">${esc(m.meeting_title)}</td>
            <td class="small">${esc(m.meeting_date)} &bull; ${esc((m.start_time || '').substring(0,5))}</td>
            <td><span class="badge bg-light text-dark border">${esc(m.meeting_type)}</span></td>
            <td><span class="badge bg-primary-subtle text-primary">${esc(m.meeting_status)}</span></td>
            <td class="small">${esc(m.mentor_remarks || '—')}${m.follow_up_date ? `<div class="text-info">Follow-up: ${esc(m.follow_up_date)}</div>` : ''}</td>
            <td>
                ${m.completion_status !== 'COMPLETED'
                    ? `<a href="<?= APP_BASE_PATH ?>/faculty/complete-meeting.php?meeting_id=${m.id}" class="btn btn-sm btn-success"><i class="bi bi-camera me-1"></i>Complete Meeting</a>`
                    : `<a href="<?= APP_BASE_PATH ?>/faculty/complete-meeting.php?meeting_id=${m.id}" class="btn btn-sm btn-outline-primary"><i class="bi bi-images me-1"></i>Report &amp; Photos</a>`}
            </td>
        </tr>`).join('');
}

async function loadNotes() {
    const res = await fetch('/api/mentor/staff.php?action=notes');
    const j = await res.json();
    const box = document.getElementById('notesListContainer');
    if (!j.success || !j.data.notes.length) {
        box.innerHTML = '<div class="col-12 text-center text-muted py-3">No private mentoring notes recorded yet.</div>';
        return;
    }
    box.innerHTML = j.data.notes.map(n => `
        <div class="col-md-6">
            <div class="border rounded p-3 h-100 bg-light">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <span class="badge bg-primary-subtle text-primary">${esc(n.student_name)} (${esc(n.register_number)})</span>
                        <h6 class="fw-bold mt-1 mb-0">${esc(n.discussion_topic)}</h6>
                    </div>
                    <small class="text-muted">${esc(n.note_date)}</small>
                </div>
                <div class="small text-dark">
                    ${n.student_concerns ? `<div><strong>Concerns:</strong> ${esc(n.student_concerns)}</div>` : ''}
                    ${n.academic_guidance ? `<div><strong>Academic Guidance:</strong> ${esc(n.academic_guidance)}</div>` : ''}
                    ${n.development_guidance ? `<div><strong>Development:</strong> ${esc(n.development_guidance)}</div>` : ''}
                    ${n.action_items ? `<div><strong>Action Items:</strong> ${esc(n.action_items)}</div>` : ''}
                    ${n.mentor_remarks ? `<div><strong>Remarks:</strong> ${esc(n.mentor_remarks)}</div>` : ''}
                </div>
                ${n.follow_up_date ? `
                <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center small">
                    <span>Follow-up: <strong>${esc(n.follow_up_date)}</strong></span>
                    <button class="btn btn-sm ${n.is_follow_up_done ? 'btn-success' : 'btn-outline-warning'}" onclick="toggleFollowup(${n.id}, ${n.is_follow_up_done ? 0 : 1})">
                        ${n.is_follow_up_done ? 'Follow-up Done' : 'Mark Follow-up Done'}
                    </button>
                </div>` : ''}
            </div>
        </div>`).join('');
}

async function toggleFollowup(id, done) {
    await fetch('/api/mentor/staff.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'toggle_followup', note_id: id, done })
    });
    loadNotes();
}

document.getElementById('createMeetingForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = Object.fromEntries(new FormData(e.target).entries());
    payload.action = 'create_meeting';
    const res = await fetch('/api/mentor/staff.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    const j = await res.json();
    if (j.success) {
        bootstrap.Modal.getInstance(document.getElementById('createMeetingModal')).hide();
        e.target.reset();
        loadOverview(); loadMeetings();
    }
    showAlert(j.message, j.success ? 'success' : 'danger');
});

document.getElementById('newNoteForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = Object.fromEntries(new FormData(e.target).entries());
    payload.action = 'save_note';
    const res = await fetch('/api/mentor/staff.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    const j = await res.json();
    if (j.success) {
        bootstrap.Modal.getInstance(document.getElementById('newNoteModal')).hide();
        e.target.reset();
        loadNotes();
    }
    showAlert(j.message, j.success ? 'success' : 'danger');
});

document.addEventListener('DOMContentLoaded', () => {
    loadOverview();
    loadMentees(1);
    loadRequests();
    loadMeetings();
    loadNotes();
    loadUnlockRequests();
});
</script>

<!-- Student Login Unlock Requests Tab Content (appended into tab-content via JS or placed below) -->
<div class="card card-custom p-4 border-0 shadow-sm mt-4" id="unlockRequestsSection">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="bi bi-shield-lock-fill text-danger me-2"></i>Early Logout PIN Requests</h5>
            <small class="text-muted">Students attempting to log out before completing 15 minutes require a mentor-generated 4-digit authorization PIN.</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadUnlockRequests()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Student &amp; Reg No</th>
                    <th>Dept / Program / Sem</th>
                    <th>Requested At</th>
                    <th>Login / Early Logout</th>
                    <th>Lock Reason</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody id="unlockRequestsBody">
                <tr><td colspan="7" class="text-center text-muted py-3">Loading unlock requests...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- View Unlock Request Modal -->
<div class="modal fade" id="viewUnlockReqModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-shield-lock-fill text-warning me-2"></i>Early Logout PIN Request</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="viewUnlockReqBody">Loading...</div>
        </div>
    </div>
</div>

<script>
async function loadUnlockRequests() {
    const tbody = document.getElementById('unlockRequestsBody');
    const badge = document.getElementById('unlockPendingBadge');
    if (!tbody) return;
    try {
        const res = await fetch('/api/mentor/early-exit-requests.php?action=list').then(r => r.json());
        if (!res.success || !res.data) return;
        const pCount = res.data.pending_count || 0;
        if (badge) {
            badge.textContent = pCount;
            badge.classList.toggle('d-none', pCount === 0);
        }
        const rows = res.data.requests || [];
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No early logout PIN requests yet.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => {
            const stCls = r.request_status === 'COMPLETED' ? 'bg-success' : (r.request_status === 'PIN_SENT' ? 'bg-info text-dark' : (r.request_status === 'REJECTED' ? 'bg-danger' : 'bg-warning text-dark'));
            const curMin = Math.floor((r.current_duration_seconds || 0) / 60);
            const remMin = Math.ceil((r.remaining_required_seconds || 0) / 60);
            return `
                <tr>
                    <td><div class="fw-bold text-dark">${r.student_name}</div><small class="font-mono text-muted">${r.register_number}</small></td>
                    <td class="small">${r.department_name || ''} &bull; ${r.program_name || ''}<br><span class="text-muted">${r.year_name || ''} / ${r.semester_name || ''}</span></td>
                    <td class="small font-mono">${r.requested_at || '—'}</td>
                    <td class="small font-mono">Login: ${r.login_at || '—'}<br>Active: ${curMin}m (${remMin}m left)</td>
                    <td class="small text-muted">${r.request_message || 'Early exit'}</td>
                    <td><span class="badge ${stCls}">${r.request_status}</span></td>
                    <td class="text-end"><button type="button" class="btn btn-sm btn-primary" onclick="openUnlockRequestModal(${r.id})">View Request</button></td>
                </tr>
            `;
        }).join('');
    } catch (e) {}
}

async function openUnlockRequestModal(reqId) {
    const body = document.getElementById('viewUnlockReqBody');
    body.innerHTML = '<div class="text-center py-3"><div class="spinner-border spinner-border-sm"></div></div>';
    new bootstrap.Modal(document.getElementById('viewUnlockReqModal')).show();
    const res = await fetch('/api/mentor/early-exit-requests.php?action=view&request_id=' + reqId).then(r => r.json());
    if (!res.success || !res.data) {
        body.innerHTML = `<div class="alert alert-danger">${res.message || 'Error loading request.'}</div>`;
        return;
    }
    const d = res.data;
    const stu = d.student || {};
    const sess = d.session || {};
    const req = d.request || {};
    const curMin = ((d.current_duration_seconds || 0) / 60).toFixed(1);
    const remMin = ((d.remaining_required_seconds || 0) / 60).toFixed(1);
    const reqMin = Math.round((sess.minimum_duration_seconds || 900) / 60);
    const msgsHtml = (d.messages || []).map(m => `
        <div class="p-2 rounded border mb-2 ${m.is_pin_delivery == 1 ? 'border-success bg-success-subtle' : 'bg-light'} small">
            <div class="d-flex justify-content-between text-muted" style="font-size:0.72rem;"><strong>${m.sender_role}</strong><span>${m.created_at}</span></div>
            <div style="white-space: pre-line;">${m.message_text.replace(/</g,'&lt;')}</div>
        </div>
    `).join('');
    const canAct = !['COMPLETED', 'REJECTED'].includes(req.request_status);
    body.innerHTML = `
        <div class="bg-light p-3 rounded border mb-3 small">
            <div class="row g-2">
                <div class="col-6"><strong>Student:</strong> ${stu.name} (${stu.register_number})</div>
                <div class="col-6"><strong>Status:</strong> <span class="badge bg-primary">${req.request_status}</span></div>
                <div class="col-6"><strong>Required Duration:</strong> ${reqMin} min</div>
                <div class="col-6"><strong>Current / Remaining:</strong> <span class="text-danger fw-bold">${curMin}m (${remMin}m left)</span></div>
                <div class="col-6"><strong>Login Time:</strong> ${sess.login_at || '—'}</div>
                <div class="col-6"><strong>Requested At:</strong> ${req.requested_at || '—'}</div>
            </div>
        </div>
        <h6 class="fw-bold small text-dark mb-2">Private Conversation</h6>
        <div class="mb-3" style="max-height:180px;overflow-y:auto;">${msgsHtml || '<p class="text-muted small">No messages.</p>'}</div>
        <div id="generatedPinResult" class="mb-3"></div>
        ${canAct ? `
        <div class="d-flex gap-2 justify-content-end">
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="rejectUnlockReq(${req.id})">Reject Request</button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="generateUnlockPin(${req.id})"><i class="bi bi-key-fill me-1"></i>Generate 4-Digit PIN</button>
        </div>` : ''}
    `;
    loadUnlockRequests();
}

async function generateUnlockPin(reqId) {
    const res = await fetch('/api/mentor/early-exit-requests.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'generate_pin', request_id: reqId })
    }).then(r => r.json());
    if (res.success && res.data) {
        document.getElementById('generatedPinResult').innerHTML = `
            <div class="alert alert-success small mb-0">
                <strong>4-Digit Unlock PIN Generated &amp; Sent Privately:</strong> <span class="fs-5 font-mono fw-bold ms-1">${res.data.pin}</span>
                <div class="text-muted">Expires in ${res.data.expiry_minutes} minutes (${res.data.expires_at}).</div>
            </div>
        `;
        loadUnlockRequests();
    } else {
        alert(res.message || 'Could not generate PIN.');
    }
}

async function rejectUnlockReq(reqId) {
    const reason = prompt('Enter reason for rejecting unlock request:');
    if (reason === null) return;
    const res = await fetch('/api/mentor/early-exit-requests.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'reject', request_id: reqId, reason: reason.trim() })
    }).then(r => r.json());
    if (res.success) {
        bootstrap.Modal.getInstance(document.getElementById('viewUnlockReqModal'))?.hide();
        loadUnlockRequests();
        showAlert('Unlock request rejected.', 'warning');
    } else {
        alert(res.message || 'Could not reject request.');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
