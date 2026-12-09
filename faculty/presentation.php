<?php
/**
 * EduSync Faculty: Presentation Upload & Catalog
 * In-Page Document Viewer & Live Classroom Launcher
 */
$pageTitle = 'Presentations & Slide Deck Catalog';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
$subjects = $db->query("SELECT * FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
$sections = $db->query("SELECT s.*, c.name AS class_name, sem.semester_name, ay.year_name FROM sections s LEFT JOIN classes c ON s.class_id = c.id LEFT JOIN semesters sem ON s.semester_id = sem.id LEFT JOIN academic_years ay ON s.academic_year_id = ay.id ORDER BY s.name")->fetchAll();
$classrooms = $db->query("SELECT * FROM classrooms WHERE status='active' ORDER BY classroom_name")->fetchAll();
require_once __DIR__ . '/../services/TimetableService.php';

$timetableId = (int)($_GET['timetable_id'] ?? 0);
$timetableEntry = null;
if ($timetableId > 0) {
    $timetableEntry = TimetableService::getEntryById($timetableId);
    if ($timetableEntry && (int)$timetableEntry['faculty_id'] !== $facultyId) {
        $timetableEntry = null;
    }
}
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Interactive Slide Decks & Document Catalog</h2>
        <p class="text-muted mb-0">Upload PDF, PPT, or PPTX lecture slides, preview documents directly in the page, and broadcast live synchronized sessions.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm" onclick="loadPresentations()">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#uploadModal">
            <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload Slide Deck
        </button>
    </div>
</div>

<?php if ($timetableEntry): ?>
    <div class="alert alert-primary border-0 shadow-sm p-3 mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%);">
        <div class="d-flex align-items-center gap-3">
            <span class="p-2 bg-primary text-white rounded-circle"><i class="bi bi-easel2-fill fs-5"></i></span>
            <div>
                <strong class="text-primary-emphasis d-block">Scheduled Lecture Session Linked</strong>
                <div class="small text-dark">
                    <b><?= htmlspecialchars($timetableEntry['subject_code']) ?></b> (<?= htmlspecialchars($timetableEntry['subject_name']) ?>) 
                    &bull; Target Section: <span class="badge bg-primary"><?= htmlspecialchars($timetableEntry['section_name']) ?></span>
                    &bull; Classroom: <span class="badge bg-light text-dark border"><?= htmlspecialchars($timetableEntry['room_number']) ?></span>
                    &bull; Schedule: <span class="font-mono text-dark fw-bold"><?= $timetableEntry['day_of_week'] ?> (<?= substr($timetableEntry['start_time'], 0, 5) ?> - <?= substr($timetableEntry['end_time'], 0, 5) ?>)</span>
                </div>
            </div>
        </div>
        <span class="badge bg-primary px-3 py-2"><i class="bi bi-broadcast me-1"></i>Ready to Broadcast</span>
    </div>
<?php endif; ?>

<!-- In-Page Live Presentation Document Viewer -->
<div class="card card-custom overflow-hidden mb-4 border-0 shadow-sm" id="inPageDeckViewer">
    <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="p-2 bg-primary bg-opacity-10 text-primary rounded-3">
                <i class="bi bi-file-earmark-slides-fill fs-5" id="viewerIcon"></i>
            </span>
            <div>
                <h5 class="fw-bold mb-0 text-dark" id="viewerTitle">Presentation Document Preview</h5>
                <small class="text-muted" id="viewerSubtext">Select a slide deck below or upload a file to preview directly in this page</small>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2" id="viewerActions">
            <!-- Page controls for PDF -->
            <div class="btn-group btn-group-sm" role="group" id="pdfPageNav" style="display: none;">
                <button type="button" class="btn btn-outline-secondary" onclick="stepViewerPage(-1)" title="Previous Page">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <span class="input-group-text bg-light text-dark font-mono px-2 py-0 small" id="viewerPageBadge">Page 1 / 1</span>
                <button type="button" class="btn btn-outline-secondary" onclick="stepViewerPage(1)" title="Next Page">
                    <i class="bi bi-chevron-right"></i>
                </button>
            </div>

            <a href="#" target="_blank" id="viewerNewTabBtn" class="btn btn-sm btn-outline-secondary" style="display: none;" title="Open in new window">
                <i class="bi bi-box-arrow-up-right me-1"></i>Open
            </a>
            <a href="#" download id="viewerDownloadBtn" class="btn btn-sm btn-outline-secondary" style="display: none;" title="Download original file">
                <i class="bi bi-download me-1"></i>Download
            </a>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleViewerFullscreen()" title="Fullscreen Preview">
                <i class="bi bi-arrows-fullscreen"></i>
            </button>
            <button type="button" class="btn btn-sm btn-success" id="viewerLaunchBtn" style="display: none;" onclick="launchSelectedFromViewer()">
                <i class="bi bi-broadcast me-1"></i>Start Classroom with this Deck
            </button>
        </div>
    </div>

    <div class="card-body p-0 position-relative bg-light" id="viewerCardBody">
        <!-- Frame Container -->
        <div id="viewerFrameWrapper" style="width: 100%; height: 600px; display: none;">
            <iframe id="viewerDocIframe" src="" style="width: 100%; height: 100%; border: none; background: #fff;" allowfullscreen></iframe>
        </div>

        <!-- Placeholder when nothing is selected -->
        <div id="viewerPlaceholder" class="text-center py-5">
            <div class="mb-3">
                <i class="bi bi-file-earmark-arrow-up text-primary text-opacity-50" style="font-size: 3.5rem;"></i>
            </div>
            <h5 class="fw-bold text-dark mb-1">No Presentation Selected</h5>
            <p class="text-muted small mb-3">Upload a new lecture slide deck (PDF / PPT / PPTX) or click <strong>View in Page</strong> on any deck below.</p>
            <button class="btn btn-primary btn-sm px-4" data-bs-toggle="modal" data-bs-target="#uploadModal">
                <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload Slide Deck
            </button>
        </div>
    </div>
</div>

<!-- Uploaded Slide Decks Table -->
<div class="card card-custom overflow-hidden mb-4">
    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-collection-play me-2 text-primary"></i>Slide Deck Catalog</h5>
        <span class="badge bg-light text-dark border" id="deckCountBadge">0 Decks</span>
    </div>
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Deck Title</th>
                    <th>Uploaded File</th>
                    <th>Course Subject</th>
                    <th>Slides / Pages</th>
                    <th>Format</th>
                    <th>Uploaded On</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="presentationTableBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading slide decks...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Launch Classroom Modal -->
<div class="modal fade" id="launchModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="launchForm" onsubmit="launchClassroom(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Launch Interactive Classroom</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="launch_pres_id" name="presentation_id">
                    <input type="hidden" id="launch_timetable_id" name="timetable_id" value="<?= $timetableId ?>">

                    <div class="p-3 bg-light rounded border mb-3">
                        <small class="text-muted text-uppercase fw-bold d-block" style="font-size: 0.7rem;">Selected Slide Deck</small>
                        <h6 class="fw-bold text-dark mb-1" id="launch_pres_title">Selected Title</h6>
                        <span class="badge bg-primary-subtle text-primary" id="launch_pres_file">file.pdf</span>
                    </div>

                    <p class="small text-muted mb-3">
                        Launching will generate a <strong>6-digit classroom code</strong> and temporary QR code for students to connect their interactive viewer screens.
                    </p>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Target Section *</label>
                            <select class="form-select form-select-sm" name="section_id" id="launch_section_id" required>
                                <?php foreach ($sections as $s): ?>
                                    <option value="<?= $s['id'] ?>" <?= ($timetableEntry && $s['id'] == $timetableEntry['section_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(($s['class_name'] ? $s['class_name'] . ' - ' : '') . 'Sec ' . $s['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Registered Classroom (GPS) *</label>
                            <select class="form-select form-select-sm" name="classroom_id" id="launch_classroom_id" required>
                                <?php foreach ($classrooms as $cr): ?>
                                    <option value="<?= $cr['id'] ?>" <?= ($timetableEntry && $cr['classroom_id'] == $cr['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(($cr['classroom_name'] ?: $cr['room_number']) . " ({$cr['allowed_radius']}m GPS)") ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Class Date *</label>
                            <input type="date" class="form-control form-control-sm" name="class_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Start Time *</label>
                            <input type="time" class="form-control form-control-sm" name="start_time" value="<?= $timetableEntry ? substr($timetableEntry['start_time'], 0, 5) : date('H:i') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Expected End Time *</label>
                            <input type="time" class="form-control form-control-sm" name="expected_end_time" value="<?= $timetableEntry ? substr($timetableEntry['end_time'], 0, 5) : date('H:i', strtotime('+60 minutes')) ?>" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-broadcast me-1"></i>Start Live Presentation</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Upload Slide Deck Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="uploadPresForm" onsubmit="uploadPresentation(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Upload Slide Deck (PDF / PPT / PPTX)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Presentation Title *</label>
                            <input type="text" class="form-control" name="title" id="upload_title" placeholder="e.g. Distributed Database Transactions & Concurrency" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Subject *</label>
                            <select class="form-select" name="subject_id" required>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= $s['id'] ?>" <?= ($timetableEntry && $s['id'] == $timetableEntry['subject_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($s['subject_code']) ?> - <?= htmlspecialchars($s['subject_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label small fw-bold">Slide File (PDF, PPT, PPTX) *</label>
                            <input type="file" class="form-control" name="presentation_file" id="upload_file_input" accept=".pdf,.ppt,.pptx" required onchange="handleFileSelected(this)">
                            <div class="form-text small text-muted">
                                Uploaded PDF pages are automatically detected and prepared for synchronized live classroom projection.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Slides / Pages Count</label>
                            <input type="number" class="form-control" name="total_slides" id="upload_total_slides" value="1" min="1" max="200">
                            <div class="form-text small text-muted">Auto-detected from PDF/PPTX file upon upload.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Target Section (Optional Link)</label>
                            <select class="form-select" name="section_id">
                                <option value="">General (All Sections)</option>
                                <?php foreach ($sections as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="uploadSubmitBtn">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload & View in Page
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let presList = [];
let currentDeck = null;
let currentViewerPage = 1;

function handleFileSelected(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const titleInput = document.getElementById('upload_title');
        if (!titleInput.value.trim()) {
            const nameWithoutExt = file.name.replace(/\.[^/.]+$/, "");
            titleInput.value = nameWithoutExt;
        }
    }
}

async function loadPresentations(autoSelectId = null) {
    const res = await EduSync.api('/edu/api/presentation/list.php');
    const tbody = document.getElementById('presentationTableBody');
    const countBadge = document.getElementById('deckCountBadge');

    if (res.success && Array.isArray(res.data)) {
        presList = res.data;
        if (countBadge) countBadge.textContent = `${presList.length} Decks`;

        if (!presList.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No slide decks uploaded yet. Click "Upload Slide Deck" to get started.</td></tr>`;
            closeViewer();
            return;
        }

        tbody.innerHTML = presList.map(p => {
            const isSelected = currentDeck && currentDeck.id === p.id;
            const ext = (p.file_name || p.file_path || '').split('.').pop().toLowerCase();
            const badgeClass = ext === 'pdf' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning';

            return `
            <tr id="pres-row-${p.id}" class="${isSelected ? 'table-primary' : ''}">
                <td class="fw-semibold text-dark">
                    <a href="javascript:void(0)" onclick="previewPresentation(${p.id})" class="text-decoration-none text-dark fw-bold">
                        <i class="bi bi-file-earmark-slides text-primary me-2"></i>${escapeHtml(p.title)}
                    </a>
                </td>
                <td>
                    <span class="small font-mono text-muted text-truncate d-inline-block" style="max-width: 180px;" title="${escapeHtml(p.file_name || '')}">
                        ${escapeHtml(p.file_name || 'deck.' + ext)}
                    </span>
                </td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(p.subject_code || '')} - ${escapeHtml(p.subject_name || '')}</span></td>
                <td><span class="badge bg-primary-subtle text-primary">${p.total_slides} ${p.total_slides == 1 ? 'slide' : 'slides'}</span></td>
                <td><span class="badge ${badgeClass} text-uppercase font-mono">${ext}</span></td>
                <td><small class="text-muted">${p.created_at}</small></td>
                <td class="text-end">
                    <div class="d-inline-flex gap-1">
                        <button class="btn btn-sm btn-primary py-1 px-2" onclick="previewPresentation(${p.id})" title="View uploaded file in page">
                            <i class="bi bi-eye-fill me-1"></i>View in Page
                        </button>
                        <button class="btn btn-sm btn-outline-success py-1 px-2" onclick="openLaunchModal(${p.id})" title="Start Classroom with this Deck">
                            <i class="bi bi-broadcast me-1"></i>Start
                        </button>
                        ${p.file_path ? `
                            <a href="/edu/${p.file_path}" download class="btn btn-sm btn-outline-secondary py-1 px-2" title="Download">
                                <i class="bi bi-download"></i>
                            </a>
                        ` : ''}
                        <button class="btn btn-sm btn-outline-danger py-1 px-2" onclick="deletePresentation(${p.id}, '${escapeHtml(p.title)}')" title="Delete Deck">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
            </tr>
            `;
        }).join('');

        // Determine which deck to select in viewer
        if (autoSelectId) {
            previewPresentation(autoSelectId);
        } else if (!currentDeck && presList.length > 0) {
            // Auto-preview the latest uploaded deck
            previewPresentation(presList[0].id, false);
        } else if (currentDeck) {
            // Re-select current deck if it still exists
            const stillExists = presList.find(p => p.id === currentDeck.id);
            if (stillExists) {
                previewPresentation(stillExists.id, false);
            } else if (presList.length > 0) {
                previewPresentation(presList[0].id, false);
            }
        }
    }
}

function previewPresentation(presId, scrollIntoView = true) {
    const deck = presList.find(p => Number(p.id) === Number(presId));
    if (!deck) return;

    currentDeck = deck;
    currentViewerPage = 1;

    // Update row highlighting
    document.querySelectorAll('#presentationTableBody tr').forEach(r => r.classList.remove('table-primary'));
    const row = document.getElementById(`pres-row-${presId}`);
    if (row) row.classList.add('table-primary');

    // Update Viewer Elements
    const wrapper = document.getElementById('viewerFrameWrapper');
    const placeholder = document.getElementById('viewerPlaceholder');
    const iframe = document.getElementById('viewerDocIframe');
    const titleEl = document.getElementById('viewerTitle');
    const subtextEl = document.getElementById('viewerSubtext');
    const newTabBtn = document.getElementById('viewerNewTabBtn');
    const downloadBtn = document.getElementById('viewerDownloadBtn');
    const launchBtn = document.getElementById('viewerLaunchBtn');
    const pageNav = document.getElementById('pdfPageNav');
    const pageBadge = document.getElementById('viewerPageBadge');
    const viewerIcon = document.getElementById('viewerIcon');

    titleEl.textContent = deck.title;
    subtextEl.innerHTML = `
        <span class="badge bg-light text-dark border me-1">${escapeHtml(deck.subject_code || '')} ${escapeHtml(deck.subject_name || '')}</span>
        <span class="badge bg-primary-subtle text-primary me-1">${deck.total_slides} ${deck.total_slides == 1 ? 'Page' : 'Pages'}</span>
        <span class="font-mono text-muted small"><i class="bi bi-file-earmark me-1"></i>${escapeHtml(deck.file_name || '')}</span>
    `;

    const ext = (deck.file_name || deck.file_path || '').split('.').pop().toLowerCase();
    if (ext === 'pdf') {
        viewerIcon.className = 'bi bi-file-earmark-pdf-fill fs-5 text-danger';
    } else if (ext === 'ppt' || ext === 'pptx') {
        viewerIcon.className = 'bi bi-file-earmark-slides-fill fs-5 text-warning';
    } else {
        viewerIcon.className = 'bi bi-file-earmark-slides-fill fs-5 text-primary';
    }

    if (deck.file_path && ext === 'pdf') {
        const fileUrl = `/edu/${deck.file_path}`;
        iframe.src = `${fileUrl}#page=1&zoom=page-width&navpanes=0`;
        wrapper.style.display = 'block';
        placeholder.style.display = 'none';

        newTabBtn.href = fileUrl;
        newTabBtn.style.display = 'inline-flex';

        downloadBtn.href = fileUrl;
        downloadBtn.style.display = 'inline-flex';

        launchBtn.style.display = 'inline-flex';

        if (deck.total_slides > 1) {
            pageNav.style.display = 'inline-flex';
            pageBadge.textContent = `Page 1 / ${deck.total_slides}`;
        } else {
            pageNav.style.display = 'none';
        }
    } else {
        wrapper.style.display = 'none';
        placeholder.style.display = 'block';
        newTabBtn.style.display = 'none';
        downloadBtn.style.display = 'none';
        launchBtn.style.display = 'inline-flex';
        pageNav.style.display = 'none';

        placeholder.innerHTML = `
            <div class="text-center py-5 px-3">
                <div class="p-3 bg-primary bg-opacity-10 rounded-circle d-inline-flex mb-3">
                    <i class="bi bi-easel2-fill text-primary" style="font-size: 2.5rem;"></i>
                </div>
                <h4 class="fw-bold text-dark mb-2">${escapeHtml(deck.title)}</h4>
                <p class="text-muted mx-auto mb-4" style="max-width: 540px;">
                    This interactive slide deck contains <strong>${deck.total_slides} synchronized slides</strong> ready for live broadcast.
                    Students can participate in live polls, submit doubts, and view annotations directly.
                </p>
                <button type="button" class="btn btn-primary px-4 py-2 fw-semibold" onclick="openLaunchModal(${deck.id})">
                    <i class="bi bi-broadcast me-1"></i>Start Live Classroom Broadcast
                </button>
            </div>
        `;
    }

    if (scrollIntoView) {
        document.getElementById('inPageDeckViewer').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function stepViewerPage(delta) {
    if (!currentDeck || !currentDeck.file_path) return;
    const maxPages = currentDeck.total_slides || 1;
    let next = currentViewerPage + delta;
    if (next < 1) next = 1;
    if (next > maxPages) next = maxPages;

    currentViewerPage = next;
    const iframe = document.getElementById('viewerDocIframe');
    iframe.src = `/edu/${currentDeck.file_path}#page=${next}&zoom=page-width&navpanes=0`;

    const pageBadge = document.getElementById('viewerPageBadge');
    if (pageBadge) pageBadge.textContent = `Page ${next} / ${maxPages}`;
}

function toggleViewerFullscreen() {
    const card = document.getElementById('inPageDeckViewer');
    if (!document.fullscreenElement) {
        card.requestFullscreen().catch(err => console.error(err));
    } else {
        document.exitFullscreen();
    }
}

function launchSelectedFromViewer() {
    if (currentDeck) {
        openLaunchModal(currentDeck.id);
    }
}

function closeViewer() {
    document.getElementById('viewerFrameWrapper').style.display = 'none';
    document.getElementById('viewerPlaceholder').style.display = 'block';
    document.getElementById('viewerNewTabBtn').style.display = 'none';
    document.getElementById('viewerDownloadBtn').style.display = 'none';
    document.getElementById('viewerLaunchBtn').style.display = 'none';
    document.getElementById('pdfPageNav').style.display = 'none';
    document.getElementById('viewerTitle').textContent = 'Presentation Document Preview';
    document.getElementById('viewerSubtext').textContent = 'Upload a slide deck to preview directly in this page';
    currentDeck = null;
}

function openLaunchModal(presId) {
    const deck = presList.find(p => p.id === presId);
    if (!deck) return;

    document.getElementById('launch_pres_id').value = presId;
    document.getElementById('launch_pres_title').textContent = deck.title;
    document.getElementById('launch_pres_file').textContent = `${deck.file_name || 'deck'} (${deck.total_slides} slides)`;

    new bootstrap.Modal(document.getElementById('launchModal')).show();
}

async function launchClassroom(e) {
    e.preventDefault();
    const form = document.getElementById('launchForm');
    const formData = new FormData(form);
    const payload = Object.fromEntries(formData.entries());
    const res = await EduSync.api('/edu/api/classroom/start.php', 'POST', payload);
    if (res.success && res.data) {
        EduSync.toast('Interactive Classroom & GPS Attendance Tracking Started!', 'success');
        window.location.href = `/edu/faculty/start-classroom.php?session_id=${res.data.session_id}`;
    } else {
        EduSync.toast(res.message || 'Error launching classroom', 'danger');
    }
}

async function uploadPresentation(e) {
    e.preventDefault();
    const form = document.getElementById('uploadPresForm');
    const submitBtn = document.getElementById('uploadSubmitBtn');
    const originalBtnHtml = submitBtn.innerHTML;

    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Uploading & Processing...';

    const formData = new FormData(form);
    try {
        const res = await EduSync.api('/edu/api/presentation/upload.php', 'POST', formData);
        if (res.success) {
            EduSync.toast(res.message || 'Deck uploaded successfully!', 'success');
            bootstrap.Modal.getInstance(document.getElementById('uploadModal')).hide();
            form.reset();

            // Refresh table and auto-preview newly uploaded deck
            const uploadedId = res.data ? res.data.presentation_id : null;
            await loadPresentations(uploadedId);
        } else {
            EduSync.toast(res.message || 'Error uploading file', 'danger');
        }
    } catch (err) {
        EduSync.toast('Upload error: ' + err.message, 'danger');
    } finally {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
    }
}

async function deletePresentation(presId, title) {
    if (!confirm(`Are you sure you want to delete the slide deck "${title}"? This cannot be undone.`)) {
        return;
    }

    try {
        const res = await EduSync.api('/edu/api/presentation/delete.php', 'POST', { id: presId });
        if (res.success) {
            EduSync.toast('Presentation deleted successfully.', 'success');
            if (currentDeck && currentDeck.id === presId) {
                currentDeck = null;
            }
            await loadPresentations();
        } else {
            EduSync.toast(res.message || 'Failed to delete presentation', 'danger');
        }
    } catch (err) {
        EduSync.toast('Delete error: ' + err.message, 'danger');
    }
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/[&<>"']/g, function(m) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[m];
    });
}

document.addEventListener('DOMContentLoaded', () => loadPresentations());
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
