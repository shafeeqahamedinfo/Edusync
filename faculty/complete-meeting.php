<?php
/**
 * EduSync – Complete Mentoring Meeting & Photo Evidence Upload
 */
$pageTitle = 'Complete Mentoring Meeting – Staff Portal';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$meetingId = (int)($_GET['meeting_id'] ?? 0);
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-camera-fill text-primary me-2"></i>Complete Mentoring Meeting</h3>
        <p class="text-muted small mb-0">Record mentoring outcomes, upload supporting meeting photographs, and finalize meeting completion.</p>
    </div>
    <a href="<?= APP_BASE_PATH ?>/faculty/mentor.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Mentor Dashboard</a>
</div>

<div id="completeMeetingAlert"></div>

<?php if ($meetingId <= 0): ?>
    <div class="alert alert-danger">Invalid or missing Meeting ID. Please open a scheduled meeting from the Mentor Dashboard.</div>
<?php else: ?>

<!-- Meeting Header Summary Card -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-info-circle-fill text-primary me-2"></i>Meeting &amp; Participant Details</h5>
        <span id="completionStatusBadge" class="badge bg-warning-subtle text-warning">Loading...</span>
    </div>
    <div class="row g-3 small" id="meetingMetaGrid">
        <div class="col-12 text-muted">Loading meeting details...</div>
    </div>
</div>

<!-- Completion Report + Photo Upload Form -->
<form id="completeMeetingForm" class="card card-custom p-4 mb-4 border-0 shadow-sm">
    <input type="hidden" name="csrf_token" id="csrfTokenInput" value="">
    <input type="hidden" name="meeting_id" value="<?= $meetingId ?>">

    <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-text-fill text-success me-2"></i>Meeting Report Form</h5>

    <div class="row g-3 mb-3">
        <div class="col-md-5">
            <label class="form-label fw-semibold">Meeting Topic <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="meeting_title" id="fTopic" required maxlength="180">
        </div>
        <div class="col-md-3">
            <label class="form-label fw-semibold">Actual Meeting Date <span class="text-danger">*</span></label>
            <input type="date" class="form-control" name="actual_meeting_date" id="fActualDate" required>
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold">Meeting Location / Room</label>
            <input type="text" class="form-control" name="meeting_location" id="fLocation" maxlength="150" placeholder="e.g., Faculty Cabin 204 / Google Meet">
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label fw-semibold">Meeting Discussion Summary <span class="text-danger">*</span></label>
        <textarea class="form-control" name="meeting_summary" id="fSummary" rows="3" required placeholder="Summarize key points discussed during the mentoring session..."></textarea>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label fw-semibold">Student Concerns</label>
            <textarea class="form-control" name="student_concerns" id="fConcerns" rows="2" placeholder="Academic or personal concerns raised by the mentee..."></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Guidance Provided by Mentor</label>
            <textarea class="form-control" name="guidance_provided" id="fGuidance" rows="2" placeholder="Recommendations and guidance given..."></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Action Items</label>
            <textarea class="form-control" name="action_items" id="fActions" rows="2" placeholder="Next steps for student and mentor..."></textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Additional Remarks</label>
            <textarea class="form-control" name="mentor_remarks" id="fRemarks" rows="2"></textarea>
        </div>
    </div>

    <div class="row g-3 mb-4 align-items-end">
        <div class="col-md-3">
            <label class="form-label fw-semibold">Follow-Up Required</label>
            <select class="form-select" name="follow_up_required" id="fFollowReq" onchange="toggleFollowDate()">
                <option value="0">No</option>
                <option value="1">Yes</option>
            </select>
        </div>
        <div class="col-md-3 d-none" id="followDateWrap">
            <label class="form-label fw-semibold">Follow-Up Date <span class="text-danger">*</span></label>
            <input type="date" class="form-control" name="follow_up_date" id="fFollowDate">
        </div>
        <div class="col-md-6">
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="share_photos_with_student" id="fSharePhotos" value="1">
                <label class="form-check-label small fw-semibold" for="fSharePhotos">
                    Authorize sharing meeting photographs with this student in their Meeting History
                </label>
            </div>
        </div>
    </div>

    <hr class="my-4">

    <!-- Upload Meeting Photographs -->
    <div class="mb-3" id="photoUploadSection">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="fw-bold mb-0"><i class="bi bi-images text-primary me-2"></i>Upload Meeting Photographs</h5>
            <span class="badge bg-info-subtle text-info border border-info-subtle" id="photoRequirementBadge">JPG, JPEG, PNG, WEBP &bull; Max 5 MB each</span>
        </div>
        <div class="alert alert-info py-2 small mb-3">
            <i class="bi bi-shield-check me-1"></i>
            Upload photographs from your mentoring meeting as supporting evidence. Obtain the mentee's consent before taking or uploading photographs.
        </div>

        <input type="file" class="form-control mb-3" id="photoFileInput" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>

        <!-- Client-side Selected Previews -->
        <div class="row g-3 mb-3" id="selectedPreviewsGrid"></div>

        <!-- Upload Progress -->
        <div class="progress mb-3 d-none" id="uploadProgressWrap" style="height: 18px;">
            <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" id="uploadProgressBar" style="width: 0%;">0%</div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 justify-content-end" id="formActionButtons">
        <button type="button" class="btn btn-outline-primary d-none" id="btnUploadExtraOnly" onclick="uploadExtraPhotosOnly()">
            <i class="bi bi-cloud-arrow-up me-1"></i>Upload Selected Photos Only
        </button>
        <button type="submit" class="btn btn-success px-4" id="btnCompleteSubmit">
            <i class="bi bi-check2-circle me-1"></i>Submit &amp; Complete Meeting
        </button>
    </div>
