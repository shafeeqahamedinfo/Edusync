<?php
/**
 * EduSync Admin: Internal Assessment Marks
 */
$pageTitle = 'Continuous Internal Evaluation & Marks';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');

$db = getDBConnection();
$subjects = $db->query("SELECT * FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
$sections = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Continuous Internal Evaluation</h2>
        <p class="text-muted mb-0">Review Internal Tests, Assignment performance, and cumulative marks.</p>
    </div>
    <a href="<?= APP_BASE_PATH ?>/api/reports/export-csv.php?type=marks" class="btn btn-outline-success btn-sm">
        <i class="bi bi-file-earmark-excel me-1"></i>Export Marks CSV
    </a>
</div>

<!-- Filters -->
<div class="card card-custom p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-5">
            <select id="selectSubject" class="form-select form-select-sm" onchange="loadMarks()">
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['subject_code']) ?> - <?= htmlspecialchars($sub['subject_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-5">
            <select id="selectSection" class="form-select form-select-sm" onchange="loadMarks()">
                <?php foreach ($sections as $sec): ?>
                    <option value="<?= $sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-primary btn-sm w-100" onclick="loadMarks()"><i class="bi bi-search me-1"></i>Fetch Marks</button>
        </div>
    </div>
</div>

<!-- Marks Table Card -->
<div class="card card-custom overflow-hidden">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Reg No</th>
                    <th>Student Name</th>
                    <th>Internal Test 1 (25%)</th>
                    <th>Internal Test 2 (25%)</th>
                    <th>Assignments</th>
                    <th>Attendance</th>
                    <th>Model Exam (35%)</th>
                    <th>Total Marks (100)</th>
                </tr>
            </thead>
            <tbody id="marksTableBody">
                <tr><td colspan="8" class="text-center py-4 text-muted">Select subject and section to load marks</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
async function loadMarks() {
    const subjectId = document.getElementById('selectSubject').value;
    const sectionId = document.getElementById('selectSection').value;
    if (!subjectId || !sectionId) return;

    const res = await EduSync.api(`/api/marks/get.php?subject_id=${subjectId}&section_id=${sectionId}`);
    const tbody = document.getElementById('marksTableBody');
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No students found in this section</td></tr>`;
            return;
        }
        tbody.innerHTML = res.data.map(m => `
            <tr>
                <td class="font-mono fw-bold text-dark">${m.register_number}</td>
                <td class="fw-semibold text-dark">${m.student_name}</td>
                <td class="font-mono">${m.internal_test_1 !== null ? m.internal_test_1 : '—'}</td>
                <td class="font-mono">${m.internal_test_2 !== null ? m.internal_test_2 : '—'}</td>
                <td class="font-mono">${m.assignment_marks !== null ? m.assignment_marks : '—'}</td>
                <td class="font-mono">${m.attendance_marks !== null ? m.attendance_marks : '—'}</td>
                <td class="font-mono">${m.model_exam !== null ? m.model_exam : '—'}</td>
                <td>
                    <span class="badge ${parseFloat(m.total_marks || 0) >= 50 ? 'bg-success' : 'bg-danger'} fs-6">
                        ${m.total_marks !== null ? m.total_marks : 'Not Entered'}
                    </span>
                </td>
            </tr>
        `).join('');
    }
}
document.addEventListener('DOMContentLoaded', loadMarks);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
