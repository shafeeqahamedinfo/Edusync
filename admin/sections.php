<?php
/**
 * EduSync Admin: Sections Management
 */
$pageTitle = 'Academic Sections & Batches';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$departments = $db->query("SELECT * FROM departments WHERE status='active' ORDER BY name")->fetchAll();
$years = $db->query("SELECT * FROM academic_years ORDER BY year_name DESC")->fetchAll();
$semesters = $db->query("SELECT * FROM semesters ORDER BY semester_number ASC")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Class Sections & Cohorts</h2>
        <p class="text-muted mb-0">Cohort divisions, semesters, and class grouping.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sectionModal" onclick="openSectionModal()">
        <i class="bi bi-plus-lg me-1"></i>Add Section
    </button>
</div>

<!-- Table Card -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Section Name</th>
                    <th>Department</th>
                    <th>Academic Year</th>
                    <th>Semester</th>
                    <th>Enrolled Students</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="sectionTableBody">
                <tr><td colspan="6" class="text-center py-4 text-muted">Loading sections...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="sectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="sectionForm" onsubmit="saveSection(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="sectionModalTitle">Add Section</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="section_id" name="id" value="0">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Department *</label>
                        <select class="form-select" name="department_id" id="department_id" required>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?> (<?= htmlspecialchars($d['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Section Name *</label>
                        <input type="text" class="form-control" name="name" id="name" placeholder="e.g. CSE-A" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Academic Year *</label>
                        <select class="form-select" name="academic_year_id" id="academic_year_id" required>
                            <?php foreach ($years as $y): ?>
                                <option value="<?= $y['id'] ?>" <?= ($y['is_current']) ? 'selected' : '' ?>><?= htmlspecialchars($y['year_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Semester *</label>
                        <select class="form-select" name="semester_id" id="semester_id" required>
                            <?php foreach ($semesters as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= ($s['semester_number'] == 5) ? 'selected' : '' ?>><?= htmlspecialchars($s['semester_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save Section</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let sectionData = [];

async function loadSections() {
    const res = await EduSync.api('/edu/api/sections/list.php');
    if (res.success && Array.isArray(res.data)) {
        sectionData = res.data;
        renderSectionTable();
    }
}

function renderSectionTable() {
    const tbody = document.getElementById('sectionTableBody');
    if (!sectionData.length) {
        tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted">No sections registered yet</td></tr>`;
        return;
    }
    tbody.innerHTML = sectionData.map(s => `
        <tr>
            <td class="fw-bold text-dark font-mono">${s.name}</td>
            <td><span class="badge bg-light text-dark border">${s.department_name} (${s.department_code})</span></td>
            <td><small class="text-muted">${s.year_name}</small></td>
            <td><span class="badge bg-primary-subtle text-primary">${s.semester_name}</span></td>
            <td><span class="badge bg-light text-dark border">${s.student_count || 0} students</span></td>
            <td class="text-end">
                <button class="btn btn-sm btn-light border p-1 px-2" onclick="editSection(${s.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-light border p-1 px-2 text-danger" onclick="deleteSection(${s.id})" title="Delete"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function openSectionModal() {
    document.getElementById('sectionModalTitle').textContent = 'Add Section';
    document.getElementById('section_id').value = '0';
    document.getElementById('sectionForm').reset();
}

function editSection(id) {
    const s = sectionData.find(item => item.id == id);
    if (!s) return;
    document.getElementById('sectionModalTitle').textContent = 'Edit Section';
    document.getElementById('section_id').value = s.id;
    document.getElementById('department_id').value = s.department_id;
    document.getElementById('name').value = s.name;
    document.getElementById('academic_year_id').value = s.academic_year_id;
    document.getElementById('semester_id').value = s.semester_id;
    new bootstrap.Modal(document.getElementById('sectionModal')).show();
}

async function saveSection(e) {
    e.preventDefault();
    const form = document.getElementById('sectionForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/sections/save.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('sectionModal')).hide();
        loadSections();
    } else {
        EduSync.toast(res.message || 'Error saving section', 'danger');
    }
}

async function deleteSection(id) {
    if (!confirm('Are you sure you want to remove this section?')) return;
    const res = await EduSync.api(`/edu/api/sections/index.php?id=${id}`, 'DELETE');
    if (res.success) {
        EduSync.toast('Section removed.', 'success');
        loadSections();
    } else {
        EduSync.toast(res.message || 'Error deleting section', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadSections);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
