<?php
/**
 * EduSync – Student Mentor & Mentee Portal
 */
$pageTitle = 'Mentor & Mentee – Student Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-person-heart text-primary me-2"></i>Mentor &amp; Mentee Portal</h3>
        <p class="text-muted small mb-0">View your assigned faculty mentor, mentoring details, meeting history, and submit meeting requests.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Dashboard</a>
        <button type="button" class="btn btn-primary btn-sm" id="btnOpenReqModal" data-bs-toggle="modal" data-bs-target="#requestMeetingModal">
            <i class="bi bi-calendar-plus me-1"></i>Request a Meeting
        </button>
    </div>
</div>

<div id="studentMentorAlert"></div>

<!-- Top Row: My Mentor Profile + My Mentoring Details -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 border-0 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-person-badge-fill text-primary me-2"></i>My Mentor Profile</h5>
                <span id="mentorStatusBadge" class="badge bg-secondary-subtle text-secondary">Checking...</span>
            </div>
            <div id="mentorProfileBody">
                <div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading mentor details...</div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card card-custom p-4 h-100 border-0 shadow-sm">
            <h5 class="fw-bold mb-3"><i class="bi bi-card-checklist text-success me-2"></i>My Mentoring Details</h5>
            <div id="mentoringDetailsBody">
                <div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading student details...</div>
            </div>
        </div>
    </div>
</div>

<!-- Meeting Requests Status -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-send-check text-warning me-2"></i>My Meeting Requests</h5>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadStudentMentorData()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Subject</th>
                    <th>Preferred Date &amp; Time</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Mentor Response</th>
                </tr>
            </thead>
            <tbody id="studentRequestsBody">
                <tr><td colspan="5" class="text-center text-muted py-3">Loading requests...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Meeting History -->
<div class="card card-custom p-4 border-0 shadow-sm">
    <h5 class="fw-bold mb-3"><i class="bi bi-clock-history text-info me-2"></i>Meeting History</h5>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Type</th>
                    <th>Topic</th>
                    <th>Status</th>
                    <th>Mentor Remarks</th>
                    <th>Follow-Up Date</th>
                </tr>
            </thead>
            <tbody id="studentMeetingsBody">
                <tr><td colspan="6" class="text-center text-muted py-3">Loading meeting history...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- View Mentor Profile Modal -->
<div class="modal fade" id="mentorProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-vcard me-2 text-primary"></i>Assigned Mentor Profile</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="mentorModalContent"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#requestMeetingModal">
                    <i class="bi bi-calendar-plus me-1"></i>Request Meeting
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Request Meeting Modal -->
<div class="modal fade" id="requestMeetingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" id="requestMeetingForm">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-calendar-plus text-primary me-2"></i>Request a Mentoring Meeting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Meeting Subject <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="subject" required maxlength="180" placeholder="e.g., Semester 5 Academic Guidance">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Description / Agenda</label>
                    <textarea class="form-control" name="description" rows="3" placeholder="Briefly describe what you would like to discuss..."></textarea>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Preferred Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" name="preferred_date" required min="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Preferred Time <span class="text-danger">*</span></label>
                        <input type="time" class="form-control" name="preferred_time" required>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Meeting Type</label>
                    <select class="form-select" name="meeting_type">
                        <option value="In-person">In-person</option>
                        <option value="Online">Online</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="btnSubmitReq"><i class="bi bi-send me-1"></i>Submit Request</button>
            </div>
        </form>
    </div>
</div>

<script>
const statusColors = {
    'Pending': 'bg-warning-subtle text-warning border border-warning-subtle',
    'Approved': 'bg-success-subtle text-success border border-success-subtle',
    'Scheduled': 'bg-primary-subtle text-primary border border-primary-subtle',
    'Completed': 'bg-info-subtle text-info border border-info-subtle',
    'Rescheduled': 'bg-secondary-subtle text-dark border',
    'Rejected': 'bg-danger-subtle text-danger border border-danger-subtle',
    'Cancelled': 'bg-danger-subtle text-danger border border-danger-subtle'
};

