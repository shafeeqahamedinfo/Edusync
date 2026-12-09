<?php
/**
 * EduSync Admin: Subjects Management
 */
$pageTitle = 'Academic Curriculum & Subjects';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$departments = $db->query("SELECT * FROM departments WHERE status='active' ORDER BY name")->fetchAll();
$semesters = $db->query("SELECT * FROM semesters ORDER BY semester_number ASC")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Subjects & Course Catalog</h2>
        <p class="text-muted mb-0">Credit units, curriculum codes, and department allocations.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#subjectModal" onclick="openSubjectModal()">
        <i class="bi bi-plus-lg me-1"></i>Add Subject
    </button>
</div>

<!-- Table Card -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Subject Name</th>
                    <th>Department</th>
                    <th>Semester</th>
                    <th>Credits</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="subjectTableBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading subjects...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="subjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="subjectForm" onsubmit="saveSubject(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="subjectModalTitle">Add Subject</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="subj_id" name="id" value="0">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Subject Code *</label>
                        <input type="text" class="form-control" name="subject_code" id="subject_code" placeholder="e.g. CS501" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Subject Name *</label>
                        <input type="text" class="form-control" name="subject_name" id="subject_name" placeholder="e.g. Distributed Computing" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Department *</label>
                        <select class="form-select" name="department_id" id="department_id" required>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?> (<?= htmlspecialchars($d['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Semester *</label>
                            <select class="form-select" name="semester_id" id="semester_id" required>
                                <?php foreach ($semesters as $s): ?>
                                    <option value="<?= $s['id'] ?>" <?= ($s['semester_number']==5)?'selected':'' ?>><?= htmlspecialchars($s['semester_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Credits</label>
                            <input type="number" class="form-control" name="credits" id="credits" value="4" min="1" max="10">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Status</label>
                        <select class="form-select" name="status" id="status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save Subject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let subjectData = [];

async function loadSubjects() {
    const res = await EduSync.api('/edu/api/subjects/list.php');
    if (res.success && Array.isArray(res.data)) {
        subjectData = res.data;
        renderSubjectTable();
    }
}

function renderSubjectTable() {
    const tbody = document.getElementById('subjectTableBody');
    if (!subjectData.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No subjects found</td></tr>`;
        return;
    }
    tbody.innerHTML = subjectData.map(s => `
        <tr>
            <td class="font-mono fw-bold text-dark">${s.subject_code}</td>
            <td class="fw-semibold text-dark">${s.subject_name}</td>
            <td><span class="badge bg-light text-dark border">${s.department_code || s.department_name}</span></td>
            <td><small class="text-muted">${s.semester_name}</small></td>
            <td><span class="badge bg-secondary-subtle text-secondary">${s.credits} Credits</span></td>
            <td><span class="badge badge-custom ${s.status === 'active' ? 'badge-success' : 'badge-danger'}">${s.status}</span></td>
            <td class="text-end">
                <button class="btn btn-sm btn-light border p-1 px-2" onclick="editSubject(${s.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-light border p-1 px-2 text-danger" onclick="deleteSubject(${s.id})" title="Delete"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function openSubjectModal() {
    document.getElementById('subjectModalTitle').textContent = 'Add Subject';
    document.getElementById('subj_id').value = '0';
    document.getElementById('subjectForm').reset();
}

function editSubject(id) {
    const s = subjectData.find(item => item.id == id);
    if (!s) return;
    document.getElementById('subjectModalTitle').textContent = 'Edit Subject';
    document.getElementById('subj_id').value = s.id;
    document.getElementById('subject_code').value = s.subject_code;
    document.getElementById('subject_name').value = s.subject_name;
    document.getElementById('department_id').value = s.department_id;
    document.getElementById('semester_id').value = s.semester_id;
    document.getElementById('credits').value = s.credits;
    document.getElementById('status').value = s.status;
    new bootstrap.Modal(document.getElementById('subjectModal')).show();
}

async function saveSubject(e) {
    e.preventDefault();
    const form = document.getElementById('subjectForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/subjects/save.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('subjectModal')).hide();
        loadSubjects();
    } else {
        EduSync.toast(res.message || 'Error saving subject', 'danger');
    }
}

async function deleteSubject(id) {
    if (!confirm('Are you sure you want to remove this subject?')) return;
    const res = await EduSync.api(`/edu/api/subjects/index.php?id=${id}`, 'DELETE');
    if (res.success) {
        EduSync.toast('Subject removed.', 'success');
        loadSubjects();
    } else {
        EduSync.toast(res.message || 'Error deleting subject', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadSubjects);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
