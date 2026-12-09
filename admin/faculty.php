<?php
/**
 * EduSync Admin: Faculty Directory
 */
$pageTitle = 'Faculty Directory & Subject Allocations';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$departments = $db->query("SELECT * FROM departments WHERE status='active' ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Faculty Directory</h2>
        <p class="text-muted mb-0">Instructors, course coordinators, and departmental staff.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#facultyModal" onclick="openFacultyModal()">
        <i class="bi bi-person-plus-fill me-1"></i>Add Faculty
    </button>
</div>

<!-- Table Card -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Emp ID</th>
                    <th>Faculty Name</th>
                    <th>Department</th>
                    <th>Designation</th>
                    <th>Assigned Subjects</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="facultyTableBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading faculty...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Faculty Modal -->
<div class="modal fade" id="facultyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="facultyForm" onsubmit="saveFaculty(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="facultyModalTitle">Add Faculty</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="faculty_id" name="id" value="0">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Employee ID *</label>
                            <input type="text" class="form-control" name="employee_id" id="employee_id" placeholder="e.g. EMP105" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Full Name *</label>
                            <input type="text" class="form-control" name="name" id="name" placeholder="e.g. Dr. Jane Smith" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email Address *</label>
                            <input type="email" class="form-control" name="email" id="email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Mobile</label>
                            <input type="text" class="form-control" name="mobile" id="mobile">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Department *</label>
                            <select class="form-select" name="department_id" id="department_id" required>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Designation</label>
                            <input type="text" class="form-control" name="designation" id="designation" value="Assistant Professor" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Password (Default: faculty123)</label>
                            <input type="password" class="form-control" name="password" id="password" placeholder="Leave empty to keep current">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Status</label>
                            <select class="form-select" name="status" id="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save Faculty</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let facultyData = [];

async function loadFaculty() {
    const res = await EduSync.api('/edu/api/faculty/list.php');
    if (res.success && Array.isArray(res.data)) {
        facultyData = res.data;
        renderFacultyTable();
    }
}

function renderFacultyTable() {
    const tbody = document.getElementById('facultyTableBody');
    if (!facultyData.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No faculty members found</td></tr>`;
        return;
    }
    tbody.innerHTML = facultyData.map(f => `
        <tr>
            <td class="font-mono fw-bold text-dark">${f.employee_id}</td>
            <td>
                <div class="fw-semibold text-dark">${f.name}</div>
                <small class="text-muted">${f.email}</small>
            </td>
            <td><span class="badge bg-light text-dark border">${f.department_code || f.department_name}</span></td>
            <td><small class="text-dark">${f.designation}</small></td>
            <td><small class="text-primary">${f.assigned_subjects || '<span class="text-muted">None assigned</span>'}</small></td>
            <td><span class="badge badge-custom ${f.status === 'active' ? 'badge-success' : 'badge-danger'}">${f.status}</span></td>
            <td class="text-end">
                <button class="btn btn-sm btn-light border p-1 px-2" onclick="editFaculty(${f.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-light border p-1 px-2 text-danger" onclick="deleteFaculty(${f.id})" title="Delete"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function openFacultyModal() {
    document.getElementById('facultyModalTitle').textContent = 'Add Faculty';
    document.getElementById('faculty_id').value = '0';
    document.getElementById('facultyForm').reset();
}

function editFaculty(id) {
    const f = facultyData.find(item => item.id == id);
    if (!f) return;
    document.getElementById('facultyModalTitle').textContent = 'Edit Faculty';
    document.getElementById('faculty_id').value = f.id;
    document.getElementById('employee_id').value = f.employee_id;
    document.getElementById('name').value = f.name;
    document.getElementById('email').value = f.email;
    document.getElementById('mobile').value = f.mobile || '';
    document.getElementById('department_id').value = f.department_id;
    document.getElementById('designation').value = f.designation;
    document.getElementById('status').value = f.status;
    new bootstrap.Modal(document.getElementById('facultyModal')).show();
}

async function saveFaculty(e) {
    e.preventDefault();
    const form = document.getElementById('facultyForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/faculty/save.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('facultyModal')).hide();
        loadFaculty();
    } else {
        EduSync.toast(res.message || 'Error saving faculty', 'danger');
    }
}

async function deleteFaculty(id) {
    if (!confirm('Are you sure you want to remove this faculty record?')) return;
    const res = await EduSync.api(`/edu/api/faculty/index.php?id=${id}`, 'DELETE');
    if (res.success) {
        EduSync.toast('Faculty removed.', 'success');
        loadFaculty();
    } else {
        EduSync.toast(res.message || 'Error deleting faculty', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadFaculty);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