function esc(v) {
    const d = document.createElement('div');
    d.textContent = v ?? '';
    return d.innerHTML;
}

async function loadStudentMentorData() {
    try {
        const res = await fetch('/api/mentor/student.php');
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load data');
        const { student, mentor, meetings, requests } = json.data;

        const btnReq = document.getElementById('btnOpenReqModal');
        if (!mentor) {
            btnReq.disabled = true;
            document.getElementById('mentorStatusBadge').className = 'badge bg-warning-subtle text-warning';
            document.getElementById('mentorStatusBadge').textContent = 'Not Assigned';
            document.getElementById('mentorProfileBody').innerHTML = `
                <div class="alert alert-warning mb-0">
                    <i class="bi bi-info-circle me-2"></i>No active mentor has been assigned to you yet. Please contact your HOD / Department Administrator.
                </div>`;
            document.getElementById('mentorModalContent').innerHTML = '<p class="text-muted mb-0">No active mentor assigned.</p>';
        } else {
            btnReq.disabled = false;
            const activeBadge = mentor.mentor_status === 'active'
                ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Available / Active</span>'
                : '<span class="badge bg-secondary-subtle text-secondary">Inactive</span>';
            document.getElementById('mentorStatusBadge').outerHTML = `<span id="mentorStatusBadge">${activeBadge}</span>`;

            const initials = (mentor.mentor_name || 'M').trim().charAt(0).toUpperCase();
            const assignedDate = (mentor.effective_from || mentor.assigned_at || '').substring(0, 10);

            document.getElementById('mentorProfileBody').innerHTML = `
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white shadow-sm" style="width:62px;height:62px;font-size:1.5rem;background:linear-gradient(135deg,#4f46e5,#0d9488);flex-shrink:0;">
                        ${esc(initials)}
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">${esc(mentor.mentor_name)}</h5>
                        <div class="text-muted small">${esc(mentor.designation || 'Faculty Mentor')} &bull; <span class="font-mono">${esc(mentor.employee_id || '')}</span></div>
                        <div class="text-muted small">${esc(mentor.department_name || '')}</div>
                    </div>
                </div>
                <div class="row g-2 small mb-3">
                    <div class="col-sm-6"><i class="bi bi-envelope text-primary me-1"></i> ${esc(mentor.mentor_email || '—')}</div>
                    <div class="col-sm-6"><i class="bi bi-telephone text-success me-1"></i> ${esc(mentor.mentor_mobile || '—')}</div>
                    <div class="col-sm-6"><i class="bi bi-calendar-check text-info me-1"></i> Assigned: ${esc(assignedDate || '—')}</div>
                    <div class="col-sm-6"><i class="bi bi-people text-warning me-1"></i> Mentees: ${esc(mentor.active_mentee_count)} / 20</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#mentorProfileModal">
                        <i class="bi bi-eye me-1"></i>View Mentor Profile
                    </button>
                    <a href="mailto:${esc(mentor.mentor_email || '')}" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-envelope me-1"></i>Email Mentor
                    </a>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#requestMeetingModal">
                        <i class="bi bi-calendar-plus me-1"></i>Request a Meeting
                    </button>
                </div>`;

            document.getElementById('mentorModalContent').innerHTML = `
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><strong>Name</strong><span>${esc(mentor.mentor_name)}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><strong>Staff ID</strong><span class="font-mono">${esc(mentor.employee_id)}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><strong>Department</strong><span>${esc(mentor.department_name || '—')}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><strong>Designation</strong><span>${esc(mentor.designation || 'Faculty')}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><strong>Email</strong><span>${esc(mentor.mentor_email || '—')}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><strong>Contact</strong><span>${esc(mentor.mentor_mobile || '—')}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><strong>Assigned Date</strong><span>${esc(assignedDate || '—')}</span></li>
                </ul>`;
        }

        const assignDate = mentor ? (mentor.effective_from || mentor.assigned_at || '').substring(0, 10) : 'Not Assigned';
        document.getElementById('mentoringDetailsBody').innerHTML = `
            <div class="row g-2 small">
                <div class="col-sm-6"><div class="p-2 bg-light rounded"><strong>Student Name:</strong><br>${esc(student.name || '—')}</div></div>
                <div class="col-sm-6"><div class="p-2 bg-light rounded"><strong>Register Number:</strong><br><span class="font-mono">${esc(student.register_number || '—')}</span></div></div>
                <div class="col-sm-6"><div class="p-2 bg-light rounded"><strong>Department:</strong><br>${esc(student.department_name || '—')}</div></div>
                <div class="col-sm-6"><div class="p-2 bg-light rounded"><strong>Program:</strong><br>${esc(student.program_name || '—')}</div></div>
                <div class="col-sm-4"><div class="p-2 bg-light rounded"><strong>Academic Year:</strong><br>${esc(student.academic_year || '—')}</div></div>
                <div class="col-sm-4"><div class="p-2 bg-light rounded"><strong>Semester:</strong><br>${esc(student.semester_name || '—')}</div></div>
                <div class="col-sm-4"><div class="p-2 bg-light rounded"><strong>Section:</strong><br>${esc(student.section_name || '—')}</div></div>
                <div class="col-sm-6"><div class="p-2 bg-light rounded"><strong>Assigned Mentor:</strong><br>${esc(mentor ? mentor.mentor_name : 'Not Assigned')}</div></div>
                <div class="col-sm-6"><div class="p-2 bg-light rounded"><strong>Assignment Date:</strong><br>${esc(assignDate)}</div></div>
            </div>`;

        const reqBody = document.getElementById('studentRequestsBody');
        if (!requests.length) {
            reqBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No meeting requests submitted yet.</td></tr>';
        } else {
            reqBody.innerHTML = requests.map(r => `
                <tr>
                    <td><div class="fw-semibold">${esc(r.subject)}</div><div class="small text-muted">${esc(r.description || '')}</div></td>
                    <td>${esc(r.preferred_date)} &bull; ${esc((r.preferred_time || '').substring(0, 5))}</td>
                    <td><span class="badge bg-light text-dark border">${esc(r.meeting_type)}</span></td>
                    <td><span class="badge ${statusColors[r.request_status] || 'bg-secondary'}">${esc(r.request_status)}</span></td>
                    <td class="small text-muted">${esc(r.mentor_response || '—')}</td>
                </tr>`).join('');
        }

        const mBody = document.getElementById('studentMeetingsBody');
        window.__studentMeetings = meetings || [];
        if (!meetings.length) {
            mBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No meetings recorded yet.</td></tr>';
        } else {
            mBody.innerHTML = meetings.map((m, idx) => `
                <tr>
                    <td>${esc(m.actual_meeting_date || m.meeting_date)} &bull; ${esc((m.start_time || '').substring(0, 5))}</td>
                    <td><span class="badge bg-light text-dark border">${esc(m.meeting_type)}</span></td>
                    <td class="fw-semibold">${esc(m.meeting_title)}</td>
                    <td><span class="badge ${statusColors[m.meeting_status] || 'bg-secondary'}">${esc(m.completion_status === 'COMPLETED' ? 'Completed' : m.meeting_status)}</span></td>
                    <td class="small">${esc(m.meeting_summary || m.mentor_remarks || m.rejection_reason || '—')}</td>
                    <td>
                        ${m.follow_up_date ? esc(m.follow_up_date) : '—'}
                        ${m.completion_status === 'COMPLETED' ? `<button type="button" class="btn btn-sm btn-outline-primary ms-2 py-0" onclick="openStudentMeetingDetail(${idx})">Details</button>` : ''}
                    </td>
                </tr>`).join('');
        }
    } catch (err) {
        document.getElementById('studentMentorAlert').innerHTML = `<div class="alert alert-danger">${esc(err.message)}</div>`;
    }
}

