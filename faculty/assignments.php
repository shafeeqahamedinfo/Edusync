<?php
/**
 * EduSync Faculty: Assignments & Grading Management
 */
$pageTitle = 'Assignments & Submissions Grading';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
$subjects = $db->query("SELECT * FROM subjects WHERE status='active' ORDER BY subject_name")->fetchAll();
$sections = $db->query("SELECT * FROM sections ORDER BY name")->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Assignments & Grading Desk</h2>
        <p class="text-muted mb-0">Publish assignments, evaluate student submissions, and release grades.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createAssignmentModal">
        <i class="bi bi-file-earmark-plus me-1"></i>Create New Assignment
    </button>
</div>

<!-- Assignments List Card -->
<div class="card card-custom overflow-hidden mb-4">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Assignment Title</th>
                    <th>Subject</th>
                    <th>Section</th>
                    <th>Deadline</th>
                    <th>Max Marks</th>
                    <th>Submissions</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="facAssignmentsBody">
                <tr><td colspan="7" class="text-center py-4 text-muted">Loading assignments...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Create Assignment -->
<div class="modal fade" id="createAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="createAsgForm" onsubmit="createAssignment(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Create New Coursework Assignment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Assignment Title *</label>
                            <input type="text" class="form-control" name="title" placeholder="e.g. Implement Responsive Dashboard in Bootstrap 5" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Maximum Marks *</label>
                            <input type="number" class="form-control" name="max_marks" value="100" min="1" max="100" required>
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
                            <label class="form-label small fw-bold">Target Section *</label>
                            <select class="form-select" name="section_id" required>
                                <?php foreach ($sections as $sec): ?>
                                    <option value="<?= $sec['id'] ?>"><?= htmlspecialchars($sec['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Submission Deadline *</label>
                            <input type="datetime-local" class="form-control" name="deadline" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Assignment Handout / Brief (Optional)</label>
                            <input type="file" class="form-control" name="attachment">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold">Instructions & Description</label>
                            <textarea class="form-control" name="description" rows="4" placeholder="Detailed rubric, submission format, and expectations..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i>Publish Assignment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Submissions Review & Grading -->
<div class="modal fade" id="submissionsModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="submissionsModalTitle">Student Submissions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table-custom mb-0">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Submission Notes</th>
                                <th>Attachment</th>
                                <th>Submitted At</th>
                                <th>Marks Obtained</th>
                                <th>Grading Feedback</th>
                                <th class="text-end">Save Grade</th>
                            </tr>
                        </thead>
                        <tbody id="submissionsTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let assignments = [];

async function loadAssignments() {
    const res = await EduSync.api('/edu/api/assignments/list.php');
    const tbody = document.getElementById('facAssignmentsBody');
    if (res.success && Array.isArray(res.data)) {
        assignments = res.data;
        if (!assignments.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No assignments posted yet</td></tr>`;
            return;
        }
        tbody.innerHTML = assignments.map(a => `
            <tr>
                <td class="fw-semibold text-dark">
                    <i class="bi bi-file-earmark-check text-primary me-2"></i>${a.title}
                </td>
                <td><span class="badge bg-light text-dark border">${a.subject_name}</span></td>
                <td><span class="badge bg-primary-subtle text-primary">${a.section_name}</span></td>
                <td><small class="text-muted font-mono">${a.deadline}</small></td>
                <td><span class="badge bg-secondary-subtle text-secondary">${a.max_marks} pts</span></td>
                <td>
                    <span class="badge bg-info-subtle text-info fw-bold">
                        ${a.total_submissions || 0} submissions (${a.graded_count || 0} graded)
                    </span>
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary py-1 px-3" onclick="openSubmissionsModal(${a.id}, '${a.title.replace(/'/g, "\\'")}', ${a.max_marks})">
                        <i class="bi bi-eye me-1"></i>Review & Grade
                    </button>
                </td>
            </tr>
        `).join('');
    }
}

async function createAssignment(e) {
    e.preventDefault();
    const form = document.getElementById('createAsgForm');
    const formData = new FormData(form);
    const res = await EduSync.api('/edu/api/assignments/create.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('createAssignmentModal')).hide();
        form.reset();
        loadAssignments();
    } else {
        EduSync.toast(res.message || 'Error creating assignment', 'danger');
    }
}

async function openSubmissionsModal(asgId, title, maxMarks) {
    document.getElementById('submissionsModalTitle').textContent = `Submissions: ${title} (Max: ${maxMarks} pts)`;
    const tbody = document.getElementById('submissionsTableBody');
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">Loading submissions...</td></tr>`;
    new bootstrap.Modal(document.getElementById('submissionsModal')).show();

    const res = await EduSync.api(`/edu/api/assignments/submissions.php?assignment_id=${asgId}`);
    if (res.success && Array.isArray(res.data)) {
        if (!res.data.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">No students have submitted this assignment yet.</td></tr>`;
            return;
        }
        tbody.innerHTML = res.data.map(s => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark">${s.student_name}</div>
                    <small class="text-muted font-mono">${s.register_number}</small>
                </td>
                <td><small class="text-secondary">${s.submission_text || 'No text submitted'}</small></td>
                <td>
                    ${s.file_path ? `<a href="/edu/${s.file_path}" target="_blank" class="btn btn-xs btn-outline-secondary py-0 px-2" download><i class="bi bi-paperclip me-1"></i>File</a>` : '<span class="text-muted small">None</span>'}
                </td>
                <td><small class="text-muted">${s.submitted_at}</small></td>
                <td style="width:120px;">
                    <input type="number" step="0.5" class="form-control form-control-sm font-mono" id="marks_${s.id}" value="${s.marks_obtained !== null ? s.marks_obtained : ''}" max="${maxMarks}" placeholder="0 - ${maxMarks}">
                </td>
                <td>
                    <input type="text" class="form-control form-control-sm" id="feedback_${s.id}" value="${s.feedback || ''}" placeholder="Instructor remarks...">
                </td>
                <td class="text-end">
                    <button class="btn btn-sm btn-primary py-1 px-2" onclick="saveGrade(${s.id})">
                        <i class="bi bi-check2 me-1"></i>Save
                    </button>
                </td>
            </tr>
        `).join('');
    }
}

async function saveGrade(submissionId) {
    const marks = document.getElementById(`marks_${submissionId}`).value;
    const feedback = document.getElementById(`feedback_${submissionId}`).value;

    if (marks === '') {
        EduSync.toast('Please enter marks before saving.', 'warning');
        return;
    }

    const res = await EduSync.api('/edu/api/assignments/grade.php', 'POST', {
        submission_id: submissionId,
        marks_obtained: parseFloat(marks),
        feedback: feedback
    });

    if (res.success) {
        EduSync.toast('Grade & feedback saved!', 'success');
        loadAssignments();
    } else {
        EduSync.toast(res.message || 'Error saving grade', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadAssignments);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
