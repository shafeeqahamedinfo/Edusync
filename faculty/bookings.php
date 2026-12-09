<?php
/**
 * EduSync – Staff Classroom Booking & Timetable Availability Portal
 */
$pageTitle = 'Classroom Booking – Staff Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$db = getDBConnection();

$departments = $db->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$classrooms = $db->query("SELECT id, classroom_name, room_number, capacity, classroom_type FROM classrooms WHERE status = 'active' ORDER BY classroom_name")->fetchAll();
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-building-check text-primary me-2"></i>Smart Classroom Booking</h3>
        <p class="text-muted small mb-0">Search timetable-free classrooms, submit booking requests, track approvals, and view the live room calendar.</p>
    </div>
    <a href="/edu/faculty/dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Dashboard</a>
</div>

<div id="staffBookingAlert"></div>

<ul class="nav nav-pills mb-3 gap-2" id="staffBookingTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" id="tabBtnSearch" data-bs-toggle="pill" data-bs-target="#tabSearchRooms" type="button"><i class="bi bi-search me-1"></i>Find Available Classrooms</button></li>
    <li class="nav-item"><button class="nav-link" id="tabBtnNew" data-bs-toggle="pill" data-bs-target="#tabNewRequest" type="button"><i class="bi bi-plus-circle me-1"></i>New Booking Request</button></li>
    <li class="nav-item"><button class="nav-link" id="tabBtnMy" data-bs-toggle="pill" data-bs-target="#tabMyBookings" type="button"><i class="bi bi-list-check me-1"></i>My Requests &amp; History</button></li>
    <li class="nav-item"><button class="nav-link" id="tabBtnCal" data-bs-toggle="pill" data-bs-target="#tabCalendar" type="button"><i class="bi bi-calendar3 me-1"></i>Booking Calendar</button></li>
</ul>

