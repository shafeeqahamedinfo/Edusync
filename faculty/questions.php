<?php
/**
 * EduSync Faculty: Live Questions Moderation Center
 */
$pageTitle = 'Live Questions Moderation';
require_once __DIR__ . '/../includes/header.php';
$user = requireRole('Faculty');
$facultyId = (int)($user['faculty_id'] ?? 0);

$db = getDBConnection();
// Fetch previous sessions for filtering
$sessions = $db->prepare("SELECT ps.*, pf.title, sub.subject_name 
                          FROM presentation_sessions ps
                          JOIN presentation_files pf ON ps.presentation_id = pf.id
                          JOIN subjects sub ON ps.subject_id = sub.id
                          WHERE ps.faculty_id = ?
                          ORDER BY ps.started_at DESC");
$sessions->execute([$facultyId]);
$facultySessions = $sessions->fetchAll();
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">In-Class Questions Moderation</h2>
        <p class="text-muted mb-0">Review student questions raised during lectures, submit answers, and manage classroom dialogue.</p>
    </div>
    <div class="col-md-4">
        <select id="sessionFilter" class="form-select form-select-sm" onchange="loadQuestions()">
            <option value="">All Classroom Sessions</option>
            <?php foreach ($facultySessions as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['title']) ?> (Code: <?= $s['session_code'] ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
</div>

<div class="row g-4" id="questionsContainer">
    <div class="col-12 text-center py-5 text-muted">
        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
        <span class="ms-2">Loading questions...</span>
    </div>
</div>

<script>
async function loadQuestions() {
    const sId = document.getElementById('sessionFilter').value;
    const container = document.getElementById('questionsContainer');
    
    let url = '/edu/api/questions/list.php';
    if (sId) url += `?session_id=${sId}`;
    else {
        // Find first session or list all
        const first = <?= !empty($facultySessions) ? (int)$facultySessions[0]['id'] : 0 ?>;
        if (first) url += `?session_id=${first}`;
    }

    try {
        const res = await EduSync.api(url);
        if (res.success && Array.isArray(res.data)) {
            if (!res.data.length) {
                container.innerHTML = `<div class="col-12"><div class="card card-custom p-5 text-center text-muted"><i class="bi bi-chat-square-dots fs-1 d-block mb-2 text-secondary opacity-50"></i>No student questions found for this classroom session.</div></div>`;
                return;
            }

            container.innerHTML = res.data.map(q => `
                <div class="col-md-6">
                    <div class="card card-custom p-4 h-100 ${q.is_answered ? 'border-success-subtle' : 'border-primary'}">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <span class="badge ${q.is_answered ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary'} fw-bold mb-1">
                                    ${q.is_answered ? '<i class="bi bi-check2-circle me-1"></i>Answered' : '<i class="bi bi-clock me-1"></i>Awaiting Answer'}
                                </span>
                                <h6 class="fw-bold text-dark mb-0">${q.student_name} <small class="text-muted font-mono">(${q.register_number})</small></h6>
                            </div>
                            <button class="btn btn-sm btn-link text-danger p-0 text-decoration-none" onclick="deleteQuestion(${q.id})" title="Delete"><i class="bi bi-trash"></i></button>
                        </div>
                        
                        <p class="fs-6 text-dark mb-3 bg-light p-3 rounded">${q.question_text}</p>
                        
                        ${q.is_answered ? `
                            <div class="bg-success-subtle p-3 rounded text-success small">
                                <strong><i class="bi bi-reply-fill me-1"></i>Your Answer:</strong><br>
                                ${q.answer_text}
                            </div>
                        ` : `
                            <div class="mt-auto">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control" placeholder="Type answer for students..." id="reply_${q.id}">
                                    <button class="btn btn-primary" onclick="replyQuestion(${q.id})"><i class="bi bi-send-fill me-1"></i>Send Answer</button>
                                </div>
                            </div>
                        `}
                    </div>
                </div>
            `).join('');
        }
    } catch(e) {
        console.error(e);
    }
}

async function replyQuestion(id) {
    const input = document.getElementById(`reply_${id}`);
    const answer = input ? input.value.trim() : '';
    if (!answer) {
        EduSync.toast('Please write an answer.', 'warning');
        return;
    }

    const res = await EduSync.api('/edu/api/questions/answer.php', 'POST', {
        question_id: id,
        answer: answer
    });

    if (res.success) {
        EduSync.toast('Answer broadcasted to all students!', 'success');
        loadQuestions();
    }
}

async function deleteQuestion(id) {
    if (!confirm('Remove this question?')) return;
    const res = await EduSync.api(`/edu/api/questions/delete.php?question_id=${id}`, 'POST', { question_id: id });
    if (res.success) {
        EduSync.toast('Question removed.', 'success');
        loadQuestions();
    }
}

document.addEventListener('DOMContentLoaded', loadQuestions);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
