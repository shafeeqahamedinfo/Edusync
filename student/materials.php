<?php
/**
 * EduSync Student Study Materials Catalog
 * Search, Filter by Subject/Unit, and Download Lecture Notes
 */
$pageTitle = 'Course Study Materials & Notes';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$deptId    = (int)($user['profile']['department_id'] ?? 0);
$semId     = (int)($user['profile']['semester_id'] ?? 0);
$db = getDBConnection();

// Fetch subjects for filter dropdown
$subStmt = $db->prepare("SELECT id, subject_name, subject_code FROM subjects WHERE department_id = ? ORDER BY subject_name ASC");
$subStmt->execute([$deptId]);
$subjects = $subStmt->fetchAll();

// Get filters
$selectedSub  = (int)($_GET['subject_id'] ?? 0);
$selectedUnit = (int)($_GET['unit'] ?? 0);
$searchQuery  = trim($_GET['q'] ?? '');

$sql = "SELECT sm.*, sub.subject_name, sub.subject_code, fac.name as faculty_name 
        FROM study_materials sm
        JOIN subjects sub ON sm.subject_id = sub.id
        JOIN faculty fac ON sm.faculty_id = fac.id
        WHERE sub.department_id = ?";
$params = [$deptId];

if ($selectedSub > 0) {
    $sql .= " AND sm.subject_id = ?";
    $params[] = $selectedSub;
}
if ($selectedUnit > 0) {
    $sql .= " AND sm.unit_number = ?";
    $params[] = $selectedUnit;
}
if (!empty($searchQuery)) {
    $sql .= " AND (sm.title LIKE ? OR sm.description LIKE ?)";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
}

$sql .= " ORDER BY sm.uploaded_at DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$materials = $stmt->fetchAll();
?>

<!-- Header -->
<div class="card card-custom p-4 mb-4 border-0 shadow-sm">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">Study Materials Repository</h3>
            <p class="text-muted small mb-0">Access official lecture notes, reference PDFs, slides, and syllabus handouts.</p>
        </div>
        <span class="badge badge-custom badge-primary py-2 px-3">
            <?= count($materials) ?> Materials Available
        </span>
    </div>
</div>

<!-- Search & Filter Controls -->
<div class="card card-custom p-4 mb-4">
    <form method="GET" class="row g-3">
        <div class="col-12 col-md-4">
            <label class="form-label text-muted small fw-bold">Search Keywords</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="q" class="form-control border-start-0" placeholder="Title, keywords, topics..." value="<?= htmlspecialchars($searchQuery) ?>">
            </div>
        </div>

        <div class="col-12 col-md-4">
            <label class="form-label text-muted small fw-bold">Filter by Subject</label>
            <select name="subject_id" class="form-select">
                <option value="">-- All Enrolled Subjects --</option>
                <?php foreach ($subjects as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $selectedSub === (int)$s['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['subject_name']) ?> (<?= htmlspecialchars($s['subject_code']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12 col-md-2">
            <label class="form-label text-muted small fw-bold">Unit / Module</label>
            <select name="unit" class="form-select">
                <option value="">-- All Units --</option>
                <?php for ($u = 1; $u <= 5; $u++): ?>
                    <option value="<?= $u ?>" <?= $selectedUnit === $u ? 'selected' : '' ?>>Unit <?= $u ?></option>
                <?php endfor; ?>
            </select>
        </div>

        <div class="col-12 col-md-2 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-primary w-100 fw-semibold">
                <i class="bi bi-funnel me-1"></i>Filter
            </button>
            <?php if ($selectedSub || $selectedUnit || $searchQuery): ?>
                <a href="<?= APP_BASE_PATH ?>/student/materials.php" class="btn btn-outline-secondary" title="Reset Filters">
                    <i class="bi bi-x-lg"></i>
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Study Materials Cards Grid -->
<div class="row g-4">
    <?php if (empty($materials)): ?>
        <div class="col-12">
            <div class="card card-custom p-5 text-center text-muted">
                <i class="bi bi-folder-x fs-1 text-secondary mb-2"></i>
                <h5>No study materials found</h5>
                <p class="small">No lecture handouts match your active filters or have been published yet.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($materials as $m): 
            $ext = strtolower(pathinfo($m['file_path'], PATHINFO_EXTENSION));
            $icon = 'bi-file-earmark-text';
            $badgeColor = 'bg-secondary';
            if (in_array($ext, ['pdf'])) {
                $icon = 'bi-file-earmark-pdf-fill';
                $badgeColor = 'bg-danger';
            } elseif (in_array($ext, ['ppt', 'pptx'])) {
                $icon = 'bi-file-earmark-slides-fill';
                $badgeColor = 'bg-warning text-dark';
            } elseif (in_array($ext, ['zip', 'rar', '7z'])) {
                $icon = 'bi-file-earmark-zip-fill';
                $badgeColor = 'bg-primary';
            } elseif (in_array($ext, ['doc', 'docx'])) {
                $icon = 'bi-file-earmark-word-fill';
                $badgeColor = 'bg-info text-dark';
            }
        ?>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="card card-custom h-100 p-4 hover-lift d-flex flex-column">
                    <div class="d-flex align-items-start justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi <?= $icon ?> fs-2 <?= $ext === 'pdf' ? 'text-danger' : 'text-primary' ?>"></i>
                            <div>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($m['subject_code']) ?></span>
                                <?php if ($m['unit_number']): ?>
                                    <span class="badge bg-primary-subtle text-primary ms-1">Unit <?= $m['unit_number'] ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="badge <?= $badgeColor ?> text-uppercase"><?= $ext ?: 'FILE' ?></span>
                    </div>

                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($m['title']) ?></h5>
                    <div class="text-muted small mb-2"><?= htmlspecialchars($m['subject_name']) ?></div>

                    <?php if (!empty($m['description'])): ?>
                        <p class="text-secondary small mb-3 flex-grow-1">
                            <?= htmlspecialchars(mb_strimwidth($m['description'], 0, 120, '...')) ?>
                        </p>
                    <?php endif; ?>

                    <div class="mt-auto pt-3 border-top small text-muted">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span><i class="bi bi-person me-1"></i><?= htmlspecialchars($m['faculty_name']) ?></span>
                            <span><i class="bi bi-calendar3 me-1"></i><?= date('M d, Y', strtotime($m['uploaded_at'])) ?></span>
                        </div>

                        <a href="/<?= htmlspecialchars($m['file_path']) ?>" download class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                            <i class="bi bi-download me-1"></i>Download Handout
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
