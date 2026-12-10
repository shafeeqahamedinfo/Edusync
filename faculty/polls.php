<?php
/**
 * EduSync Faculty: Live Polls Management & Analytics
 */
$pageTitle = 'Live Polls & Audience Response';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
// Fetch active & past polls for this faculty
$stmt = $db->prepare("SELECT p.*, pf.title as presentation_title, ps.session_code,
                             (SELECT SUM(po.votes_count) FROM poll_options po WHERE po.poll_id = p.id) as total_votes
                      FROM polls p
                      JOIN presentation_sessions ps ON p.session_id = ps.id
                      JOIN presentation_files pf ON ps.presentation_id = pf.id
                      WHERE p.faculty_id = ?
                      ORDER BY p.created_at DESC");
$stmt->execute([$facultyId]);
$polls = $stmt->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Live Classroom Polls</h2>
        <p class="text-muted mb-0">Audience response system, in-class comprehension questions, and live percentage tally.</p>
    </div>
    <a href="<?= APP_BASE_PATH ?>/faculty/start-classroom.php" class="btn btn-primary btn-sm">
        <i class="bi bi-broadcast me-1"></i>Open Classroom Console
    </a>
</div>

<div class="row g-4">
    <?php if (empty($polls)): ?>
        <div class="col-12">
            <div class="card card-custom p-5 text-center text-muted">
                <i class="bi bi-pie-chart fs-1 d-block mb-2 text-secondary opacity-50"></i>
                No polls created yet. You can launch polls during live lectures from the Classroom Console!
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($polls as $poll): ?>
            <?php
            // Fetch options
            $optStmt = $db->prepare("SELECT * FROM poll_options WHERE poll_id = ? ORDER BY option_order ASC");
            $optStmt->execute([$poll['id']]);
            $options = $optStmt->fetchAll();
            $tot = (int)($poll['total_votes'] ?? 0);
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="card card-custom p-4 h-100 <?= $poll['is_active'] ? 'border-primary' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge badge-custom <?= $poll['is_active'] ? 'badge-success' : 'badge-secondary' ?>">
                            <?= $poll['is_active'] ? '<span class="pulse-indicator me-1"></span>Active Now' : 'Closed' ?>
                        </span>
                        <small class="text-muted font-mono"><?= htmlspecialchars($poll['session_code']) ?></small>
                    </div>

                    <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($poll['question']) ?></h5>
                    <small class="text-muted d-block mb-3"><?= htmlspecialchars($poll['presentation_title']) ?></small>

                    <!-- Vote Distribution Bars -->
                    <div class="d-flex flex-column gap-2 mb-3">
                        <?php foreach ($options as $opt): ?>
                            <?php $pct = ($tot > 0) ? round(($opt['votes_count'] / $tot) * 100, 1) : 0; ?>
                            <div>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($opt['option_text']) ?></span>
                                    <span class="text-muted font-mono"><?= $opt['votes_count'] ?> (<?= $pct ?>%)</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar bg-primary" style="width: <?= $pct ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center small text-muted">
                        <span>Total Votes: <strong><?= $tot ?></strong></span>
                        <span><?= date('M d, H:i', strtotime($poll['created_at'])) ?></span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
