<?php
/**
 * EduSync Student Internal Assessment Marks
 * Continuous Internal Evaluation (CIE) Scorecard
 */
$pageTitle = 'My Internal Assessment Marks';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$db = getDBConnection();

// Fetch Student & Semester Info
$studStmt = $db->prepare("SELECT s.*, d.name as department_name, d.code as department_code, sec.name as section_name, sem.semester_name, sem.semester_number, ay.year_name 
                          FROM students s
                          LEFT JOIN departments d ON s.department_id = d.id
                          LEFT JOIN sections sec ON s.section_id = sec.id
                          LEFT JOIN semesters sem ON s.semester_id = sem.id
                          LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
                          WHERE s.id = ?");
$studStmt->execute([$studentId]);
$student = $studStmt->fetch();

// Fetch Subjects & Internal Marks
$stmt = $db->prepare("SELECT sub.id as subject_id, sub.subject_code, sub.subject_name, sub.credits,
                             m.internal_test_1, m.internal_test_2, m.assignment_marks,
                             m.attendance_marks, m.model_exam, m.other_marks, m.total_marks
                      FROM subjects sub
                      JOIN students stud ON stud.id = ?
                      LEFT JOIN internal_marks m ON sub.id = m.subject_id AND m.student_id = stud.id
                      WHERE sub.department_id = stud.department_id AND sub.semester_id = stud.semester_id
                      ORDER BY sub.subject_code ASC");
$stmt->execute([$studentId]);
$subjectMarks = $stmt->fetchAll();

// Aggregates
$totalCredits = 0;
$totalScored = 0;
$totalPossible = 0;
foreach ($subjectMarks as $m) {
    $totalCredits += (int)$m['credits'];
    if ($m['total_marks'] !== null) {
        $totalScored += (float)$m['total_marks'];
        $totalPossible += 100;
    }
}
$avgScore = ($totalPossible > 0) ? round(($totalScored / $totalPossible) * 100, 1) : 0;
?>

<!-- Header Card -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">Continuous Internal Evaluation (CIE)</h3>
            <p class="text-muted small mb-0">
                Official internal assessment breakdown for <span class="badge bg-light text-dark border"><?= htmlspecialchars($student['department_code'] ?? '') ?> &bull; Semester <?= htmlspecialchars($student['semester_number'] ?? '') ?></span>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print();">
                <i class="bi bi-printer me-1"></i>Print Grade Sheet
            </button>
            <a href="<?= APP_BASE_PATH ?>/student/performance.php" class="btn btn-primary btn-sm">
                <i class="bi bi-graph-up me-1"></i>Academic Analytics
            </a>
        </div>
    </div>
</div>

<!-- Score Overview Banner -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card card-custom p-3 text-center h-100">
            <span class="text-muted small text-uppercase fw-bold mb-1">Overall CIE Average</span>
            <div class="display-6 fw-bold text-primary mb-1"><?= $avgScore ?>%</div>
            <span class="badge bg-primary-subtle text-primary mx-auto">
                <?= $avgScore >= 80 ? 'Distinction' : ($avgScore >= 60 ? 'First Class' : ($avgScore >= 50 ? 'Second Class' : 'Pass')) ?>
            </span>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card card-custom p-3 text-center h-100">
            <span class="text-muted small text-uppercase fw-bold mb-1">Total Enrolled Credits</span>
            <div class="display-6 fw-bold text-dark mb-1 font-mono"><?= $totalCredits ?></div>
            <small class="text-muted">Semester Credits</small>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card card-custom p-3 text-center h-100">
            <span class="text-muted small text-uppercase fw-bold mb-1">Courses Evaluated</span>
            <div class="display-6 fw-bold text-success mb-1 font-mono"><?= count($subjectMarks) ?></div>
            <small class="text-muted">Assessment Complete</small>
        </div>
    </div>
</div>

<!-- Marks Breakdown Table -->
<div class="card card-custom p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0"><i class="bi bi-table text-primary me-2"></i>Subject-Wise Marks Component Breakdown</h5>
        <span class="badge bg-light text-dark border">Scale: Out of 100</span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>Course Code & Name</th>
                    <th class="text-center">Credits</th>
                    <th class="text-center">Test 1<br><small class="text-muted fw-normal">/25</small></th>
                    <th class="text-center">Test 2<br><small class="text-muted fw-normal">/25</small></th>
                    <th class="text-center">Assignment<br><small class="text-muted fw-normal">/10</small></th>
                    <th class="text-center">Attendance<br><small class="text-muted fw-normal">/5</small></th>
                    <th class="text-center">Model Exam<br><small class="text-muted fw-normal">/35</small></th>
                    <th class="text-center">Total<br><small class="text-muted fw-normal">/100</small></th>
                    <th class="text-center">Grade</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjectMarks)): ?>
                    <tr><td colspan="9" class="text-center py-4 text-muted">No marks published for this semester yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($subjectMarks as $m): 
                        $total = $m['total_marks'];
                        $grade = '-';
                        $gradeClass = 'bg-secondary';
                        if ($total !== null) {
                            $t = (float)$total;
                            if ($t >= 90) { $grade = 'O (Outstanding)'; $gradeClass = 'bg-success'; }
                            elseif ($t >= 80) { $grade = 'A+ (Excellent)'; $gradeClass = 'bg-primary'; }
                            elseif ($t >= 70) { $grade = 'A (Very Good)'; $gradeClass = 'bg-info text-dark'; }
                            elseif ($t >= 60) { $grade = 'B+ (Good)'; $gradeClass = 'bg-warning text-dark'; }
                            elseif ($t >= 50) { $grade = 'B (Above Avg)'; $gradeClass = 'bg-secondary'; }
                            else { $grade = 'RA (Re-appear)'; $gradeClass = 'bg-danger'; }
                        }
                    ?>
                        <tr>
                            <td>
                                <strong class="text-dark d-block"><?= htmlspecialchars($m['subject_name']) ?></strong>
                                <small class="text-muted font-mono"><?= htmlspecialchars($m['subject_code']) ?></small>
                            </td>
                            <td class="text-center font-mono"><?= $m['credits'] ?></td>
                            <td class="text-center font-mono"><?= $m['internal_test_1'] ?? '-' ?></td>
                            <td class="text-center font-mono"><?= $m['internal_test_2'] ?? '-' ?></td>
                            <td class="text-center font-mono"><?= $m['assignment_marks'] ?? '-' ?></td>
                            <td class="text-center font-mono"><?= $m['attendance_marks'] ?? '-' ?></td>
                            <td class="text-center font-mono"><?= $m['model_exam'] ?? '-' ?></td>
                            <td class="text-center font-mono fw-bold text-primary">
                                <?= $total !== null ? $total : '<span class="text-muted fw-normal">Pending</span>' ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $gradeClass ?> small"><?= $grade ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Grading Criteria Reference Card -->
<div class="card card-custom p-4">
    <h6 class="fw-bold text-dark mb-3"><i class="bi bi-info-circle-fill text-primary me-2"></i>Institutional Grading Guidelines</h6>
    <div class="row g-3 small text-muted">
        <div class="col-md-4">
            <strong>Internal Weightage Distribution:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <li>Internal Tests (T1 + T2): 50 Marks</li>
                <li>Assignments / Mini-Projects: 10 Marks</li>
            </ul>
        </div>
        <div class="col-md-4">
            <strong>Evaluated Components:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <li>Class Attendance & Punctuality: 5 Marks</li>
                <li>Model Semester Examination: 35 Marks</li>
            </ul>
        </div>
        <div class="col-md-4">
            <strong>Passing Eligibility:</strong>
            <p class="mb-0 mt-1">A minimum aggregate of 50% in Continuous Internal Evaluation (CIE) is required for end-semester exam registration.</p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