</form>

<!-- Meeting Photos Gallery -->
<div class="card card-custom p-4 border-0 shadow-sm">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-collection-fill text-primary me-2"></i>Meeting Photos (<span id="savedPhotoCount">0</span>)</h5>
        <span class="small text-muted" id="galleryMetaInfo"></span>
    </div>
    <div class="row g-3" id="savedGalleryGrid">
        <div class="col-12 text-muted small">No photographs uploaded for this meeting yet.</div>
    </div>
</div>

<!-- Full-Size Lightbox Modal -->
<div class="modal fade" id="photoLightboxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="lightboxTitle">Meeting Photograph</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center bg-dark p-2">
                <img src="" id="lightboxImg" class="img-fluid rounded" alt="Meeting evidence" style="max-height:75vh;">
            </div>
        </div>
    </div>
</div>

<script>
const meetingId = <?= $meetingId ?>;
let meetingData = null;
let savedPhotos = [];
let selectedFiles = [];
let capturedGeo = { lat: null, lng: null };

if (navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(
        (pos) => { capturedGeo = { lat: pos.coords.latitude, lng: pos.coords.longitude }; },
        () => {},
        { enableHighAccuracy: false, timeout: 4000 }
    );
}

function esc(v) { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; }
function showAlert(msg, type = 'success') {
    document.getElementById('completeMeetingAlert').innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${esc(msg)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function toggleFollowDate() {
    const req = document.getElementById('fFollowReq').value === '1';
    document.getElementById('followDateWrap').classList.toggle('d-none', !req);
    document.getElementById('fFollowDate').required = req;
}

async function loadMeetingCompletionData() {
    const res = await fetch(`/api/mentor/meeting-complete.php?meeting_id=${meetingId}`);
    const j = await res.json();
    if (!j.success) {
        showAlert(j.message || 'Unable to load meeting.', 'danger');
        return;
    }

    meetingData = j.data.meeting;
    savedPhotos = j.data.photos || [];
    document.getElementById('csrfTokenInput').value = j.data.csrf_token;

    const isCompleted = meetingData.completion_status === 'COMPLETED';
    const badge = document.getElementById('completionStatusBadge');
    badge.className = isCompleted ? 'badge bg-success-subtle text-success border border-success-subtle' : 'badge bg-warning-subtle text-warning border border-warning-subtle';
    badge.textContent = isCompleted ? `COMPLETED (${meetingData.completed_at || ''})` : 'PENDING COMPLETION';

    document.getElementById('photoRequirementBadge').textContent =
        meetingData.meeting_type === 'In-person'
            ? 'In-person: At least 1 photo required (JPG, PNG, WEBP • Max 5 MB)'
            : 'Online: Photos optional (JPG, PNG, WEBP • Max 5 MB)';

    document.getElementById('meetingMetaGrid').innerHTML = `
        <div class="col-md-3"><strong>Meeting ID:</strong><br><span class="font-mono">#${esc(meetingData.id)}</span></div>
        <div class="col-md-3"><strong>Mentor:</strong><br>${esc(meetingData.mentor_name)} (<span class="font-mono">${esc(meetingData.mentor_staff_id)}</span>)</div>
        <div class="col-md-3"><strong>Mentee:</strong><br>${esc(meetingData.student_name)} (<span class="font-mono">${esc(meetingData.register_number)}</span>)</div>
        <div class="col-md-3"><strong>Department / Program:</strong><br>${esc(meetingData.department_name || '—')} &bull; ${esc(meetingData.program_name || '')}</div>
        <div class="col-md-3"><strong>Year &amp; Semester:</strong><br>${esc(meetingData.year_name || '—')} &bull; ${esc(meetingData.semester_name || '')}</div>
        <div class="col-md-3"><strong>Scheduled Date:</strong><br>${esc(meetingData.meeting_date)} ${esc((meetingData.start_time || '').substring(0,5))}</div>
        <div class="col-md-3"><strong>Actual Date:</strong><br>${esc(meetingData.actual_meeting_date || meetingData.meeting_date)}</div>
        <div class="col-md-3"><strong>Type &amp; Location:</strong><br><span class="badge bg-light text-dark border">${esc(meetingData.meeting_type)}</span> ${esc(meetingData.meeting_location || '—')}</div>
    `;

    document.getElementById('fTopic').value = meetingData.meeting_title || '';
    document.getElementById('fActualDate').value = meetingData.actual_meeting_date || meetingData.meeting_date || '<?= date('Y-m-d') ?>';
    document.getElementById('fLocation').value = meetingData.meeting_location || '';
    document.getElementById('fSummary').value = meetingData.meeting_summary || '';
    document.getElementById('fConcerns').value = meetingData.student_concerns || '';
    document.getElementById('fGuidance').value = meetingData.guidance_provided || '';
    document.getElementById('fActions').value = meetingData.action_items || '';
    document.getElementById('fRemarks').value = meetingData.mentor_remarks || '';
    document.getElementById('fFollowReq').value = String(meetingData.follow_up_required || 0);
    document.getElementById('fFollowDate').value = meetingData.follow_up_date || '';
    document.getElementById('fSharePhotos').checked = Number(meetingData.share_photos_with_student) === 1;
    toggleFollowDate();

    const isClosed = (meetingData.completion_status === 'COMPLETED' || !Number(meetingData.is_editable));
    document.getElementById('photoUploadSection').classList.toggle('d-none', isClosed);
    document.getElementById('formActionButtons').classList.toggle('d-none', isClosed);
    document.getElementById('btnUploadExtraOnly').classList.toggle('d-none', isClosed);

    const formEls = document.querySelectorAll('#completeMeetingForm input, #completeMeetingForm textarea, #completeMeetingForm select');
    formEls.forEach(el => {
        if (el.type !== 'hidden') el.disabled = isClosed;
    });

    if (isClosed) {
        document.getElementById('completeMeetingAlert').innerHTML = `
            <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div><i class="bi bi-lock-fill me-2"></i><strong>Meeting Completed &amp; Closed:</strong> This mentoring meeting report is finalized and locked.</div>
                <a href="<?= APP_BASE_PATH ?>/faculty/mentor.php" class="btn btn-sm btn-success">Back to Mentor Dashboard</a>
            </div>`;
    }

    renderSavedGallery();
}

function renderSavedGallery() {
    document.getElementById('savedPhotoCount').textContent = savedPhotos.length;
    document.getElementById('galleryMetaInfo').textContent = meetingData ? `Meeting #${meetingData.id} • ${meetingData.meeting_title}` : '';
    const grid = document.getElementById('savedGalleryGrid');
    if (!savedPhotos.length) {
        grid.innerHTML = '<div class="col-12 text-muted small">No photographs uploaded for this meeting yet.</div>';
        return;
    }
    grid.innerHTML = savedPhotos.map(p => {
        const locText = p.location_label || meetingData?.meeting_location || (meetingData?.meeting_type === 'Online' ? 'Online Meeting' : 'Campus');
        const gpsText = (p.latitude && p.longitude) ? `${Number(p.latitude).toFixed(4)}, ${Number(p.longitude).toFixed(4)}` : '';
        return `
        <div class="col-6 col-md-3">
            <div class="card border h-100 overflow-hidden shadow-sm">
                <div class="position-relative" style="cursor:pointer;" onclick="openLightbox(${p.id}, '${esc(p.original_filename)}', '${esc(p.uploaded_at)}', '${esc(locText)}', '${esc(gpsText)}')">
                    <img src="<?= APP_BASE_PATH ?>/api/mentor/photo.php?id=${p.id}" alt="${esc(p.original_filename)}"
                         style="height:150px; width:100%; object-fit:cover; display:block;">
                    <div class="position-absolute bottom-0 start-0 end-0 px-2 py-1 text-white text-truncate"
                         style="background:rgba(15,23,42,0.75); font-size:0.7rem;">
                        <i class="bi bi-geo-alt-fill text-warning me-1"></i>${esc(locText)}
                    </div>
                </div>
                <div class="p-2 small">
                    <div class="text-truncate fw-semibold">${esc(p.original_filename)}</div>
                    <div class="text-muted" style="font-size:0.72rem;"><i class="bi bi-geo-alt text-primary me-1"></i>${esc(locText)}${gpsText ? ` (${esc(gpsText)})` : ''}</div>
                    <div class="text-muted" style="font-size:0.72rem;">Uploaded: ${esc(p.uploaded_at)}</div>
                    ${meetingData && meetingData.completion_status !== 'COMPLETED' && Number(meetingData.is_editable) ? `
                        <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-1 py-0" onclick="deleteSavedPhoto(${p.id})">Remove</button>
                    ` : ''}
                </div>
            </div>
        </div>`;
    }).join('');
}

function openLightbox(id, name, dt, loc, gps) {
    const locInfo = loc ? ` • 📍 ${loc}${gps ? ' (' + gps + ')' : ''}` : '';
    document.getElementById('lightboxTitle').textContent = `${name} (${dt})${locInfo}`;
    document.getElementById('lightboxImg').src = `/api/mentor/photo.php?id=${id}`;
    new bootstrap.Modal(document.getElementById('photoLightboxModal')).show();
}

document.getElementById('photoFileInput').addEventListener('change', (e) => {
    const files = Array.from(e.target.files || []);
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    for (const f of files) {
        if (!allowed.includes(f.type)) {
            showAlert(`${f.name} is not a supported JPG, PNG, or WEBP image.`, 'warning');
            continue;
        }
        if (f.size > 5 * 1024 * 1024) {
            showAlert(`${f.name} exceeds the 5 MB per-image limit.`, 'warning');
            continue;
        }
        selectedFiles.push(f);
    }
    e.target.value = '';
    renderSelectedPreviews();
});

function renderSelectedPreviews() {
    const grid = document.getElementById('selectedPreviewsGrid');
    if (!selectedFiles.length) {
        grid.innerHTML = '';
        return;
    }
    grid.innerHTML = selectedFiles.map((f, idx) => {
        const url = URL.createObjectURL(f);
        return `
        <div class="col-6 col-md-3">
            <div class="card border-primary h-100 overflow-hidden">
                <img src="${url}" style="height:130px; object-fit:cover;" alt="Preview">
                <div class="p-2 small d-flex justify-content-between align-items-center">
                    <span class="text-truncate me-1">${esc(f.name)}</span>
                    <button type="button" class="btn btn-sm btn-danger py-0 px-2" onclick="removeSelectedFile(${idx})">&times;</button>
                </div>
            </div>
        </div>`;
    }).join('');
}

function removeSelectedFile(idx) {
    selectedFiles.splice(idx, 1);
    renderSelectedPreviews();
}

function sendFormWithProgress(formData) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        const wrap = document.getElementById('uploadProgressWrap');
        const bar = document.getElementById('uploadProgressBar');
        wrap.classList.remove('d-none');
        bar.style.width = '0%';
        bar.textContent = '0%';

        xhr.upload.addEventListener('progress', (e) => {
            if (e.lengthComputable) {
                const pct = Math.round((e.loaded / e.total) * 100);
                bar.style.width = pct + '%';
                bar.textContent = pct + '%';
            }
        });
        xhr.addEventListener('load', () => {
            try {
                resolve(JSON.parse(xhr.responseText));
            } catch {
                reject(new Error('Invalid server response.'));
            }
        });
        xhr.addEventListener('error', () => reject(new Error('Network upload error.')));
        xhr.open('POST', '/api/mentor/meeting-complete.php');
        xhr.send(formData);
    });
}

