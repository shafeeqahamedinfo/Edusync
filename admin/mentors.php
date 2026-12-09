<?php
/**
 * EduSync – HOD / Admin Mentor & Mentee Governance Portal
 */
$pageTitle = 'Mentor Management – HOD Administration';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Admin');
$db = getDBConnection();

$departments = $db->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$programs = $db->query("SELECT id, name FROM classes ORDER BY name")->fetchAll();
$years = $db->query("SELECT id, year_name FROM academic_years ORDER BY year_name DESC")->fetchAll();
$semesters = $db->query("SELECT id, COALESCE(semester_name, name, CONCAT('Semester ', semester_number)) AS label FROM semesters ORDER BY semester_number")->fetchAll();
$sections = $db->query("SELECT id, name FROM sections ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-diagram-3-fill text-primary me-2"></i>Mentor &amp; Mentee Management (HOD)</h3>
        <p class="text-muted small mb-0">Assign, reassign, balance automatically (5–20 mentees per mentor), and monitor department mentoring activity.</p>
    </div>
    <a href="/edu/admin/dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Dashboard</a>
</div>

<div id="hodMentorAlert"></div>

<!-- A. Mentor Overview -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="small text-muted fw-semibold">Total Staff</div>
            <div class="fs-3 fw-bold text-dark mt-1" id="ovStaff">0</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="small text-muted fw-semibold">Active Mentors</div>
            <div class="fs-3 fw-bold text-primary mt-1" id="ovMentors">0</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="small text-muted fw-semibold">Assigned Students</div>
            <div class="fs-3 fw-bold text-success mt-1" id="ovAssigned">0</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="small text-muted fw-semibold">Without Mentors</div>
            <div class="fs-3 fw-bold text-danger mt-1" id="ovUnassigned">0</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="small text-muted fw-semibold">With Capacity</div>
            <div class="fs-3 fw-bold text-info mt-1" id="ovWithCap">0</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card card-custom p-3 border-0 shadow-sm h-100">
            <div class="small text-muted fw-semibold">At Max (20)</div>
            <div class="fs-3 fw-bold text-warning mt-1" id="ovAtMax">0</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<ul class="nav nav-pills mb-3 gap-2" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabAssignments" type="button"><i class="bi bi-person-plus-fill me-1"></i>Assignment Management</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabAutoAssign" type="button"><i class="bi bi-magic me-1"></i>Automatic Assignment</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabMonitoring" type="button"><i class="bi bi-bar-chart-fill me-1"></i>Mentor Monitoring</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabMeetingReports" type="button"><i class="bi bi-camera-fill me-1"></i>Mentoring Meeting Reports</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabHistory" type="button"><i class="bi bi-clock-history me-1"></i>Assignment History</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabLoginLock" type="button" onclick="loadHodLoginLock()"><i class="bi bi-shield-lock-fill me-1"></i>Login Lock &amp; Policy</button></li>
</ul>

<div class="tab-content">
    <!-- B. Assignment Management -->
    <div class="tab-pane fade show active" id="tabAssignments">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="row g-2 mb-3">
                <div class="col-md-2">
                    <select id="fDept" class="form-select form-select-sm"><option value="">All Departments</option><?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?></select>
                </div>
                <div class="col-md-2">
                    <select id="fProg" class="form-select form-select-sm"><option value="">All Programs</option><?php foreach ($programs as $p) echo "<option value='{$p['id']}'>" . htmlspecialchars($p['name']) . "</option>"; ?></select>
                </div>
                <div class="col-md-2">
                    <select id="fYear" class="form-select form-select-sm"><option value="">All Years</option><?php foreach ($years as $y) echo "<option value='{$y['id']}'>" . htmlspecialchars($y['year_name']) . "</option>"; ?></select>
                </div>
                <div class="col-md-2">
                    <select id="fSem" class="form-select form-select-sm"><option value="">All Semesters</option><?php foreach ($semesters as $s) echo "<option value='{$s['id']}'>" . htmlspecialchars($s['label']) . "</option>"; ?></select>
                </div>
                <div class="col-md-1">
                    <select id="fSec" class="form-select form-select-sm"><option value="">Sec</option><?php foreach ($sections as $sec) echo "<option value='{$sec['id']}'>" . htmlspecialchars($sec['name']) . "</option>"; ?></select>
                </div>
                <div class="col-md-2">
                    <select id="fAssigned" class="form-select form-select-sm">
                        <option value="">All Students</option>
                        <option value="unassigned">Unassigned Only</option>
                        <option value="assigned">Assigned Only</option>
                    </select>
                </div>
                <div class="col-md-1 d-grid">
                    <button type="button" class="btn btn-primary btn-sm" onclick="loadStudents()">Filter</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Student</th>
                            <th>Dept / Program / Sem / Sec</th>
                            <th>Current Mentor</th>
                            <th>Assign / Reassign</th>
                            <th>Remove</th>
                        </tr>
                    </thead>
                    <tbody id="hodStudentsBody">
                        <tr><td colspan="5" class="text-center text-muted py-4">Loading students...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- C. Automatic Assignment -->
    <div class="tab-pane fade" id="tabAutoAssign">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-2">Balanced Automatic Mentor Assignment</h5>
            <p class="text-muted small mb-3">Select unassigned students below and preview a balanced distribution across eligible mentors (strictly respecting the 20-mentee cap) before confirming.</p>
            <div class="row g-2 mb-3">
                <div class="col-md-3"><select id="autoDept" class="form-select form-select-sm"><option value="">All Departments</option><?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?></select></div>
                <div class="col-md-2"><select id="autoSem" class="form-select form-select-sm"><option value="">All Semesters</option><?php foreach ($semesters as $s) echo "<option value='{$s['id']}'>" . htmlspecialchars($s['label']) . "</option>"; ?></select></div>
                <div class="col-md-2"><select id="autoSec" class="form-select form-select-sm"><option value="">All Sections</option><?php foreach ($sections as $sec) echo "<option value='{$sec['id']}'>" . htmlspecialchars($sec['name']) . "</option>"; ?></select></div>
                <div class="col-md-2 d-grid"><button type="button" class="btn btn-outline-primary btn-sm" onclick="loadAutoStudents()">Load Unassigned</button></div>
                <div class="col-md-3 d-grid"><button type="button" class="btn btn-primary btn-sm" onclick="previewAutoAssign()"><i class="bi bi-eye me-1"></i>Preview Balanced Assignment</button></div>
            </div>

            <div class="row g-3">
                <div class="col-md-5">
                    <div class="border rounded p-3 bg-light" style="max-height:340px; overflow:auto;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong class="small">Select Unassigned Students</strong>
                            <button type="button" class="btn btn-link btn-sm p-0" onclick="toggleAllAuto(true)">Select All</button>
                        </div>
                        <div id="autoStudentList" class="small text-muted">Click "Load Unassigned" to list students without a mentor.</div>
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="border rounded p-3 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong class="small">Proposed Distribution Preview</strong>
                            <button type="button" class="btn btn-success btn-sm d-none" id="btnConfirmAuto" onclick="confirmAutoAssign()"><i class="bi bi-check2-circle me-1"></i>Confirm Assignments</button>
                        </div>
                        <div id="autoPreviewBox" class="small text-muted">Preview will appear here before any database changes occur.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- D. Mentor Performance Monitoring -->
    <div class="tab-pane fade" id="tabMonitoring">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold mb-0">Department Mentor Performance Monitoring</h5>
                    <small class="text-muted">Tracks mentor capacity (5–20), meetings, overdue follow-ups, and activity without exposing private notes.</small>
                </div>
                <div class="d-flex gap-2">
                    <select id="monDept" class="form-select form-select-sm" onchange="loadMonitoring()">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?>
                    </select>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Mentor</th>
                            <th>Staff ID</th>
                            <th>Department</th>
                            <th>Mentees / 20</th>
                            <th>Completed</th>
                            <th>Pending</th>
                            <th>Overdue Follow-ups</th>
                            <th>Last Activity</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="hodMonitoringBody">
                        <tr><td colspan="9" class="text-center text-muted py-4">Loading mentor performance...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Mentoring Meeting Reports (HOD View) -->
    <div class="tab-pane fade" id="tabMeetingReports">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Mentoring Meeting Reports &amp; Evidence</h5>
            <div class="row g-2 mb-3">
                <div class="col-md-2"><select id="repMentor" class="form-select form-select-sm"><option value="">All Mentors</option></select></div>
                <div class="col-md-2"><select id="repDept" class="form-select form-select-sm"><option value="">All Departments</option><?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?></select></div>
                <div class="col-md-2"><select id="repProg" class="form-select form-select-sm"><option value="">All Programs</option><?php foreach ($programs as $p) echo "<option value='{$p['id']}'>" . htmlspecialchars($p['name']) . "</option>"; ?></select></div>
                <div class="col-md-2"><input type="date" id="repDate" class="form-control form-control-sm"></div>
                <div class="col-md-2 d-grid"><button type="button" class="btn btn-primary btn-sm" onclick="loadMeetingReports()">Filter Reports</button></div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Mentor</th>
                            <th>Mentee &amp; Reg No</th>
                            <th>Meeting Date</th>
                            <th>Status</th>
                            <th>Summary</th>
                            <th>Photos</th>
                            <th>Follow-up</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="hodMeetingReportsBody">
                        <tr><td colspan="8" class="text-center text-muted py-4">Loading meeting reports...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Assignment History -->
    <div class="tab-pane fade" id="tabHistory">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Mentor Assignment Audit History</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Timestamp</th>
                            <th>Student</th>
                            <th>Action</th>
                            <th>Previous Mentor</th>
                            <th>New Mentor</th>
                            <th>Reason</th>
                            <th>Changed By</th>
                        </tr>
                    </thead>
                    <tbody id="hodHistoryBody">
                        <tr><td colspan="7" class="text-center text-muted py-4">Loading history...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Assign / Reassign Modal -->
<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content border-0 shadow" id="assignForm">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="assignModalTitle">Assign Mentor</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="assignStudentId">
                <input type="hidden" id="assignAction" value="assign">
                <div class="mb-3 small text-muted" id="assignStudentLabel"></div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Mentor (Max 20 Active Mentees) <span class="text-danger">*</span></label>
                    <select class="form-select" id="assignMentorSelect" required></select>
                </div>
                <div>
                    <label class="form-label fw-semibold">Reason / Remarks</label>
                    <input type="text" class="form-control" id="assignReason" placeholder="e.g., Initial semester mentoring allocation">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Assignment</button>
            </div>
        </form>
    </div>
</div>

<script>
let mentorsCache = [];
let autoPlanCache = [];

function esc(v) { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; }
function showHodAlert(msg, type = 'success') {
    document.getElementById('hodMentorAlert').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
}

async function loadOverview() {
    const res = await fetch('/edu/api/mentor/hod.php?action=overview');
    const j = await res.json();
    if (!j.success) return;
    const d = j.data;
    document.getElementById('ovStaff').textContent = d.total_staff;
    document.getElementById('ovMentors').textContent = d.active_mentors;
    document.getElementById('ovAssigned').textContent = d.assigned_students;
    document.getElementById('ovUnassigned').textContent = d.unassigned_students;
    document.getElementById('ovWithCap').textContent = d.mentors_with_capacity;
    document.getElementById('ovAtMax').textContent = d.mentors_at_max_capacity;
}

async function loadMonitoring() {
    const dept = document.getElementById('monDept').value;
    const res = await fetch('/edu/api/mentor/hod.php?action=mentors' + (dept ? `&department_id=${dept}` : ''));
    const j = await res.json();
    if (!j.success) return;
    mentorsCache = j.data.mentors;
    const tbody = document.getElementById('hodMonitoringBody');
    if (!mentorsCache.length) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-3">No staff found.</td></tr>';
        return;
    }
    tbody.innerHTML = mentorsCache.map(m => {
        const capBadge = m.total_mentees >= 20 ? 'bg-danger-subtle text-danger' : (m.total_mentees >= 5 ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning');
        return `
        <tr>
            <td><div class="fw-semibold">${esc(m.mentor_name)}</div><div class="small text-muted">${esc(m.designation || 'Faculty')}</div></td>
            <td class="font-mono small">${esc(m.employee_id)}</td>
            <td class="small">${esc(m.department_name || '—')}</td>
            <td><span class="badge ${capBadge}">${m.total_mentees} / 20</span></td>
            <td>${m.completed_meetings}</td>
            <td>${m.pending_meetings}</td>
            <td>${m.overdue_followups > 0 ? `<span class="badge bg-danger-subtle text-danger">${m.overdue_followups}</span>` : '0'}</td>
            <td class="small text-muted">${esc(m.last_activity || 'No activity')}</td>
            <td><span class="badge ${m.mentor_status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">${esc(m.mentor_status)}</span></td>
        </tr>`;
    }).join('');
}

async function loadStudents() {
    const params = new URLSearchParams({
        action: 'students',
        department_id: document.getElementById('fDept').value,
        program_id: document.getElementById('fProg').value,
        year_id: document.getElementById('fYear').value,
        semester_id: document.getElementById('fSem').value,
        section_id: document.getElementById('fSec').value,
        assigned: document.getElementById('fAssigned').value
    });
    const res = await fetch('/edu/api/mentor/hod.php?' + params.toString());
    const j = await res.json();
    const tbody = document.getElementById('hodStudentsBody');
    if (!j.success || !j.data.students.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No students found matching filters.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.students.map(s => `
        <tr>
            <td><div class="fw-semibold">${esc(s.name)}</div><div class="small font-mono text-muted">${esc(s.register_number)}</div></td>
            <td class="small">${esc(s.department_name || '—')} &bull; ${esc(s.program_name || '')}<div class="text-muted">${esc(s.year_name || '')} &bull; ${esc(s.semester_name || '')} &bull; Sec ${esc(s.section_name || '—')}</div></td>
            <td>${s.mentor_name ? `<span class="badge bg-success-subtle text-success">${esc(s.mentor_name)} (${esc(s.mentor_emp_id || '')})</span>` : '<span class="badge bg-warning-subtle text-warning">Unassigned</span>'}</td>
            <td>
                <button type="button" class="btn btn-sm ${s.mentor_id ? 'btn-outline-primary' : 'btn-primary'}" onclick="openAssignModal(${s.id}, '${esc(s.name)}', '${esc(s.register_number)}', ${s.mentor_id ? 'true' : 'false'})">
                    ${s.mentor_id ? 'Reassign' : 'Assign Mentor'}
                </button>
            </td>
            <td>
                ${s.mentor_id ? `<button type="button" class="btn btn-sm btn-outline-danger" onclick="removeAssignment(${s.id})">Remove</button>` : '—'}
            </td>
        </tr>`).join('');
}

function openAssignModal(studentId, name, regNo, isReassign) {
    document.getElementById('assignStudentId').value = studentId;
    document.getElementById('assignAction').value = isReassign ? 'reassign' : 'assign';
    document.getElementById('assignModalTitle').textContent = isReassign ? 'Reassign Mentor' : 'Assign Mentor';
    document.getElementById('assignStudentLabel').innerHTML = `Student: <strong>${esc(name)}</strong> (${esc(regNo)})`;
    const sel = document.getElementById('assignMentorSelect');
    sel.innerHTML = mentorsCache.map(m => {
        const full = m.total_mentees >= 20 || m.mentor_status !== 'active';
        return `<option value="${m.mentor_id}" ${full ? 'disabled' : ''}>${esc(m.mentor_name)} (${m.total_mentees}/20)${full ? ' - CAPACITY FULL' : ''}</option>`;
    }).join('');
    new bootstrap.Modal(document.getElementById('assignModal')).show();
}

document.getElementById('assignForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        action: document.getElementById('assignAction').value,
        student_id: document.getElementById('assignStudentId').value,
        mentor_id: document.getElementById('assignMentorSelect').value,
        reason: document.getElementById('assignReason').value
    };
    const res = await fetch('/edu/api/mentor/hod.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    const j = await res.json();
    if (j.success) {
        bootstrap.Modal.getInstance(document.getElementById('assignModal')).hide();
        loadOverview(); loadMonitoring(); loadStudents(); loadHistory();
    }
    showHodAlert(j.message, j.success ? 'success' : 'danger');
});

async function removeAssignment(studentId) {
    const reason = prompt('Enter reason for removing mentor assignment:');
    if (!reason) return;
    const res = await fetch('/edu/api/mentor/hod.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'remove', student_id: studentId, reason })
    });
    const j = await res.json();
    showHodAlert(j.message, j.success ? 'success' : 'danger');
    loadOverview(); loadMonitoring(); loadStudents(); loadHistory();
}