<div class="tab-content">
    <!-- 1. Find Available Classrooms -->
    <div class="tab-pane fade show active" id="tabSearchRooms">
        <div class="card card-custom p-4 border-0 shadow-sm mb-4">
            <h5 class="fw-bold mb-3">Find Available Classrooms (Automatic Timetable &amp; Conflict Check)</h5>
            <form id="searchRoomsForm" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Booking Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control form-control-sm" id="sDate" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Start Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control form-control-sm" id="sStart" value="10:00" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">End Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control form-control-sm" id="sEnd" value="11:00" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Min Capacity</label>
                    <input type="number" class="form-control form-control-sm" id="sCap" min="1" placeholder="e.g. 40">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Department</label>
                    <select class="form-select form-select-sm" id="sDept">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Classroom Type</label>
                    <select class="form-select form-select-sm" id="sType">
                        <option value="">All Types</option>
                        <option value="Lecture Hall">Lecture Hall</option>
                        <option value="Smart Classroom">Smart Classroom</option>
                        <option value="Laboratory">Laboratory</option>
                        <option value="Seminar Hall">Seminar Hall</option>
                    </select>
                </div>
                <div class="col-md-7 d-flex align-items-end flex-wrap gap-3">
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input s-fac" type="checkbox" value="projector"> Projector</label>
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input s-fac" type="checkbox" value="smart_board"> Smart Board</label>
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input s-fac" type="checkbox" value="computer"> Computer</label>
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input s-fac" type="checkbox" value="wifi"> Wi-Fi</label>
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input s-fac" type="checkbox" value="ac"> AC</label>
                </div>
                <div class="col-md-2 d-grid align-items-end">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i>Search</button>
                </div>
            </form>
        </div>

        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Classroom</th>
                            <th>Type &amp; Building</th>
                            <th>Capacity</th>
                            <th>Time Slot</th>
                            <th>Availability</th>
                            <th>Reason / Facilities</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="searchRoomsBody">
                        <tr><td colspan="7" class="text-center text-muted py-4">Click <strong>Search</strong> to check live database availability against timetables &amp; bookings.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 2. New Booking Request -->
    <div class="tab-pane fade" id="tabNewRequest">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Submit New Classroom Booking Request</h5>
            <form id="newBookingForm" class="row g-3">
                <input type="hidden" id="bookingCsrf" name="csrf_token" value="">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Booking Title <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="booking_title" id="bTitle" required maxlength="200" placeholder="e.g., AI & NLP Technical Workshop">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Booking Purpose <span class="text-danger">*</span></label>
                    <select class="form-select" name="booking_purpose" id="bPurpose" required>
                        <option value="seminar">Seminar</option>
                        <option value="workshop">Workshop</option>
                        <option value="project_work">Project Discussion</option>
                        <option value="lecture">Department Meeting / Lecture</option>
                        <option value="presentation">Guest Lecture / Presentation</option>
                        <option value="special_event">Technical Event</option>
                        <option value="student_club">Club Activity</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Booking Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="booking_date" id="bDate" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required onchange="refreshEligibleRooms()">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Start Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control" name="start_time" id="bStart" value="10:00" required onchange="refreshEligibleRooms()">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">End Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control" name="end_time" id="bEnd" value="11:00" required onchange="refreshEligibleRooms()">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Expected Participants <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" name="expected_participants" id="bParticipants" value="30" min="1" required onchange="refreshEligibleRooms()">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Select Eligible Classroom <span class="text-danger">*</span></label>
                    <select class="form-select" name="classroom_id" id="bClassroom" required>
                        <option value="">Loading available classrooms...</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Additional Description</label>
                    <input type="text" class="form-control" name="description" id="bDesc" placeholder="Equipment, seating, or special notes...">
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-send me-1"></i>Submit Booking Request</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. My Booking Requests & History -->
    <div class="tab-pane fade" id="tabMyBookings">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">My Classroom Booking Requests &amp; History</h5>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="loadMyBookings()"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Ref</th>
                            <th>Title &amp; Purpose</th>
                            <th>Classroom</th>
                            <th>Date &amp; Time</th>
                            <th>Status</th>
                            <th>Approver Remarks</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="myBookingsBody">
                        <tr><td colspan="7" class="text-center text-muted py-4">Loading your bookings...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 4. Booking Calendar -->
    <div class="tab-pane fade" id="tabCalendar">
        <div class="card card-custom p-4 border-0 shadow-sm">
            <div class="row g-2 mb-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Classroom</label>
                    <select id="calRoom" class="form-select form-select-sm" onchange="calendarObj && calendarObj.refetchEvents()">
                        <option value="">All Classrooms</option>
                        <?php foreach ($classrooms as $c) echo "<option value='{$c['id']}'>" . htmlspecialchars($c['classroom_name']) . "</option>"; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Department</label>
                    <select id="calDept" class="form-select form-select-sm" onchange="calendarObj && calendarObj.refetchEvents()">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d) echo "<option value='{$d['id']}'>" . htmlspecialchars($d['name']) . "</option>"; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Event / Status Filter</label>
                    <select id="calStatus" class="form-select form-select-sm" onchange="calendarObj && calendarObj.refetchEvents()">
                        <option value="">All Events</option>
                        <option value="timetable">Regular Timetable Classes</option>
                        <option value="approved">Approved Bookings</option>
                        <option value="pending">Pending Requests</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
                <div class="col-md-3 small d-flex flex-wrap gap-2">
                    <span class="badge" style="background:#4F46E5;">Timetable</span>
                    <span class="badge" style="background:#059669;">Approved</span>
                    <span class="badge" style="background:#D97706;">Pending</span>
                    <span class="badge" style="background:#DC2626;">Maintenance</span>
                </div>
            </div>
            <div id="staffCalendarEl"></div>
        </div>
    </div>
</div>

<script>
let csrfToken = '';
let calendarObj = null;

function esc(v) { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; }
function showAlert(msg, type = 'success') {
    document.getElementById('staffBookingAlert').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
}

