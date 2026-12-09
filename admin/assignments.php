<?php
/**
 * EduSync Admin: Assignments Directory
 */
$pageTitle = 'Institutional Assignments & Coursework';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Coursework & Assignments</h2>
        <p class="text-muted mb-0">Overview of student assignment deadlines and submission progress across courses.</p>
    </div>
</div>

<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Subject</th>
                    <th>Section</th>
                    <th>Faculty</th>
                    <th>Deadline</th>
                    <th>Max Marks</th>
                    <th>Submissions</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody id="assignmentsTableBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Loading assignments...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
async function loadAssignments() {
    const res = await EduSync.api('/edu/api/assignments/list.php');
    const tbody = document.getElementById('assignmentsTableBody');
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No assignments created yet</td></tr>`;
            return;
        }
        tbody.innerHTML = res.data.map(a => `
            <tr>
                <td class="fw-semibold text-dark">
                    <i class="bi bi-file-earmark-check text-primary me-2"></i>${a.title}
                </td>
                <td><span class="badge bg-light text-dark border">${a.subject_name}</span></td>
                <td><span class="badge bg-primary-subtle text-primary">${a.section_name}</span></td>
                <td><small class="text-dark">${a.faculty_name}</small></td>
                <td><small class="text-muted font-mono">${a.deadline}</small></td>
                <td><span class="badge bg-secondary-subtle text-secondary">${a.max_marks} pts</span></td>
                <td><span class="badge bg-info-subtle text-info fw-bold">${a.total_submissions || 0} submitted</span></td>
                <td><span class="badge badge-custom ${a.status === 'active' ? 'badge-success' : 'badge-warning'}">${a.status}</span></td>
            </tr>
        `).join('');
    }
}
document.addEventListener('DOMContentLoaded', loadAssignments);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
