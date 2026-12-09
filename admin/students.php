<?php
/**
 * EduSync Admin: Students Management
 */
$pageTitle = 'Students Directory & Enrollment';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$departments = $db->query("SELECT * FROM departments WHERE status='active' ORDER BY name")->fetchAll();
$sections = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Student Enrollment</h2>
        <p class="text-muted mb-0">Manage registered students, department assignments, and enrollment credentials.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#studentModal" onclick="openStudentModal()">
        <i class="bi bi-person-plus-fill me-1"></i>Add Student
    </button>
</div>

<!-- Filter Bar -->
<div class="card card-custom p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-4">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                <input type="text" id="searchInput" class="form-control" placeholder="Search by name, register number, or email...">
            </div>
        </div>
        <div class="col-md-3">
            <select id="filterDept" class="form-select form-select-sm">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select id="filterSection" class="form-select form-select-sm">
                <option value="">All Sections</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-outline-secondary btn-sm w-100" onclick="loadStudents()">
                <i class="bi bi-funnel me-1"></i>Filter
            </button>
        </div>
    </div>
</div>

<!-- Table Card -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Reg No</th>
                    <th>Full Name</th>
                    <th>Department & Section</th>
                    <th>Semester</th>
                    <th>Contact</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="studentTableBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading students...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Student Modal -->
<div class="modal fade" id="studentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="studentForm" onsubmit="saveStudent(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalTitle">Add Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="student_id" name="id" value="0">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Register Number *</label>
                            <input type="text" class="form-control" name="register_number" id="register_number" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Full Name *</label>
                            <input type="text" class="form-control" name="name" id="name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email Address *</label>
                            <input type="email" class="form-control" name="email" id="email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Mobile</label>
                            <input type="text" class="form-control" name="mobile" id="mobile">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Department *</label>
                            <select class="form-select" name="department_id" id="department_id" required>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Section *</label>
                            <select class="form-select" name="section_id" id="section_id" required>
                                <?php foreach ($sections as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Semester *</label>
                            <select class="form-select" name="semester_id" id="semester_id">
                                <?php for ($i=1; $i<=8; $i++): ?>
                                    <option value="<?= $i ?>" <?= ($i==5)?'selected':'' ?>>Semester <?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Password (Default if new: student123)</label>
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
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let studentsData = [];

async function loadStudents() {
    const search = document.getElementById('searchInput').value;
    const deptId = document.getElementById('filterDept').value;
    const secId  = document.getElementById('filterSection').value;

    let url = `/edu/api/students/list.php?search=${encodeURIComponent(search)}&department_id=${deptId}&section_id=${secId}`;
    try {
        const res = await EduSync.api(url);
        if (res.success && Array.isArray(res.data)) {
            studentsData = res.data;
            renderTable();
        }
    } catch (e) {
        console.error(e);
    }
}

function renderTable() {
    const tbody = document.getElementById('studentTableBody');
    if (!studentsData.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No students matching criteria</td></tr>`;
        return;
    }
    tbody.innerHTML = studentsData.map(s => `
        <tr>
            <td class="font-mono fw-bold text-dark">${s.register_number}</td>
            <td>
                <div class="fw-semibold text-dark">${s.name}</div>
                <small class="text-muted">${s.email}</small>
            </td>
            <td>
                <span class="badge bg-light text-dark border">${s.department_code || s.department_name}</span>
                <span class="badge bg-primary-subtle text-primary ms-1">${s.section_name}</span>
            </td>
            <td><small class="text-muted">${s.semester_name || 'Sem ' + s.semester_id}</small></td>
            <td><small class="text-muted">${s.mobile || '—'}</small></td>
            <td><span class="badge badge-custom ${s.status === 'active' ? 'badge-success' : 'badge-danger'}">${s.status}</span></td>
            <td class="text-end">
                <button class="btn btn-sm btn-light border p-1 px-2" onclick="editStudent(${s.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-light border p-1 px-2 text-danger" onclick="deleteStudent(${s.id})" title="Delete"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function openStudentModal() {
    document.getElementById('modalTitle').textContent = 'Add Student';
    document.getElementById('student_id').value = '0';
    document.getElementById('studentForm').reset();
}

function editStudent(id) {
    const s = studentsData.find(item => item.id == id);
    if (!s) return;
    document.getElementById('modalTitle').textContent = 'Edit Student';
    document.getElementById('student_id').value = s.id;
    document.getElementById('register_number').value = s.register_number;
    document.getElementById('name').value = s.name;
    document.getElementById('email').value = s.email;
    document.getElementById('mobile').value = s.mobile || '';
    document.getElementById('department_id').value = s.department_id;
    document.getElementById('section_id').value = s.section_id;
    document.getElementById('semester_id').value = s.semester_id;
    document.getElementById('status').value = s.status;
    new bootstrap.Modal(document.getElementById('studentModal')).show();
}

async function saveStudent(e) {
    e.preventDefault();
    const form = document.getElementById('studentForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/students/save.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('studentModal')).hide();
        loadStudents();
    } else {
        EduSync.toast(res.message || 'Error saving student', 'danger');
    }
}

async function deleteStudent(id) {
    if (!confirm('Are you sure you want to delete this student record?')) return;
    const res = await EduSync.api(`/edu/api/students/index.php?id=${id}`, 'DELETE');
    if (res.success) {
        EduSync.toast('Student removed.', 'success');
        loadStudents();
    } else {
        EduSync.toast(res.message || 'Error deleting student', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadStudents);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
