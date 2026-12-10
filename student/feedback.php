<?php
/**
 * EduSync Student Classroom Feedback
 * Post-Lecture 5-Star Rating, Feedback & Suggestions
 */
$pageTitle = 'Classroom Session Feedback';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Student');

$studentId = (int)($user['student_id'] ?? 0);
$sessionId = (int)($_GET['session_id'] ?? 0);
$db = getDBConnection();

$session = null;
if ($sessionId > 0) {
    $stmt = $db->prepare("SELECT ps.*, pf.title, sub.subject_name, fac.name as faculty_name 
                          FROM presentation_sessions ps
                          JOIN presentation_files pf ON ps.presentation_id = pf.id
                          JOIN subjects sub ON ps.subject_id = sub.id
                          JOIN faculty fac ON ps.faculty_id = fac.id
                          WHERE ps.id = ?");
    $stmt->execute([$sessionId]);
    $session = $stmt->fetch();
}

// Fetch list of recent completed sessions attended by student to allow selecting if no ID in URL
$recentStmt = $db->prepare("SELECT DISTINCT ps.id, pf.title, sub.subject_name, fac.name as faculty_name, ps.started_at 
                            FROM presentation_participants pp
                            JOIN presentation_sessions ps ON pp.session_id = ps.id
                            JOIN presentation_files pf ON ps.presentation_id = pf.id
                            JOIN subjects sub ON ps.subject_id = sub.id
                            JOIN faculty fac ON ps.faculty_id = fac.id
                            WHERE pp.student_id = ?
                            ORDER BY ps.started_at DESC LIMIT 10");
$recentStmt->execute([$studentId]);
$recentSessions = $recentStmt->fetchAll();
?>

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        
        <div class="card card-custom p-4 mb-4 text-center">
            <div class="d-inline-flex align-items-center justify-content-center bg-warning-subtle text-warning rounded-circle mx-auto mb-3" style="width: 60px; height: 60px;">
                <i class="bi bi-star-fill fs-3 text-warning"></i>
            </div>
            <h3 class="fw-bold text-dark mb-1">Classroom Feedback</h3>
            <p class="text-muted small mb-0">Help your instructor improve lecture clarity and engagement with honest feedback.</p>
        </div>

        <div class="card card-custom p-4 mb-4">
            <form id="feedbackForm" onsubmit="event.preventDefault(); submitFeedback();">
                
                <!-- Session Selector -->
                <div class="mb-4">
                    <label class="form-label fw-bold text-dark">Classroom Session</label>
                    <?php if ($session): ?>
                        <div class="bg-light p-3 rounded border">
                            <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($session['title']) ?></h6>
                            <div class="text-muted small">
                                <?= htmlspecialchars($session['subject_name']) ?> &bull; Instructor: <?= htmlspecialchars($session['faculty_name']) ?>
                            </div>
                        </div>
                        <input type="hidden" id="feedback_session_id" value="<?= $session['id'] ?>">
                    <?php else: ?>
                        <select class="form-select" id="feedback_session_id" required>
                            <option value="">-- Select a Classroom Session --</option>
                            <?php foreach ($recentSessions as $rs): ?>
                                <option value="<?= $rs['id'] ?>">
                                    <?= htmlspecialchars($rs['title']) ?> (<?= htmlspecialchars($rs['subject_name']) ?> - <?= htmlspecialchars($rs['faculty_name']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <!-- Star Rating -->
                <div class="mb-4 text-center">
                    <label class="form-label fw-bold text-dark d-block mb-2">Overall Lecture Rating</label>
                    <div class="d-flex justify-content-center gap-2" id="star-rating-container" style="font-size: 2.2rem; cursor: pointer;">
                        <i class="bi bi-star text-muted star-icon" data-rating="1"></i>
                        <i class="bi bi-star text-muted star-icon" data-rating="2"></i>
                        <i class="bi bi-star text-muted star-icon" data-rating="3"></i>
                        <i class="bi bi-star text-muted star-icon" data-rating="4"></i>
                        <i class="bi bi-star text-muted star-icon" data-rating="5"></i>
                    </div>
                    <div id="rating-label" class="text-muted small mt-1 fw-semibold">Click stars to rate (1 to 5)</div>
                    <input type="hidden" id="selected_rating" value="5">
                </div>

                <!-- Feedback Text -->
                <div class="mb-3">
                    <label class="form-label fw-semibold text-dark">Lecture Feedback / Comments</label>
                    <textarea class="form-control" id="feedback_text" rows="3" placeholder="What went well? Was the pacing clear? Did the slides explain the concepts well?" required></textarea>
                </div>

                <!-- Suggestion Text -->
                <div class="mb-4">
                    <label class="form-label fw-semibold text-dark">Suggestions for Improvement (Optional)</label>
                    <textarea class="form-control" id="suggestion_text" rows="2" placeholder="Any suggestions for future classes, problem sets, or visual diagrams?"></textarea>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" id="btn-submit-feedback" class="btn btn-primary py-2 fw-semibold">
                        <i class="bi bi-send-check-fill me-1"></i>Submit Feedback
                    </button>
                    <a href="<?= APP_BASE_PATH ?>/student/dashboard.php" class="btn btn-outline-secondary py-2">Skip & Return to Dashboard</a>
                </div>
            </form>
        </div>

    </div>
</div>

<script>
let currentRating = 5;

function setStars(val) {
    currentRating = val;
    document.getElementById('selected_rating').value = val;
    const stars = document.querySelectorAll('.star-icon');
    const labels = ['', 'Poor', 'Fair', 'Good', 'Very Good', 'Excellent!'];
    
    stars.forEach(star => {
        const r = parseInt(star.getAttribute('data-rating'));
        if (r <= val) {
            star.className = 'bi bi-star-fill text-warning star-icon';
        } else {
            star.className = 'bi bi-star text-muted star-icon';
        }
    });

    document.getElementById('rating-label').textContent = `${val} Star${val > 1 ? 's' : ''} - ${labels[val] || ''}`;
}

document.addEventListener('DOMContentLoaded', function() {
    const stars = document.querySelectorAll('.star-icon');
    stars.forEach(star => {
        star.addEventListener('click', function() {
            const r = parseInt(this.getAttribute('data-rating'));
            setStars(r);
        });
        star.addEventListener('mouseover', function() {
            const r = parseInt(this.getAttribute('data-rating'));
            setStars(r);
        });
    });

    // Default 5 stars
    setStars(5);
});

async function submitFeedback() {
    const sessionId = document.getElementById('feedback_session_id').value;
    const rating = document.getElementById('selected_rating').value;
    const feedback = document.getElementById('feedback_text').value.trim();
    const suggestion = document.getElementById('suggestion_text').value.trim();
    const btn = document.getElementById('btn-submit-feedback');

    if (!sessionId) {
        EduSync.toast('Please select a classroom session.', 'warning');
        return;
    }
    if (!feedback) {
        EduSync.toast('Please write your comments or feedback.', 'warning');
        return;
    }

    try {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';

        const res = await EduSync.api('/api/feedback/submit.php', 'POST', {
            session_id: sessionId,
            rating: rating,
            feedback: feedback,
            suggestion: suggestion
        });

        if (res.success) {
            EduSync.toast('Feedback submitted successfully! Thank you.', 'success');
            setTimeout(() => {
                window.location.href = (window.APP_BASE || '') + '/student/dashboard.php';
            }, 800);
        } else {
            EduSync.toast(res.message || 'Submission error', 'danger');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send-check-fill me-1"></i>Submit Feedback';
        }
    } catch (err) {
        EduSync.toast('Network error: ' + err.message, 'danger');
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-send-check-fill me-1"></i>Submit Feedback';
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
