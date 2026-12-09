<?php
/**
 * EduSync Faculty: Study Materials Management
 */
$pageTitle = 'Study Materials & Course Documents';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
$subjects = $db->query("SELECT * FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Study Materials & Notes</h2>
        <p class="text-muted mb-0">Upload module notes, laboratory guides, and reading materials for your students.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#uploadMaterialModal">
        <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload Material
    </button>
</div>

<!-- Materials Table -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Title & Description</th>
                    <th>Subject</th>
                    <th>Unit</th>
                    <th>File Format</th>
                    <th>Uploaded Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="materialsBody">
                <tr><td colspan="6" class="text-center py-4 text-muted">Loading study materials...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Upload Material -->
<div class="modal fade" id="uploadMaterialModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="materialForm" onsubmit="uploadMaterial(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Upload Course Document</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Document Title *</label>
                            <input type="text" class="form-control" name="title" placeholder="e.g. Unit 3: Normalization & Indexing Notes" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Unit Number *</label>
                            <input type="number" class="form-control" name="unit_number" value="1" min="1" max="10" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Subject *</label>
                            <select class="form-select" name="subject_id" required>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['subject_code']) ?> - <?= htmlspecialchars($s['subject_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Select File (PDF, PPT, DOC, Images, ZIP) *</label>
                            <input type="file" class="form-control" name="material_file" accept=".pdf,.ppt,.pptx,.doc,.docx,.zip,.png,.jpg,.jpeg" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Description / Syllabus Coverage</label>
                            <textarea class="form-control" name="description" rows="3" placeholder="Brief topics covered in this module..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload Material</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
async function loadMaterials() {
    const res = await EduSync.api('/edu/api/materials/list.php');
    const tbody = document.getElementById('materialsBody');
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted">No study materials uploaded yet</td></tr>`;
            return;
        }
        tbody.innerHTML = res.data.map(m => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark"><i class="bi bi-file-earmark-text text-primary me-2"></i>${m.title}</div>
                    <small class="text-muted">${m.description || ''}</small>
                </td>
                <td><span class="badge bg-light text-dark border">${m.subject_name}</span></td>
                <td><span class="badge bg-primary-subtle text-primary">Unit ${m.unit_number}</span></td>
                <td><span class="badge bg-secondary-subtle text-secondary text-uppercase">${m.file_type}</span></td>
                <td><small class="text-muted font-mono">${m.uploaded_at}</small></td>
                <td class="text-end">
                    <a href="/edu/${m.file_path}" target="_blank" class="btn btn-sm btn-outline-secondary py-1 px-2" download title="Download">
                        <i class="bi bi-download"></i>
                    </a>
                    <button class="btn btn-sm btn-light border p-1 px-2 text-danger ms-1" onclick="deleteMaterial(${m.id})" title="Delete">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            </tr>
        `).join('');
    }
}

async function uploadMaterial(e) {
    e.preventDefault();
    const form = document.getElementById('materialForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/materials/upload.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('uploadMaterialModal')).hide();
        form.reset();
        loadMaterials();
    } else {
        EduSync.toast(res.message || 'Error uploading file', 'danger');
    }
}

async function deleteMaterial(id) {
    if (!confirm('Are you sure you want to delete this study material?')) return;
    const res = await EduSync.api(`/edu/api/materials/delete.php?material_id=${id}`, 'POST', { material_id: id });
    if (res.success) {
        EduSync.toast('Material deleted.', 'success');
        loadMaterials();
    }
}

document.addEventListener('DOMContentLoaded', loadMaterials);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