document.getElementById('requestMeetingForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitReq');
    btn.disabled = true;
    const fd = new FormData(e.target);
    const payload = Object.fromEntries(fd.entries());
    payload.action = 'request_meeting';
    try {
        const res = await fetch('/api/mentor/student.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message);
        bootstrap.Modal.getInstance(document.getElementById('requestMeetingModal')).hide();
        e.target.reset();
        document.getElementById('studentMentorAlert').innerHTML = `<div class="alert alert-success alert-dismissible fade show">${esc(json.message)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
        loadStudentMentorData();
    } catch (err) {
        alert(err.message);
    } finally {
        btn.disabled = false;
    }
});

document.addEventListener('DOMContentLoaded', loadStudentMentorData);

function openStudentMeetingDetail(idx) {
    const m = (window.__studentMeetings || [])[idx];
    if (!m) return;
    let modalEl = document.getElementById('studentMeetingDetailModal');
    if (!modalEl) {
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade';
        modalEl.id = 'studentMeetingDetailModal';
        modalEl.tabIndex = -1;
        modalEl.innerHTML = `
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i class="bi bi-journal-check text-primary me-2"></i>Completed Meeting Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body" id="studentMeetingDetailBody"></div>
                </div>
            </div>`;
        document.body.appendChild(modalEl);
    }
    const photos = m.photos || [];
    const photosHtml = photos.length
        ? `<div class="row g-2 mt-1">${photos.map(p => {
            const loc = p.location_label || m.meeting_location || m.meeting_type;
            return `
            <div class="col-6 col-md-4">
                <a href="<?= APP_BASE_PATH ?>/api/mentor/photo.php?id=${p.id}" target="_blank" class="d-block position-relative rounded border overflow-hidden">
                    <img src="<?= APP_BASE_PATH ?>/api/mentor/photo.php?id=${p.id}" class="img-fluid" style="height:120px;width:100%;object-fit:cover;" alt="${esc(p.original_filename)}">
                    <div class="position-absolute bottom-0 start-0 end-0 px-2 py-1 text-white text-truncate" style="background:rgba(15,23,42,0.75);font-size:0.68rem;">
                        <i class="bi bi-geo-alt-fill text-warning me-1"></i>${esc(loc)}
                    </div>
                </a>
            </div>`;
        }).join('')}</div>`
        : '<div class="text-muted small">No photographs shared for this meeting.</div>';

    document.getElementById('studentMeetingDetailBody').innerHTML = `
        <div class="row g-2 small mb-3">
            <div class="col-sm-6"><strong>Mentor:</strong> ${esc(m.mentor_name)}</div>
            <div class="col-sm-6"><strong>Meeting Date:</strong> ${esc(m.actual_meeting_date || m.meeting_date)}</div>
            <div class="col-sm-6"><strong>Topic:</strong> ${esc(m.meeting_title)}</div>
            <div class="col-sm-6"><strong>Status:</strong> <span class="badge bg-success-subtle text-success">COMPLETED</span></div>
            <div class="col-sm-6"><strong>Follow-up Date:</strong> ${esc(m.follow_up_date || 'None')}</div>
        </div>
        <div class="p-3 bg-light rounded small mb-2"><strong>Discussion Summary:</strong><br>${esc(m.meeting_summary || '—')}</div>
        <div class="p-3 bg-light rounded small mb-3"><strong>Guidance Provided:</strong><br>${esc(m.guidance_provided || '—')}</div>
        <h6 class="fw-bold small">Meeting Photographs</h6>
        ${photosHtml}`;
    new bootstrap.Modal(modalEl).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
