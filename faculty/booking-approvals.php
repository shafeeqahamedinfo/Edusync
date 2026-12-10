<?php
/**
 * EduSync – Designated Staff Classroom Booking Approval Dashboard
 * Accessible ONLY to the HOD-designated active approval staff member.
 */
$pageTitle = 'Classroom Booking Approval – Designated Authority';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../services/ClassroomBookingAuthorityService.php';

$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

if (!ClassroomBookingAuthorityService::isDesignatedApprover($facultyId)) {
    header('Location: ' . APP_BASE_PATH . '/faculty/dashboard.php?error=unauthorized_access');
    exit;
}
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <span class="badge bg-warning-subtle text-warning border border-warning-subtle mb-1">Designated Approval Authority</span>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-shield-check text-primary me-2"></i>Classroom Booking Approval Console</h3>
        <p class="text-muted small mb-0">Review staff classroom booking requests, recheck timetable &amp; room conflicts, and approve or reject with remarks.</p>
    </div>
    <a href="<?= APP_BASE_PATH ?>/faculty/dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Dashboard</a>
</div>

<div id="approverAlert"></div>

<!-- Overview KPIs -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg"><div class="card card-custom p-3 border-0 shadow-sm"><div class="small text-muted">Pending Requests</div><div class="fs-3 fw-bold text-warning" id="apPending">0</div></div></div>
    <div class="col-6 col-md-4 col-lg"><div class="card card-custom p-3 border-0 shadow-sm"><div class="small text-muted">Approved Requests</div><div class="fs-3 fw-bold text-success" id="apApproved">0</div></div></div>
    <div class="col-6 col-md-4 col-lg"><div class="card card-custom p-3 border-0 shadow-sm"><div class="small text-muted">Rejected Requests</div><div class="fs-3 fw-bold text-danger" id="apRejected">0</div></div></div>
    <div class="col-6 col-md-6 col-lg"><div class="card card-custom p-3 border-0 shadow-sm"><div class="small text-muted">Today's Bookings</div><div class="fs-3 fw-bold text-primary" id="apToday">0</div></div></div>
    <div class="col-12 col-md-6 col-lg"><div class="card card-custom p-3 border-0 shadow-sm"><div class="small text-muted">Upcoming Bookings</div><div class="fs-3 fw-bold text-info" id="apUpcoming">0</div></div></div>
</div>

<!-- Requests Table -->
<div class="card card-custom p-4 border-0 shadow-sm">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 class="fw-bold mb-0">Booking Requests</h5>
        <select id="apStatusFilter" class="form-select form-select-sm w-auto" onchange="loadApproverRequests()">
            <option value="pending">Pending Only</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
            <option value="all">All Requests</option>
        </select>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Request ID</th>
                    <th>Requested By</th>
                    <th>Department</th>
                    <th>Booking Title</th>
                    <th>Classroom</th>
                    <th>Date &amp; Time</th>
                    <th>Participants</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="apRequestsBody">
                <tr><td colspan="9" class="text-center text-muted py-4">Loading requests...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Request Details & Conflict Check Modal -->
<div class="modal fade" id="apDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Booking Request Review &amp; Conflict Check</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="apDetailBody"></div>
        </div>
    </div>
</div>

<script>
let apCsrf = '';
function esc(v) { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; }
function showApAlert(msg, type = 'success') {
    document.getElementById('approverAlert').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
}

async function loadApOverview() {
    const res = await fetch('/api/bookings/approver.php?action=overview');
    const j = await res.json();
    if (!j.success) return;
    apCsrf = j.data.csrf_token;
    document.getElementById('apPending').textContent = j.data.pending;
    document.getElementById('apApproved').textContent = j.data.approved;
    document.getElementById('apRejected').textContent = j.data.rejected;
    document.getElementById('apToday').textContent = j.data.today;
    document.getElementById('apUpcoming').textContent = j.data.upcoming;
}

