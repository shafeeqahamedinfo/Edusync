<?php
/**
 * EduSync Faculty: Continuous Internal Evaluation Marks Entry
 */
$pageTitle = 'Enter Continuous Internal Evaluation Marks';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
$subjects = $db->query("SELECT * FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
$sections = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Continuous Internal Evaluation (CIE) Entry</h2>
        <p class="text-muted mb-0">Record and compute test marks, assignment scores, and attendance weightage.</p>
    </div>
</div>

<!-- Selection Bar -->
<div class="card card-custom p-3 mb-4">
    <div class="row g-2 align-items-center">
        <div class="col-md-5">
            <label class="form-label small fw-bold text-muted mb-1">Course Subject</label>
            <select id="selSubject" class="form-select form-select-sm" onchange="fetchStudentMarks()">
                <?php foreach ($subjects as $s): ?>
                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['subject_code']) ?> - <?= htmlspecialchars($s['subject_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-5">
            <label class="form-label small fw-bold text-muted mb-1">Target Section</label>
            <select id="selSection" class="form-select form-select-sm" onchange="fetchStudentMarks()">
                <?php foreach ($sections as $sec): ?>
                    <option value="<?= $sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex align-items-end">
            <button class="btn btn-primary btn-sm w-100" onclick="fetchStudentMarks()">
                <i class="bi bi-arrow-clockwise me-1"></i>Load Class
            </button>
        </div>
    </div>
</div>

<!-- Evaluation Table -->
<div class="card card-custom overflow-hidden mb-4">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Student Name & Reg No</th>
                    <th>IT 1 (25)</th>
                    <th>IT 2 (25)</th>
                    <th>Assignment (10)</th>
                    <th>Attendance (10)</th>
                    <th>Model Exam (25)</th>
                    <th>Other (5)</th>
                    <th>Computed Total (100)</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody id="studentMarksBody">
                <tr><td colspan="9" class="text-center py-4 text-muted">Select subject and section to load students</td></tr>
            </tbody>
        </table>
    </div>
</div>

<script>
async function fetchStudentMarks() {
    const subjId = document.getElementById('selSubject').value;
    const secId  = document.getElementById('selSection').value;
    if (!subjId || !secId) return;

    const res = await EduSync.api(`/edu/api/marks/get.php?subject_id=${subjId}&section_id=${secId}`);
    const tbody = document.getElementById('studentMarksBody');
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            tbody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-muted">No students enrolled in this section</td></tr>`;
            return;
        }

        tbody.innerHTML = res.data.map(s => `
            <tr id="row_${s.student_id}">
                <td>
                    <div class="fw-semibold text-dark">${s.student_name}</div>
                    <small class="font-mono text-muted">${s.register_number}</small>
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="it1_${s.student_id}" value="${s.internal_test_1 || 0}" oninput="calcTotal(${s.student_id})">
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="it2_${s.student_id}" value="${s.internal_test_2 || 0}" oninput="calcTotal(${s.student_id})">
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="asg_${s.student_id}" value="${s.assignment_marks || 0}" oninput="calcTotal(${s.student_id})">
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="att_${s.student_id}" value="${s.attendance_marks || 0}" oninput="calcTotal(${s.student_id})">
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="model_${s.student_id}" value="${s.model_exam || 0}" oninput="calcTotal(${s.student_id})">
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="oth_${s.student_id}" value="${s.other_marks || 0}" oninput="calcTotal(${s.student_id})">
                </td>
                <td style="width:110px;">
                    <span class="badge bg-primary fs-6 font-mono" id="total_${s.student_id}">${s.total_marks || '0.00'}</span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary py-1 px-2" onclick="saveStudentMark(${s.student_id})">
                        <i class="bi bi-save me-1"></i>Save
                    </button>
                </td>
            </tr>
        `).join('');
    }
}

function calcTotal(studId) {
    const it1 = parseFloat(document.getElementById(`it1_${studId}`).value) || 0;
    const it2 = parseFloat(document.getElementById(`it2_${studId}`).value) || 0;
    const asg = parseFloat(document.getElementById(`asg_${studId}`).value) || 0;
    const att = parseFloat(document.getElementById(`att_${studId}`).value) || 0;
    const model = parseFloat(document.getElementById(`model_${studId}`).value) || 0;
    const oth = parseFloat(document.getElementById(`oth_${studId}`).value) || 0;

    // Automatic calculation formula
    const total = Math.round(((it1 * 0.25) + (it2 * 0.25) + asg + att + (model * 0.35) + oth) * 100) / 100;
    document.getElementById(`total_${studId}`).textContent = total.toFixed(2);
}

async function saveStudentMark(studId) {
    const subjId = document.getElementById('selSubject').value;
    const it1 = document.getElementById(`it1_${studId}`).value;
    const it2 = document.getElementById(`it2_${studId}`).value;
    const asg = document.getElementById(`asg_${studId}`).value;
    const att = document.getElementById(`att_${studId}`).value;
    const model = document.getElementById(`model_${studId}`).value;
    const oth = document.getElementById(`oth_${studId}`).value;

    const res = await EduSync.api('/edu/api/marks/save.php', 'POST', {
        student_id: studId,
        subject_id: subjId,
        internal_test_1: it1,
        internal_test_2: it2,
        assignment_marks: asg,
        attendance_marks: att,
        model_exam: model,
        other_marks: oth
    });

    if (res.success) {
        EduSync.toast('Marks recorded successfully.', 'success');
        if (res.data && res.data.total_marks !== undefined) {
            document.getElementById(`total_${studId}`).textContent = res.data.total_marks;
        }
    } else {
        EduSync.toast(res.message || 'Error saving marks', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', fetchStudentMarks);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
