<?php
/**
 * EduSync – HOD Classroom Booking Authority, Maintenance & Monitoring Console
 */
$pageTitle = 'Classroom Booking & Authority – HOD Administration';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');
$db = getDBConnection();

$departments = $db->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$staffList = $db->query("
    SELECT f.id, f.employee_id, f.name, f.designation, f.email, f.department_id, d.name AS department_name
    FROM faculty f
    LEFT JOIN departments d ON f.department_id = d.id
    WHERE f.status = 'active'
    ORDER BY f.name ASC
")->fetchAll();
$classrooms = $db->query("SELECT id, classroom_name, room_number FROM classrooms WHERE status = 'active' ORDER BY classroom_name")->fetchAll();
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-building-gear text-primary me-2"></i>Classroom Booking &amp; Approval Authority</h3>
        <p class="text-muted small mb-0">Designate one approval staff member, manage maintenance blocks, and monitor all department classroom bookings.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= APP_BASE_PATH ?>/admin/classrooms.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-geo-alt-fill me-1"></i>Manage Classrooms</a>
        <a href="<?= APP_BASE_PATH ?>/admin/dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Dashboard</a>
    </div>
</div>

<div id="hodBookingAlert"></div>
<div id="inactiveAuthorityAlert"></div>

<ul class="nav nav-pills mb-3 gap-2" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabAuthority" type="button"><i class="bi bi-person-check-fill me-1"></i>Approval Authority</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabMonitor" type="button"><i class="bi bi-list-ul me-1"></i>Monitor All Bookings</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabMaintenance" type="button"><i class="bi bi-tools me-1"></i>Maintenance Periods</button></li>
    <li class="nav-item"><button class="nav-link" id="tabBtnHodCal" data-bs-toggle="pill" data-bs-target="#tabHodCalendar" type="button"><i class="bi bi-calendar3 me-1"></i>Booking Calendar</button></li>
</ul>

<div class="tab-content">
    <!-- 1. Approval Authority -->
    <div class="tab-pane fade show active" id="tabAuthority">
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card card-custom p-4 border-0 shadow-sm h-100">
                    <h5 class="fw-bold mb-3"><i class="bi bi-shield-lock text-primary me-2"></i>Current Classroom Booking Approval Authority</h5>
                    <div id="currentAuthorityCard" class="small text-muted">Loading current authority...</div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card card-custom p-4 border-0 shadow-sm h-100">
                    <h5 class="fw-bold mb-3"><i class="bi bi-arrow-repeat text-success me-2"></i>Designate / Change Approval Staff</h5>
                    <form id="designateForm">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Select Active Staff Member <span class="text-danger">*</span></label>
                            <select class="form-select" id="authStaffId" required>
                                <option value="">-- Select Staff --</option>
                                <?php foreach ($staffList as $st): ?>
                                    <option value="<?= (int)$st['id'] ?>">
                                        <?= htmlspecialchars($st['name']) ?> (<?= htmlspecialchars($st['employee_id']) ?> • <?= htmlspecialchars($st['department_name'] ?? 'General') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Scope Department (Optional)</label>
                            <select class="form-select" id="authDeptId">
                                <option value="">Institution-Wide / Staff Department</option>
                                <?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm px-4"><i class="bi bi-check2-circle me-1"></i>Set Active Approval Authority</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Approval Authority History</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr><th>Staff Name</th><th>Staff ID</th><th>Department</th><th>Effective From</th><th>Effective To</th><th>Status</th><th>Assigned By</th></tr>
                    </thead>
                    <tbody id="authorityHistoryBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 2. Monitor All Bookings -->
    <div class="tab-pane fade" id="tabMonitor">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Department-Wide Booking Requests &amp; History</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr><th>Ref</th><th>Requested By</th><th>Classroom</th><th>Date &amp; Time</th><th>Title &amp; Purpose</th><th>Status</th><th>Reviewed By / Remarks</th></tr>
                    </thead>
                    <tbody id="hodBookingsBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 3. Maintenance Periods -->
    <div class="tab-pane fade" id="tabMaintenance">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card card-custom p-4 border-0 shadow-sm">
                    <h5 class="fw-bold mb-3">Add Maintenance / Blocked Period</h5>
                    <form id="maintForm">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Classroom</label>
                            <select class="form-select form-select-sm" id="mRoom" required>
                                <?php foreach ($classrooms as $c) echo "<option value='{$c['id']}'>" . htmlspecialchars($c['classroom_name']) . "</option>"; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Title</label>
                            <input type="text" class="form-control form-control-sm" id="mTitle" required placeholder="e.g., Projector Servicing">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Start Datetime</label>
                            <input type="datetime-local" class="form-control form-control-sm" id="mStart" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">End Datetime</label>
                            <input type="datetime-local" class="form-control form-control-sm" id="mEnd" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Reason</label>
                            <textarea class="form-control form-control-sm" id="mReason" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-danger btn-sm w-100">Block Classroom Period</button>
                    </form>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card card-custom p-4 border-0 shadow-sm">
                    <h5 class="fw-bold mb-3">Maintenance &amp; Blocked Periods</h5>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small"><tr><th>Classroom</th><th>Title</th><th>Window</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody id="maintBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Calendar -->
    <div class="tab-pane fade" id="tabHodCalendar">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div id="hodCalendarEl"></div>
        </div>
    </div>
</div>

<script>
let hodCsrf = '';
let hodCal = null;
function esc(v) { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; }
function showHodAlert(msg, type = 'success') {
    document.getElementById('hodBookingAlert').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
}

async function loadHodBookingsOverview() {
    const res = await fetch('/api/bookings/hod-authority.php?action=overview');
    const j = await res.json();
    if (!j.success) return;
    hodCsrf = j.data.csrf_token;

    const auth = j.data.active_authority;
    document.getElementById('inactiveAuthorityAlert').innerHTML = j.data.inactive_alert
        ? '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i><strong>Alert:</strong> The currently designated Classroom Booking Approval Authority is inactive! Please assign an active staff member immediately.</div>'
        : '';

    document.getElementById('currentAuthorityCard').innerHTML = auth
        ? `<div class="p-3 bg-light rounded">
               <div class="fw-bold fs-6 text-dark">${esc(auth.staff_name)} <span class="badge bg-success-subtle text-success ms-1">ACTIVE AUTHORITY</span></div>
               <div class="text-muted mt-1">Staff ID: <span class="font-mono">${esc(auth.employee_id)}</span> &bull; ${esc(auth.designation || 'Faculty')}</div>
               <div class="text-muted">Department: ${esc(auth.department_name || '—')} &bull; Email: ${esc(auth.email || '—')}</div>
               <div class="text-muted mt-1">Effective From: <strong>${esc(auth.effective_from)}</strong></div>
           </div>`
        : '<div class="alert alert-warning mb-0">No active Classroom Booking Approval Authority designated yet.</div>';

    document.getElementById('authorityHistoryBody').innerHTML = (j.data.authority_history || []).map(h => `
        <tr>
            <td class="fw-semibold">${esc(h.staff_name)}</td>
            <td class="font-mono small">${esc(h.employee_id)}</td>
            <td class="small">${esc(h.department_name || '—')}</td>
            <td class="small">${esc(h.effective_from)}</td>
            <td class="small">${esc(h.effective_to || '—')}</td>
            <td><span class="badge ${h.authority_status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">${esc(h.authority_status)}</span></td>
            <td class="small">${esc(h.assigned_by_user || 'Admin')}</td>
        </tr>`).join('') || '<tr><td colspan="7" class="text-center text-muted py-3">No history yet.</td></tr>';

    document.getElementById('hodBookingsBody').innerHTML = (j.data.bookings || []).map(b => `
        <tr>
            <td class="font-mono small">${esc(b.booking_reference || ('#' + b.id))}</td>
            <td class="small fw-semibold">${esc(b.requester_name || 'Staff')}<div class="text-muted">${esc(b.department_name || '')}</div></td>
            <td class="small">${esc(b.classroom_name)}</td>
            <td class="small">${esc(b.booking_date)}<div class="font-mono">${esc(b.start_time.substring(0,5))} - ${esc(b.end_time.substring(0,5))}</div></td>
            <td class="small"><strong>${esc(b.booking_title)}</strong><div class="text-muted">${esc(b.purpose)}</div></td>
            <td><span class="badge bg-secondary-subtle text-dark">${esc(b.status.toUpperCase())}</span></td>
            <td class="small">${esc(b.reviewer_name || '—')}<div class="text-muted">${esc(b.admin_note || b.rejection_reason || '')}</div></td>
        </tr>`).join('') || '<tr><td colspan="7" class="text-center text-muted py-3">No booking requests yet.</td></tr>';

    document.getElementById('maintBody').innerHTML = (j.data.maintenance || []).map(m => `
        <tr>
            <td class="small fw-semibold">${esc(m.classroom_name)}</td>
            <td class="small">${esc(m.maintenance_title)}</td>
            <td class="small font-mono">${esc(m.start_datetime)} &rarr; ${esc(m.end_datetime)}</td>
            <td><span class="badge ${m.status === 'active' ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary'}">${esc(m.status)}</span></td>
            <td><button class="btn btn-sm btn-outline-secondary" onclick="toggleMaint(${m.id}, '${m.status === 'active' ? 'inactive' : 'active'}')">${m.status === 'active' ? 'Deactivate' : 'Activate'}</button></td>
        </tr>`).join('') || '<tr><td colspan="5" class="text-center text-muted py-3">No maintenance blocks.</td></tr>';
}

document.getElementById('designateForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await fetch('/api/bookings/hod-authority.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'designate_approver',
            staff_id: document.getElementById('authStaffId').value,
            department_id: document.getElementById('authDeptId').value,
            csrf_token: hodCsrf
        })
    });
    const j = await res.json();
    showHodAlert(j.message, j.success ? 'success' : 'danger');
    loadHodBookingsOverview();
});