async function loadApproverRequests() {
    const st = document.getElementById('apStatusFilter').value;
    const res = await fetch(`/api/bookings/approver.php?action=requests&status=${encodeURIComponent(st)}`);
    const j = await res.json();
    const tbody = document.getElementById('apRequestsBody');
    if (!j.success || !j.data.requests.length) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">No requests found.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.requests.map(r => `
        <tr>
            <td class="font-mono small">${esc(r.booking_reference || ('#' + r.id))}</td>
            <td class="small fw-semibold">${esc(r.requester_name)}<div class="text-muted font-mono">${esc(r.requester_emp_id || '')}</div></td>
            <td class="small">${esc(r.department_name || '—')}</td>
            <td class="small"><strong>${esc(r.booking_title)}</strong><div class="text-muted">${esc(r.purpose)}</div></td>
            <td class="small">${esc(r.classroom_name)}<div class="text-muted">Cap: ${r.capacity}</div></td>
            <td class="small">${esc(r.booking_date)}<div class="font-mono">${esc(r.start_time.substring(0,5))} - ${esc(r.end_time.substring(0,5))}</div></td>
            <td>${r.expected_participants}</td>
            <td><span class="badge bg-secondary-subtle text-dark">${esc(r.status.toUpperCase())}</span></td>
            <td><button type="button" class="btn btn-sm btn-primary" onclick="openApDetail(${r.id})">View / Decide</button></td>
        </tr>`).join('');
}

async function openApDetail(id) {
    const modal = new bootstrap.Modal(document.getElementById('apDetailModal'));
    modal.show();
    const box = document.getElementById('apDetailBody');
    box.innerHTML = '<div class="text-center py-4 text-muted">Running live timetable &amp; booking conflict recheck...</div>';
    const res = await fetch(`/api/bookings/approver.php?action=request_detail&booking_id=${id}`);
    const j = await res.json();
    if (!j.success) { box.innerHTML = `<div class="alert alert-danger">${esc(j.message)}</div>`; return; }

    const { booking: b, availability: av, alternatives: alts } = j.data;
    const conflictHtml = av.available
        ? '<div class="alert alert-success py-2 small"><i class="bi bi-check-circle me-1"></i>No timetable or approved booking conflicts detected. Room is currently available.</div>'
        : `<div class="alert alert-danger py-2 small"><strong>Conflict Detected:</strong><br>${av.reasons.map(r => esc(r)).join('<br>')}</div>`;

    const altHtml = alts.length
        ? `<div class="small text-muted mb-3"><strong>Alternative Available Classrooms:</strong> ${alts.map(a => `${esc(a.classroom_name)} (Cap ${a.capacity})`).join(', ')}</div>`
        : '';

    box.innerHTML = `
        <div class="row g-2 small mb-3">
            <div class="col-sm-6"><strong>Requesting Staff:</strong> ${esc(b.requester_name)} (${esc(b.requester_emp_id || '')})</div>
            <div class="col-sm-6"><strong>Department:</strong> ${esc(b.department_name || '—')}</div>
            <div class="col-sm-6"><strong>Title &amp; Purpose:</strong> ${esc(b.booking_title)} (${esc(b.purpose)})</div>
            <div class="col-sm-6"><strong>Classroom:</strong> ${esc(b.classroom_name)} (Cap: ${b.capacity}, Participants: ${b.expected_participants})</div>
            <div class="col-sm-6"><strong>Date &amp; Time:</strong> ${esc(b.booking_date)} (${esc(b.start_time.substring(0,5))} - ${esc(b.end_time.substring(0,5))})</div>
            <div class="col-sm-6"><strong>Status:</strong> ${esc(b.status.toUpperCase())}</div>
        </div>
        ${conflictHtml}
        ${altHtml}
        ${b.status === 'pending' ? `
            <div class="mb-3">
                <label class="form-label small fw-semibold">Approval / Rejection Remarks</label>
                <textarea class="form-control form-control-sm" id="apDecisionRemark" rows="2" placeholder="Enter remarks or rejection reason..."></textarea>
            </div>
            <div class="d-flex flex-wrap gap-2 justify-content-end">
                <button class="btn btn-outline-warning btn-sm" onclick="decideBooking(${b.id}, 'request_info')">Request More Info</button>
                <button class="btn btn-danger btn-sm" onclick="decideBooking(${b.id}, 'reject')">Reject Booking</button>
                <button class="btn btn-success btn-sm" ${av.available ? '' : 'disabled'} onclick="decideBooking(${b.id}, 'approve')">Approve Booking</button>
            </div>
        ` : `<div class="alert alert-info small mb-0">Already processed (${esc(b.status.toUpperCase())}). ${esc(b.admin_note || b.rejection_reason || '')}</div>`}
    `;
}

async function decideBooking(id, action) {
    const text = document.getElementById('apDecisionRemark').value.trim();
    const payload = { action, booking_id: id, csrf_token: apCsrf };
    if (action === 'approve') payload.remarks = text;
    if (action === 'reject') {
        if (!text) { alert('Please enter a rejection reason.'); return; }
        payload.reason = text;
    }
    if (action === 'request_info') {
        if (!text) { alert('Please enter the information requested.'); return; }
        payload.note = text;
    }

    const res = await fetch('/api/bookings/approver.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
    });
    const j = await res.json();
    bootstrap.Modal.getInstance(document.getElementById('apDetailModal')).hide();
    showApAlert(j.message, j.success ? 'success' : 'danger');
    loadApOverview();
    loadApproverRequests();
}

document.addEventListener('DOMContentLoaded', () => {
    loadApOverview();
    loadApproverRequests();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