async function uploadExtraPhotosOnly() {
    if (!selectedFiles.length) {
        showAlert('Select one or more photographs first.', 'warning');
        return;
    }
    const fd = new FormData();
    fd.append('action', 'upload_photos');
    fd.append('meeting_id', meetingId);
    fd.append('meeting_location', document.getElementById('fLocation').value);
    if (capturedGeo.lat !== null && capturedGeo.lng !== null) {
        fd.append('latitude', capturedGeo.lat);
        fd.append('longitude', capturedGeo.lng);
    }
    fd.append('csrf_token', document.getElementById('csrfTokenInput').value);
    selectedFiles.forEach(f => fd.append('photos[]', f));
    try {
        const j = await sendFormWithProgress(fd);
        if (!j.success) throw new Error(j.message);
        selectedFiles = [];
        renderSelectedPreviews();
        showAlert(j.message, 'success');
        loadMeetingCompletionData();
    } catch (err) {
        showAlert(err.message, 'danger');
    }
}

async function deleteSavedPhoto(photoId) {
    if (!confirm('Remove this photograph from meeting evidence?')) return;
    const fd = new FormData();
    fd.append('action', 'delete_photo');
    fd.append('meeting_id', meetingId);
    fd.append('photo_id', photoId);
    fd.append('csrf_token', document.getElementById('csrfTokenInput').value);
    const res = await fetch('/api/mentor/meeting-complete.php', { method: 'POST', body: fd });
    const j = await res.json();
    showAlert(j.message, j.success ? 'success' : 'danger');
    if (j.success) loadMeetingCompletionData();
}

document.getElementById('completeMeetingForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (meetingData && meetingData.meeting_type === 'In-person' && (savedPhotos.length + selectedFiles.length) < 1) {
        showAlert('An In-person meeting requires at least one uploaded photograph before completion.', 'danger');
        return;
    }
    const btn = document.getElementById('btnCompleteSubmit');
    btn.disabled = true;
    const fd = new FormData(e.target);
    fd.append('action', 'complete_meeting');
    if (capturedGeo.lat !== null && capturedGeo.lng !== null) {
        fd.append('latitude', capturedGeo.lat);
        fd.append('longitude', capturedGeo.lng);
    }
    selectedFiles.forEach(f => fd.append('photos[]', f));
    try {
        const j = await sendFormWithProgress(fd);
        if (!j.success) throw new Error(j.message);
        selectedFiles = [];
        renderSelectedPreviews();
        showAlert(j.message, 'success');
        loadMeetingCompletionData();
    } catch (err) {
        showAlert(err.message, 'danger');
    } finally {
        btn.disabled = false;
    }
});

document.addEventListener('DOMContentLoaded', loadMeetingCompletionData);
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