async function searchRooms(e) {
    if (e) e.preventDefault();
    const facs = Array.from(document.querySelectorAll('.s-fac:checked')).map(c => c.value).join(',');
    const params = new URLSearchParams({
        action: 'search_rooms',
        date: document.getElementById('sDate').value,
        start_time: document.getElementById('sStart').value,
        end_time: document.getElementById('sEnd').value,
        min_capacity: document.getElementById('sCap').value,
        classroom_type: document.getElementById('sType').value,
        department_id: document.getElementById('sDept').value,
        facilities: facs
    });
    const res = await fetch('/edu/api/bookings/staff-portal.php?' + params.toString());
    const j = await res.json();
    const tbody = document.getElementById('searchRoomsBody');
    if (!j.success) { showAlert(j.message, 'danger'); return; }
    csrfToken = j.data.csrf_token;
    document.getElementById('bookingCsrf').value = csrfToken;

    const slot = `${document.getElementById('sStart').value}–${document.getElementById('sEnd').value}`;
    if (!j.data.classrooms.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No classrooms matched your filters.</td></tr>';
        return;
    }
    tbody.innerHTML = j.data.classrooms.map(r => `
        <tr>
            <td><strong>${esc(r.classroom_name)}</strong><div class="small font-mono text-muted">${esc(r.room_number)}</div></td>
            <td class="small">${esc(r.classroom_type)}<div class="text-muted">${esc(r.building || '—')}</div></td>
            <td>${r.capacity}</td>
            <td class="font-mono small">${esc(slot)}</td>
            <td><span class="badge ${r.available ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${esc(r.status_label)}</span></td>
            <td class="small text-muted">${r.reasons.length ? esc(r.reasons.join(' | ')) : 'Eligible &amp; Ready'}</td>
            <td>
                ${r.available
                    ? `<button type="button" class="btn btn-sm btn-primary" onclick="quickBook(${r.id})">Book</button>`
                    : '<span class="text-muted small">Unavailable</span>'}
            </td>
        </tr>`).join('');
}

function quickBook(roomId) {
    document.getElementById('bDate').value = document.getElementById('sDate').value;
    document.getElementById('bStart').value = document.getElementById('sStart').value;
    document.getElementById('bEnd').value = document.getElementById('sEnd').value;
    if (document.getElementById('sCap').value) document.getElementById('bParticipants').value = document.getElementById('sCap').value;
    bootstrap.Tab.getOrCreateInstance(document.getElementById('tabBtnNew')).show();
    refreshEligibleRooms(roomId);
}

async function refreshEligibleRooms(preselectId = null) {
    const params = new URLSearchParams({
        action: 'search_rooms',
        date: document.getElementById('bDate').value,
        start_time: document.getElementById('bStart').value,
        end_time: document.getElementById('bEnd').value,
        min_capacity: document.getElementById('bParticipants').value
    });
    const res = await fetch('/edu/api/bookings/staff-portal.php?' + params.toString());
    const j = await res.json();
    const sel = document.getElementById('bClassroom');
    if (!j.success) { sel.innerHTML = '<option value="">Invalid time range</option>'; return; }
    csrfToken = j.data.csrf_token;
    document.getElementById('bookingCsrf').value = csrfToken;

    const eligible = j.data.classrooms.filter(r => r.available);
    if (!eligible.length) {
        sel.innerHTML = '<option value="">No available classrooms for this slot</option>';
        return;
    }
    sel.innerHTML = eligible.map(r => `<option value="${r.id}" ${preselectId == r.id ? 'selected' : ''}>${esc(r.classroom_name)} (Cap: ${r.capacity} • ${esc(r.classroom_type)})</option>`).join('');
}

document.getElementById('searchRoomsForm').addEventListener('submit', searchRooms);

document.getElementById('newBookingForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = Object.fromEntries(new FormData(e.target).entries());
    payload.action = 'create_request';
    const res = await fetch('/edu/api/bookings/staff-portal.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
    });
    const j = await res.json();
    showAlert(j.message, j.success ? 'success' : 'danger');
    if (j.success) {
        e.target.reset();
        loadMyBookings();
        bootstrap.Tab.getOrCreateInstance(document.getElementById('tabBtnMy')).show();
    }
});

