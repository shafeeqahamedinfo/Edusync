<?php
/**
 * EduSync Student Assignments
 * View Deadlines, Download Problem Sets, Submit Solutions, View Grades
 */
$pageTitle = 'Coursework & Assignments';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$sectionId = (int)($user['profile']['section_id'] ?? 0);
$db = getDBConnection();

// Fetch all assignments targeted to this student's section or department
$stmt = $db->prepare("SELECT a.*, sub.subject_name, sub.subject_code, fac.name as faculty_name,
                             subm.id as submission_id, subm.submission_text, subm.file_path as submitted_file,
                             subm.submitted_at, subm.marks_obtained, subm.feedback as faculty_feedback
                      FROM assignments a
                      JOIN subjects sub ON a.subject_id = sub.id
                      JOIN faculty fac ON a.faculty_id = fac.id
                      LEFT JOIN assignment_submissions subm ON a.id = subm.assignment_id AND subm.student_id = ?
                      WHERE a.section_id = ?
                      ORDER BY a.deadline ASC");
$stmt->execute([$studentId, $sectionId]);
$assignments = $stmt->fetchAll();

$now = time();
?>

<!-- Header -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">Assignments & Coursework</h3>
            <p class="text-muted small mb-0">Track upcoming problem sets, submit deliverables, and view graded evaluations.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge badge-custom badge-primary py-2 px-3">
                <?= count($assignments) ?> Total Assignments
            </span>
        </div>
    </div>
</div>

<!-- Assignments Grid -->
<div class="row g-4">
    <?php if (empty($assignments)): ?>
        <div class="col-12">
            <div class="card card-custom p-5 text-center text-muted">
                <i class="bi bi-journal-text fs-1 text-secondary mb-2"></i>
                <h5>No assignments assigned yet</h5>
                <p class="small">Your course instructors haven't posted any homework or project deliverables yet.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($assignments as $a): 
            $deadlineTime = strtotime($a['deadline']);
            $isPastDeadline = $deadlineTime < $now;
            $hasSubmitted = !empty($a['submission_id']);
            $isGraded = !empty($a['marks_obtained']);
        ?>
            <div class="col-12 col-lg-6">
                <div class="card card-custom h-100 p-4 border <?= $hasSubmitted ? ($isGraded ? 'border-success' : 'border-primary') : ($isPastDeadline ? 'border-danger' : '') ?>">
                    
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <span class="badge bg-light text-dark border mb-1"><?= htmlspecialchars($a['subject_code']) ?></span>
                            <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($a['title']) ?></h5>
                            <small class="text-muted"><?= htmlspecialchars($a['subject_name']) ?> &bull; <?= htmlspecialchars($a['faculty_name']) ?></small>
                        </div>
                        
                        <div>
                            <?php if ($isGraded): ?>
                                <span class="badge bg-success-subtle text-success py-2 px-3 fw-bold">
                                    <i class="bi bi-star-fill me-1"></i>Score: <?= $a['marks_obtained'] ?> / <?= $a['max_marks'] ?>
                                </span>
                            <?php elseif ($hasSubmitted): ?>
                                <span class="badge bg-primary-subtle text-primary py-2 px-3">
                                    <i class="bi bi-check2-circle me-1"></i>Submitted
                                </span>
                            <?php elseif ($isPastDeadline): ?>
                                <span class="badge bg-danger-subtle text-danger py-2 px-3">
                                    <i class="bi bi-clock-history me-1"></i>Deadline Passed
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning py-2 px-3">
                                    <i class="bi bi-hourglass-split me-1"></i>Pending
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="text-secondary small mb-3">
                        <?= nl2br(htmlspecialchars($a['description'])) ?>
                    </p>

                    <!-- Deadline & Max Marks bar -->
                    <div class="bg-light p-3 rounded small mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Deadline:</span>
                            <strong class="font-mono <?= $isPastDeadline ? 'text-danger' : 'text-dark' ?>">
                                <i class="bi bi-calendar-event me-1"></i><?= date('M d, Y h:i A', $deadlineTime) ?>
                            </strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">Maximum Marks:</span>
                            <span class="fw-bold font-mono text-primary"><?= $a['max_marks'] ?> pts</span>
                        </div>
                    </div>

                    <!-- Faculty Attachment (if any) -->
                    <?php if (!empty($a['file_path'])): ?>
                        <div class="mb-3">
                            <a href="/edu/<?= htmlspecialchars($a['file_path']) ?>" download class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-paperclip me-1"></i>Download Assignment Brief
                            </a>
                        </div>
                    <?php endif; ?>

                    <!-- Evaluation Feedback (if graded) -->
                    <?php if ($isGraded && !empty($a['faculty_feedback'])): ?>
                        <div class="alert alert-success p-3 small mb-3 border-0">
                            <strong><i class="bi bi-chat-quote-fill me-1"></i>Faculty Feedback:</strong>
                            <div class="mt-1"><?= htmlspecialchars($a['faculty_feedback']) ?></div>
                        </div>
                    <?php endif; ?>

                    <!-- Student Submission Info / Action -->
                    <div class="mt-auto pt-3 border-top">
                        <?php if ($hasSubmitted): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <small class="text-muted">
                                    Submitted on <?= date('M d, Y h:i A', strtotime($a['submitted_at'])) ?>
                                </small>
                                <?php if (!empty($a['submitted_file'])): ?>
                                    <a href="/edu/<?= htmlspecialchars($a['submitted_file']) ?>" target="_blank" class="btn btn-link btn-sm p-0">
                                        <i class="bi bi-file-earmark-check me-1"></i>View Uploaded File
                                    </a>
                                <?php endif; ?>
                            </div>

                            <button type="button" class="btn btn-outline-primary btn-sm w-100" 
                                    data-bs-toggle="modal" data-bs-target="#submitModal_<?= $a['id'] ?>">
                                <i class="bi bi-arrow-repeat me-1"></i>Resubmit Assignment
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn btn-primary btn-sm w-100 fw-semibold" 
                                    data-bs-toggle="modal" data-bs-target="#submitModal_<?= $a['id'] ?>">
                                <i class="bi bi-cloud-arrow-up-fill me-1"></i>Upload Submission
                            </button>
                        <?php endif; ?>
                    </div>

                </div>
            </div>

            <!-- Modal for Uploading Submission -->
            <div class="modal fade" id="submitModal_<?= $a['id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title fw-bold"><i class="bi bi-upload me-2"></i>Submit Assignment</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <form onsubmit="event.preventDefault(); submitAssignmentForm(this, <?= $a['id'] ?>);">
                            <div class="modal-body p-4">
                                <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($a['title']) ?></h6>
                                <p class="text-muted small mb-3">Course: <?= htmlspecialchars($a['subject_name']) ?></p>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold text-dark">Submission Notes / Summary</label>
                                    <textarea name="submission_text" class="form-control" rows="3" placeholder="Explain your approach, github repo link, or solution summary..."><?= htmlspecialchars($a['submission_text'] ?? '') ?></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold text-dark">Solution Document / Code Archive</label>
                                    <input type="file" name="submission_file" class="form-control" accept=".pdf,.doc,.docx,.zip,.txt,.py,.java,.cpp">
                                    <small class="text-muted">Accepted formats: PDF, DOCX, ZIP archive (Max 25MB).</small>
                                </div>
                            </div>
                            <div class="modal-footer bg-light">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary px-4 fw-semibold submit-btn">
                                    <i class="bi bi-send-check me-1"></i>Confirm & Submit
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
async function submitAssignmentForm(formEl, assignmentId) {
    const btn = formEl.querySelector('.submit-btn');
    const formData = new FormData(formEl);
    formData.append('assignment_id', assignmentId);

    try {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Uploading...';

        const res = await fetch('/edu/api/assignments/submit.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            EduSync.toast('Assignment submitted successfully!', 'success');
            setTimeout(() => location.reload(), 600);
        } else {
            EduSync.toast(data.message || 'Submission failed', 'danger');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send-check me-1"></i>Confirm & Submit';
        }
    } catch (err) {
        EduSync.toast('Error: ' + err.message, 'danger');
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-send-check me-1"></i>Confirm & Submit';
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