async function loadAutoStudents() {
    const params = new URLSearchParams({
        action: 'students',
        assigned: 'unassigned',
        department_id: document.getElementById('autoDept').value,
        semester_id: document.getElementById('autoSem').value,
        section_id: document.getElementById('autoSec').value
    });
    const res = await fetch('/edu/api/mentor/hod.php?' + params.toString());
    const j = await res.json();
    const box = document.getElementById('autoStudentList');
    if (!j.success || !j.data.students.length) {
        box.innerHTML = '<div class="text-muted">All matching students already have mentors.</div>';
        return;
    }
    box.innerHTML = j.data.students.map(s => `
        <label class="d-flex align-items-center gap-2 py-1 border-bottom">
            <input type="checkbox" class="form-check-input auto-stu-cb" value="${s.id}" checked>
            <span><strong>${esc(s.name)}</strong> (${esc(s.register_number)})</span>
        </label>`).join('');
}

function toggleAllAuto(val) {
    document.querySelectorAll('.auto-stu-cb').forEach(cb => cb.checked = val);
}

async function previewAutoAssign() {
    const ids = Array.from(document.querySelectorAll('.auto-stu-cb:checked')).map(cb => parseInt(cb.value, 10));
    if (!ids.length) { alert('Select at least one unassigned student first.'); return; }
    const res = await fetch('/edu/api/mentor/hod.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'auto_preview', student_ids: ids, department_id: document.getElementById('autoDept').value })
    });
    const j = await res.json();
    if (!j.success) { showHodAlert(j.message, 'danger'); return; }
    autoPlanCache = j.data.plan || [];
    const btn = document.getElementById('btnConfirmAuto');
    btn.classList.toggle('d-none', autoPlanCache.length === 0);

    let html = '';
    if (j.data.unassigned_count > 0) {
        html += `<div class="alert alert-warning py-2 small">Insufficient mentor capacity: <strong>${j.data.unassigned_count}</strong> student(s) could not be assigned.</div>`;
    }
    html += `<table class="table table-sm table-bordered mb-0"><thead><tr><th>Mentor</th><th>Current</th><th>New</th><th>Final</th></tr></thead><tbody>${
        j.data.mentor_summary.map(m => `<tr><td>${esc(m.mentor_name)}</td><td>${m.current_count}</td><td class="text-primary fw-bold">+${m.new_assignments}</td><td class="fw-bold">${m.final_count} / 20</td></tr>`).join('')
    }</tbody></table>`;
    document.getElementById('autoPreviewBox').innerHTML = html;
}

