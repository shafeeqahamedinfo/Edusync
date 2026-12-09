<?php
/**
 * EduSync Admin: Departments Management
 */
$pageTitle = 'Academic Departments';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Academic Departments</h2>
        <p class="text-muted mb-0">Institutes, engineering branches, and academic schools.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#deptModal" onclick="openDeptModal()">
        <i class="bi bi-plus-lg me-1"></i>Add Department
    </button>
</div>

<!-- Table Card -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Department Name</th>
                    <th>Head of Department (HOD)</th>
                    <th>Students</th>
                    <th>Faculty</th>
                    <th>Subjects</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="deptTableBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Loading departments...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Department Modal -->
<div class="modal fade" id="deptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="deptForm" onsubmit="saveDept(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="deptModalTitle">Add Department</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="dept_id" name="id" value="0">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Department Code *</label>
                        <input type="text" class="form-control" name="code" id="code" placeholder="e.g. CSE" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Department Name *</label>
                        <input type="text" class="form-control" name="name" id="name" placeholder="e.g. Computer Science and Engineering" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Head of Department (HOD)</label>
                        <input type="text" class="form-control" name="hod_name" id="hod_name" placeholder="e.g. Dr. Margaret Hamilton">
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
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let deptData = [];

async function loadDepts() {
    const res = await EduSync.api('/edu/api/departments/list.php');
    if (res.success && Array.isArray(res.data)) {
        deptData = res.data;
        renderDeptTable();
    }
}

function renderDeptTable() {
    const tbody = document.getElementById('deptTableBody');
    if (!deptData.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No departments created yet</td></tr>`;
        return;
    }
    tbody.innerHTML = deptData.map(d => `
        <tr>
            <td class="font-mono fw-bold text-dark">${d.code}</td>
            <td class="fw-semibold text-dark">${d.name}</td>
            <td><small class="text-dark">${d.hod_name || '—'}</small></td>
            <td><span class="badge bg-light text-dark border">${d.student_count || 0}</span></td>
            <td><span class="badge bg-light text-dark border">${d.faculty_count || 0}</span></td>
            <td><span class="badge bg-light text-dark border">${d.subject_count || 0}</span></td>
            <td><span class="badge badge-custom ${d.status === 'active' ? 'badge-success' : 'badge-danger'}">${d.status}</span></td>
            <td class="text-end">
                <button class="btn btn-sm btn-light border p-1 px-2" onclick="editDept(${d.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-light border p-1 px-2 text-danger" onclick="deleteDept(${d.id})" title="Delete"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function openDeptModal() {
    document.getElementById('deptModalTitle').textContent = 'Add Department';
    document.getElementById('dept_id').value = '0';
    document.getElementById('deptForm').reset();
}

function editDept(id) {
    const d = deptData.find(item => item.id == id);
    if (!d) return;
    document.getElementById('deptModalTitle').textContent = 'Edit Department';
    document.getElementById('dept_id').value = d.id;
    document.getElementById('code').value = d.code;
    document.getElementById('name').value = d.name;
    document.getElementById('hod_name').value = d.hod_name || '';
    document.getElementById('status').value = d.status;
    new bootstrap.Modal(document.getElementById('deptModal')).show();
}

async function saveDept(e) {
    e.preventDefault();
    const form = document.getElementById('deptForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/departments/save.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('deptModal')).hide();
        loadDepts();
    } else {
        EduSync.toast(res.message || 'Error saving department', 'danger');
    }
}

async function deleteDept(id) {
    if (!confirm('Are you sure you want to remove this department? Associated records will be affected.')) return;
    const res = await EduSync.api(`/edu/api/departments/index.php?id=${id}`, 'DELETE');
    if (res.success) {
        EduSync.toast('Department removed.', 'success');
        loadDepts();
    } else {
        EduSync.toast(res.message || 'Error deleting department', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadDepts);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
