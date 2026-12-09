<?php
/**
 * EduSync Admin: Study Materials Catalog
 */
$pageTitle = 'Institutional Study Materials & Notes';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Study Materials Repository</h2>
        <p class="text-muted mb-0">Central repository of lecture notes, syllabus modules, and course handouts.</p>
    </div>
</div>

<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Title & Document</th>
                    <th>Subject</th>
                    <th>Unit</th>
                    <th>Department</th>
                    <th>Faculty</th>
                    <th>Format</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="materialsTableBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading study materials...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
async function loadMaterials() {
    const res = await EduSync.api('/edu/api/materials/list.php');
    const tbody = document.getElementById('materialsTableBody');
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No study materials uploaded yet</td></tr>`;
            return;
        }
        tbody.innerHTML = res.data.map(m => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>${m.title}</div>
                    <small class="text-muted">${m.description || ''}</small>
                </td>
                <td><span class="badge bg-light text-dark border">${m.subject_name}</span></td>
                <td><span class="badge bg-primary-subtle text-primary">Unit ${m.unit_number}</span></td>
                <td><small class="text-muted">${m.department_name}</small></td>
                <td><small class="text-dark">${m.faculty_name}</small></td>
                <td><span class="badge bg-secondary-subtle text-secondary text-uppercase">${m.file_type}</span></td>
                <td class="text-end">
                    <a href="/edu/${m.file_path}" target="_blank" class="btn btn-sm btn-outline-primary py-1 px-2" download>
                        <i class="bi bi-download me-1"></i>Download
                    </a>
                </td>
            </tr>
        `).join('');
    }
}
document.addEventListener('DOMContentLoaded', loadMaterials);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