document.getElementById('maintForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await fetch('/api/bookings/hod-authority.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'save_maintenance',
            classroom_id: document.getElementById('mRoom').value,
            maintenance_title: document.getElementById('mTitle').value,
            start_datetime: document.getElementById('mStart').value,
            end_datetime: document.getElementById('mEnd').value,
            reason: document.getElementById('mReason').value,
            csrf_token: hodCsrf
        })
    });
    const j = await res.json();
    showHodAlert(j.message, j.success ? 'success' : 'danger');
    if (j.success) e.target.reset();
    loadHodBookingsOverview();
});

async function toggleMaint(id, status) {
    await fetch('/api/bookings/hod-authority.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'toggle_maintenance', id, status, csrf_token: hodCsrf })
    });
    loadHodBookingsOverview();
}

function initHodCalendar() {
    if (hodCal) { hodCal.updateSize(); return; }
    hodCal = new FullCalendar.Calendar(document.getElementById('hodCalendarEl'), {
        initialView: 'dayGridMonth',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay' },
        height: 560,
        events: async (info, successCb) => {
            const res = await fetch(`/api/bookings/staff-portal.php?action=calendar&start=${info.startStr.substring(0,10)}&end=${info.endStr.substring(0,10)}`);
            const j = await res.json();
            successCb(j.success ? j.data.events : []);
        }
    });
    hodCal.render();
}

document.getElementById('tabBtnHodCal').addEventListener('shown.bs.tab', initHodCalendar);
document.addEventListener('DOMContentLoaded', loadHodBookingsOverview);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