async function loadMyBookings() {
    const res = await fetch('/edu/api/bookings/staff-portal.php?action=my_bookings');
    const j = await res.json();
    const tbody = document.getElementById('myBookingsBody');
    if (!j.success || !j.data.bookings.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No booking requests submitted yet.</td></tr>';
        return;
    }
    csrfToken = j.data.csrf_token;
    const today = '<?= date('Y-m-d') ?>';
    const badges = {
        pending: 'bg-warning-subtle text-warning',
        approved: 'bg-success-subtle text-success',
        rejected: 'bg-danger-subtle text-danger',
        cancelled: 'bg-secondary-subtle text-secondary',
        completed: 'bg-info-subtle text-info'
    };
    tbody.innerHTML = j.data.bookings.map(b => `
        <tr>
            <td class="font-mono small">${esc(b.booking_reference || ('#' + b.id))}</td>
            <td><div class="fw-semibold">${esc(b.booking_title)}</div><div class="small text-muted">${esc(b.purpose)}</div></td>
            <td class="small">${esc(b.classroom_name)}<div class="text-muted">${esc(b.room_number)}</div></td>
            <td class="small">${esc(b.booking_date)}<div class="font-mono">${esc(b.start_time.substring(0,5))} - ${esc(b.end_time.substring(0,5))}</div></td>
            <td><span class="badge ${badges[b.status] || 'bg-secondary'}">${esc(b.status.toUpperCase())}</span></td>
            <td class="small">${esc(b.admin_note || b.rejection_reason || b.info_request_note || '—')}</td>
            <td class="d-flex gap-1 flex-wrap">
                ${b.status === 'pending' ? `<button class="btn btn-sm btn-outline-danger" onclick="cancelMyBooking(${b.id})">Cancel</button>` : ''}
                ${b.status === 'approved' && b.booking_date <= today ? `<button class="btn btn-sm btn-outline-success" onclick="completeMyBooking(${b.id})">Mark Completed</button>` : ''}
            </td>
        </tr>`).join('');
}

async function cancelMyBooking(id) {
    const reason = prompt('Reason for cancelling this pending request:');
    if (reason === null) return;
    const res = await fetch('/edu/api/bookings/staff-portal.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'cancel_request', booking_id: id, reason, csrf_token: csrfToken })
    });
    const j = await res.json();
    showAlert(j.message, j.success ? 'success' : 'danger');
    loadMyBookings();
}

async function completeMyBooking(id) {
    const remarks = prompt('Enter completion remarks (optional):') ?? '';
    const res = await fetch('/edu/api/bookings/staff-portal.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'complete_booking', booking_id: id, remarks, csrf_token: csrfToken })
    });
    const j = await res.json();
    showAlert(j.message, j.success ? 'success' : 'danger');
    loadMyBookings();
}

function initCalendar() {
    if (calendarObj) { calendarObj.updateSize(); return; }
    const el = document.getElementById('staffCalendarEl');
    calendarObj = new FullCalendar.Calendar(el, {
        initialView: 'dayGridMonth',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay' },
        height: 580,
        events: async (info, successCb, failureCb) => {
            try {
                const params = new URLSearchParams({
                    action: 'calendar',
                    start: info.startStr.substring(0, 10),
                    end: info.endStr.substring(0, 10),
                    classroom_id: document.getElementById('calRoom').value,
                    department_id: document.getElementById('calDept').value,
                    status: document.getElementById('calStatus').value
                });
                const res = await fetch('/edu/api/bookings/staff-portal.php?' + params.toString());
                const j = await res.json();
                successCb(j.success ? j.data.events : []);
            } catch (err) { failureCb(err); }
        },
        eventClick: (info) => {
            const p = info.event.extendedProps;
            alert(`${p.eventType}\nRoom: ${p.classroom}\nBy: ${p.requester}\nDetails: ${p.purpose}\nStatus: ${p.status}`);
        }
    });
    calendarObj.render();
}

document.getElementById('tabBtnCal').addEventListener('shown.bs.tab', initCalendar);
document.addEventListener('DOMContentLoaded', () => {
    searchRooms();
    refreshEligibleRooms();
    loadMyBookings();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