async function confirmAutoAssign() {
    if (!autoPlanCache.length) return;
    const res = await fetch('/edu/api/mentor/hod.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'auto_confirm', plan: autoPlanCache })
    });
    const j = await res.json();
    showHodAlert(j.message, j.success ? 'success' : 'danger');
    document.getElementById('btnConfirmAuto').classList.add('d-none');
    autoPlanCache = [];
    loadOverview(); loadMonitoring(); loadStudents(); loadAutoStudents(); loadHistory();
}

async function loadHistory() {
    const res = await fetch('/edu/api/mentor/hod.php?action=history');
    const j = await res.json();
    const tbody = document.getElementById('hodHistoryBody');
    if (!j.success || !j.data.history.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No assignment history recorded yet.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.history.map(h => `
        <tr>
            <td class="small text-muted">${esc(h.changed_at)}</td>
            <td><div class="fw-semibold">${esc(h.student_name)}</div><div class="small font-mono text-muted">${esc(h.register_number)}</div></td>
            <td><span class="badge bg-info-subtle text-info">${esc(h.action_type)}</span></td>
            <td class="small">${esc(h.previous_mentor_name || '—')}</td>
            <td class="small">${esc(h.new_mentor_name || '—')}</td>
            <td class="small">${esc(h.change_reason || '—')}</td>
            <td class="small">${esc(h.changed_by_user || 'System')}</td>
        </tr>`).join('');
}

document.addEventListener('DOMContentLoaded', async () => {
    loadOverview();
    await loadMonitoring();
    populateReportMentors();
    loadStudents();
    loadMeetingReports();
    loadHistory();
});

function populateReportMentors() {
    const sel = document.getElementById('repMentor');
    if (!sel) return;
    sel.innerHTML = '<option value="">All Mentors</option>' +
        mentorsCache.map(m => `<option value="${m.mentor_id}">${esc(m.mentor_name)}</option>`).join('');
}

async function loadMeetingReports() {
    const params = new URLSearchParams({
        action: 'meeting_reports',
        mentor_id: document.getElementById('repMentor').value,
        department_id: document.getElementById('repDept').value,
        program_id: document.getElementById('repProg').value,
        meeting_date: document.getElementById('repDate').value
    });
    const res = await fetch('/edu/api/mentor/hod.php?' + params.toString());
    const j = await res.json();
    const tbody = document.getElementById('hodMeetingReportsBody');
    if (!j.success || !j.data.reports.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">No meeting reports found.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.reports.map(r => `
        <tr>
            <td class="small fw-semibold">${esc(r.mentor_name)}<div class="text-muted font-mono">${esc(r.mentor_staff_id)}</div></td>
            <td class="small"><strong>${esc(r.student_name)}</strong><div class="text-muted font-mono">${esc(r.register_number)}</div></td>
            <td class="small">${esc(r.actual_meeting_date || r.meeting_date)}<div class="text-muted">${esc(r.meeting_type)}</div></td>
            <td><span class="badge ${r.completion_status === 'COMPLETED' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning'}">${esc(r.completion_status || r.meeting_status)}</span></td>
            <td class="small text-truncate" style="max-width:220px;">${esc(r.meeting_summary || r.meeting_title || '—')}</td>
            <td><span class="badge bg-info-subtle text-info">${r.photo_count} photo(s)</span></td>
            <td class="small">${r.follow_up_required ? esc(r.follow_up_date || 'Required') : 'No'}</td>
            <td><button type="button" class="btn btn-sm btn-outline-primary" onclick="viewHodMeetingDetail(${r.id})">View Report</button></td>
        </tr>`).join('');
}

async function viewHodMeetingDetail(meetingId) {
    const res = await fetch(`/edu/api/mentor/hod.php?action=meeting_detail&meeting_id=${meetingId}`);
    const j = await res.json();
    if (!j.success) { showHodAlert(j.message, 'danger'); return; }
    const { meeting, photos } = j.data;
    let modalEl = document.getElementById('hodMeetingModal');
    if (!modalEl) {
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade';
        modalEl.id = 'hodMeetingModal';
        modalEl.tabIndex = -1;
        modalEl.innerHTML = `
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Mentoring Meeting Report &amp; Evidence</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body" id="hodMeetingModalBody"></div>
                </div>
            </div>`;
        document.body.appendChild(modalEl);
    }
    const photosHtml = photos.length
        ? `<div class="row g-2">${photos.map(p => {
            const loc = p.location_label || meeting.meeting_location || meeting.meeting_type;
            return `
            <div class="col-6 col-md-4">
                <a href="/edu/api/mentor/photo.php?id=${p.id}" target="_blank" class="d-block position-relative rounded border overflow-hidden">
                    <img src="/edu/api/mentor/photo.php?id=${p.id}" class="img-fluid" style="height:130px;width:100%;object-fit:cover;" alt="${esc(p.original_filename)}">
                    <div class="position-absolute bottom-0 start-0 end-0 px-2 py-1 text-white text-truncate" style="background:rgba(15,23,42,0.75);font-size:0.68rem;">
                        <i class="bi bi-geo-alt-fill text-warning me-1"></i>${esc(loc)}
                    </div>
                </a>
                <div class="small text-muted text-truncate">${esc(p.uploaded_at)}</div>
            </div>`;
        }).join('')}</div>`
        : '<div class="text-muted small">No photographs uploaded.</div>';

    document.getElementById('hodMeetingModalBody').innerHTML = `
        <div class="row g-2 small mb-3">
            <div class="col-sm-6"><strong>Mentor:</strong> ${esc(meeting.mentor_name)} (${esc(meeting.mentor_staff_id)})</div>
            <div class="col-sm-6"><strong>Mentee:</strong> ${esc(meeting.student_name)} (${esc(meeting.register_number)})</div>
            <div class="col-sm-6"><strong>Date &amp; Type:</strong> ${esc(meeting.actual_meeting_date || meeting.meeting_date)} (${esc(meeting.meeting_type)})</div>
            <div class="col-sm-6"><strong>Status:</strong> ${esc(meeting.completion_status)}</div>
        </div>
        <div class="p-2 bg-light rounded small mb-2"><strong>Topic:</strong> ${esc(meeting.meeting_title)}</div>
        <div class="p-2 bg-light rounded small mb-2"><strong>Summary:</strong> ${esc(meeting.meeting_summary || '—')}</div>
        <div class="p-2 bg-light rounded small mb-2"><strong>Guidance Provided:</strong> ${esc(meeting.guidance_provided || '—')}</div>
        <div class="p-2 bg-light rounded small mb-3"><strong>Action Items:</strong> ${esc(meeting.action_items || '—')}</div>
        <h6 class="fw-bold small">Evidence Photographs (${photos.length})</h6>
        ${photosHtml}`;
    new bootstrap.Modal(modalEl).show();
}
</script>

<!-- Student Login Lock Settings & Monitoring -->
<div class="tab-pane fade" id="tabLoginLock" style="display:none;"></div>
<div class="card card-custom p-4 border-0 shadow-sm mt-4" id="hodLoginLockSection">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="bi bi-shield-lock-fill text-danger me-2"></i>Student Login Exit Restriction Settings &amp; Monitoring (HOD)</h5>
            <small class="text-muted">Configure 15-minute minimum login duration, PIN expiry, max attempts, and monitor early logout PIN requests &amp; audit logs.</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadHodLoginLock()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>

    <div class="row g-2 align-items-end mb-4 p-3 bg-light rounded border">
        <div class="col-6 col-md-2">
            <label class="small fw-semibold">Lock Enabled</label>
            <select id="lockPolEnabled" class="form-select form-select-sm"><option value="1">Enabled</option><option value="0">Disabled</option></select>
        </div>
        <div class="col-6 col-md-2">
            <label class="small fw-semibold">Min Login (min)</label>
            <input type="number" id="lockPolMin" class="form-control form-control-sm" value="15" min="1" max="120">
        </div>
        <div class="col-6 col-md-2">
            <label class="small fw-semibold">PIN Expiry (min)</label>
            <input type="number" id="lockPolExp" class="form-control form-control-sm" value="10" min="1" max="60">
        </div>
        <div class="col-6 col-md-2">
            <label class="small fw-semibold">Max Attempts</label>
            <input type="number" id="lockPolAtt" class="form-control form-control-sm" value="5" min="1" max="10">
        </div>
        <div class="col-6 col-md-2">
            <label class="small fw-semibold">Cooldown (sec)</label>
            <input type="number" id="lockPolCool" class="form-control form-control-sm" value="60" min="10" max="600">
        </div>
        <div class="col-6 col-md-2">
            <button type="button" class="btn btn-sm btn-primary w-100 fw-semibold" onclick="saveHodLoginLockPolicy()">Save Policy</button>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <h6 class="fw-bold text-dark mb-2">Currently Locked Students</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Student</th><th>Dept / Sec</th><th>Locked At</th><th>Reason</th></tr></thead>
                    <tbody id="hodLockedStudentsBody"><tr><td colspan="4" class="text-center text-muted py-2">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-6">
            <h6 class="fw-bold text-dark mb-2">Recent Unlock Requests &amp; Audit</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Student</th><th>Mentor</th><th>Status</th><th>Requested</th></tr></thead>
                    <tbody id="hodUnlockReqsBody"><tr><td colspan="4" class="text-center text-muted py-2">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
async function loadHodLoginLock() {
    const res = await fetch('/edu/api/mentor/hod-early-exit.php').then(r => r.json());
    if (!res.success || !res.data) return;
    const pol = res.data.policy || {};
    document.getElementById('lockPolEnabled').value = pol.is_enabled ?? 1;
    document.getElementById('lockPolMin').value = pol.min_login_minutes ?? 15;
    document.getElementById('lockPolExp').value = pol.pin_expiry_minutes ?? 10;
    document.getElementById('lockPolAtt').value = pol.max_pin_attempts ?? 5;
    document.getElementById('lockPolCool').value = pol.request_cooldown_seconds ?? 60;

    const audits = res.data.audits || [];
    document.getElementById('hodLockedStudentsBody').innerHTML = audits.length
        ? audits.slice(0, 20).map(a => `<tr><td><strong>${a.student_name}</strong><br><small class="text-muted">${a.register_number}</small></td><td class="small">${a.action}</td><td class="small font-mono">${a.created_at}</td><td class="small">${a.reason || ''}</td></tr>`).join('')
        : '<tr><td colspan="4" class="text-center text-muted py-2">No audit events yet.</td></tr>';

    const reqs = res.data.requests || [];
    document.getElementById('hodUnlockReqsBody').innerHTML = reqs.length
        ? reqs.map(r => `<tr><td><strong>${r.student_name}</strong><br><small class="text-muted">${r.register_number}</small></td><td class="small">${r.mentor_name}</td><td><span class="badge bg-secondary">${r.request_status}</span></td><td class="small font-mono">${r.requested_at}</td></tr>`).join('')
        : '<tr><td colspan="4" class="text-center text-muted py-2">No early exit requests yet.</td></tr>';
}

async function saveHodLoginLockPolicy() {
    const res = await fetch('/edu/api/mentor/hod-early-exit.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            is_enabled: parseInt(document.getElementById('lockPolEnabled').value, 10),
            min_login_minutes: parseInt(document.getElementById('lockPolMin').value, 10),
            pin_expiry_minutes: parseInt(document.getElementById('lockPolExp').value, 10),
            max_pin_attempts: parseInt(document.getElementById('lockPolAtt').value, 10),
            request_cooldown_seconds: parseInt(document.getElementById('lockPolCool').value, 10)
        })
    }).then(r => r.json());
    if (res.success) {
        alert('Student Login Lock policy updated.');
        loadHodLoginLock();
    } else {
        alert(res.message || 'Could not save policy.');
    }
}

document.addEventListener('DOMContentLoaded', loadHodLoginLock);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
