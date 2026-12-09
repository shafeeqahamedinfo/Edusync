/**
 * EduSync Faculty Interactive Presentation & Classroom Controller
 */

class FacultyClassroomController {
    constructor(sessionId) {
        this.sessionId = sessionId;
        this.pollChart = null;
        this.syncInterval = null;
    }

    init() {
        this.startSyncLoop();
        this.loadQuestions();
        this.checkActivePoll();
    }

    startSyncLoop() {
        this.syncInterval = setInterval(() => {
            this.syncState();
            this.loadQuestions();
            this.checkActivePoll();
        }, 2000);
    }

    async syncState() {
        try {
            const res = await EduSync.api(`/edu/api/presentation/get-state.php?session_id=${this.sessionId}`);
            if (res.success && res.data) {
                const data = res.data;

                // Update participant count
                const partEl = document.getElementById('connected-students-count');
                if (partEl) partEl.textContent = data.participants_count;

                // Update slide counter
                const counterEl = document.getElementById('slide-counter-badge');
                if (counterEl) counterEl.textContent = `Slide ${data.current_slide} / ${data.total_slides}`;

                // Update slide view
                if (data.current_slide_data) {
                    const titleEl = document.getElementById('active-slide-title');
                    const bodyEl = document.getElementById('active-slide-content');
                    const notesEl = document.getElementById('active-slide-notes');

                    if (titleEl) titleEl.textContent = data.current_slide_data.title || `Slide ${data.current_slide}`;
                    if (bodyEl) bodyEl.textContent = data.current_slide_data.content_text || '';
                    if (notesEl) notesEl.textContent = data.current_slide_data.notes || 'No notes for this slide.';
                }

                if (data.file_path) {
                    const docFrame = document.getElementById('classroom-pdf-viewer') || document.getElementById('classroom-pdf-frame');
                    if (docFrame) {
                        docFrame.src = `/edu/${data.file_path}#page=${data.current_slide}&zoom=page-fit`;
                    }
                }

                // Update session status indicator
                const statusBadge = document.getElementById('session-status-badge');
                if (statusBadge) {
                    if (data.status === 'paused') {
                        statusBadge.className = 'badge bg-warning text-dark';
                        statusBadge.innerHTML = '<i class="bi bi-pause-fill me-1"></i>Paused';
                    } else if (data.status === 'active') {
                        statusBadge.className = 'badge bg-success';
                        statusBadge.innerHTML = '<i class="bi bi-broadcast me-1"></i>Live Broadcasting';
                    }
                }
            }
        } catch (err) {
            console.error('Sync state error:', err);
        }
    }

    async changeSlide(action, targetSlide = null) {
        try {
            const res = await EduSync.api('/edu/api/presentation/change-slide.php', 'POST', {
                session_id: this.sessionId,
                action: action,
                target_slide: targetSlide
            });

            if (res.success) {
                this.syncState();
            } else {
                EduSync.toast(res.message || 'Could not change slide', 'warning');
            }
        } catch (err) {
            console.error('Change slide error:', err);
        }
    }

    async togglePause() {
        try {
            const res = await EduSync.api('/edu/api/presentation/toggle-pause.php', 'POST', {
                session_id: this.sessionId
            });
            if (res.success) {
                EduSync.toast(`Presentation ${res.data.status}`, 'info');
                this.syncState();
            }
        } catch (err) {
            console.error('Toggle pause error:', err);
        }
    }

    async endSession() {
        if (!confirm("Are you sure you want to end this classroom session? All student viewers will be transitioned to feedback.")) {
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/presentation/end-session.php', 'POST', {
                session_id: this.sessionId
            });
            if (res.success) {
                EduSync.toast('Classroom session ended successfully.', 'success');
                setTimeout(() => {
                    window.location.href = '/edu/faculty/dashboard.php';
                }, 1000);
            }
        } catch (err) {
            console.error('End session error:', err);
        }
    }

    // Questions Management
    async loadQuestions() {
        try {
            const res = await EduSync.api(`/edu/api/questions/list.php?session_id=${this.sessionId}`);
            if (res.success && Array.isArray(res.data)) {
                const listEl = document.getElementById('classroom-questions-list');
                const badgeEl = document.getElementById('unanswered-questions-badge');
                
                const unanswered = res.data.filter(q => !q.is_answered);
                if (badgeEl) badgeEl.textContent = unanswered.length;

                if (listEl) {
                    if (res.data.length === 0) {
                        listEl.innerHTML = `<div class="text-center py-4 text-muted small"><i class="bi bi-chat-dots me-1"></i>No student questions yet.</div>`;
                    } else {
                        listEl.innerHTML = res.data.map(q => `
                            <div class="card card-custom p-3 mb-2 ${q.is_answered ? 'bg-light' : 'border-primary-subtle'}">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <strong class="text-dark small">${q.student_name} <span class="text-muted font-mono">(${q.register_number})</span></strong>
                                    <small class="text-muted">${q.created_at_time || q.created_at}</small>
                                </div>
                                <p class="mb-2 text-dark">${q.question_text}</p>
                                ${q.is_answered ? `
                                    <div class="bg-white p-2 rounded border small text-success">
                                        <strong><i class="bi bi-reply-fill me-1"></i>Answer:</strong> ${q.answer_text}
                                    </div>
                                ` : `
                                    <div class="input-group input-group-sm mt-2">
                                        <input type="text" class="form-control" placeholder="Type answer for students..." id="ans-input-${q.id}">
                                        <button class="btn btn-primary" onclick="window.facultyClassroom.answerQuestion(${q.id})">Send Answer</button>
                                    </div>
                                `}
                            </div>
                        `).join('');
                    }
                }
            }
        } catch (err) {
            console.error('Load questions error:', err);
        }
    }

    async answerQuestion(questionId) {
        const input = document.getElementById(`ans-input-${questionId}`);
        const answerText = input ? input.value.trim() : '';
        if (!answerText) {
            EduSync.toast('Please enter an answer.', 'warning');
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/questions/answer.php', 'POST', {
                question_id: questionId,
                answer: answerText
            });

            if (res.success) {
                EduSync.toast('Answer broadcasted to students!', 'success');
                this.loadQuestions();
            }
        } catch (err) {
            console.error('Answer question error:', err);
        }
    }

    // Live Polls Management
    async checkActivePoll() {
        try {
            const res = await EduSync.api(`/edu/api/polls/results.php?session_id=${this.sessionId}`);
            const container = document.getElementById('active-poll-results-card');
            if (!container) return;

            if (res.success && res.data && res.data.poll) {
                container.style.display = 'block';
                document.getElementById('poll-active-question').textContent = res.data.poll.question;

                // Render Chart.js
                this.renderPollChart(res.data.options);
            } else {
                container.style.display = 'none';
            }
        } catch (err) {
            console.error('Check poll error:', err);
        }
    }

    renderPollChart(options) {
        const ctx = document.getElementById('facultyPollChart');
        if (!ctx) return;

        const labels = options.map(o => o.option_text);
        const data = options.map(o => o.votes_count);

        if (this.pollChart) {
            this.pollChart.data.labels = labels;
            this.pollChart.data.datasets[0].data = data;
            this.pollChart.update();
        } else if (typeof Chart !== 'undefined') {
            this.pollChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Votes',
                        data: data,
                        backgroundColor: ['#4f46e5', '#06b6d4', '#10b981', '#f59e0b'],
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0 }
                        }
                    }
                }
            });
        }
    }

    async createPoll(question, options) {
        try {
            const res = await EduSync.api('/edu/api/polls/create.php', 'POST', {
                session_id: this.sessionId,
                question: question,
                options: options
            });

            if (res.success) {
                EduSync.toast('Live poll published to students!', 'success');
                this.checkActivePoll();
            }
        } catch (err) {
            console.error('Create poll error:', err);
        }
    }

    async endPoll() {
        try {
            const res = await EduSync.api('/edu/api/polls/end.php', 'POST', {
                session_id: this.sessionId
            });
            if (res.success) {
                EduSync.toast('Poll ended.', 'info');
                const container = document.getElementById('active-poll-results-card');
                if (container) container.style.display = 'none';
                if (this.pollChart) {
                    this.pollChart.destroy();
                    this.pollChart = null;
                }
            }
        } catch (err) {
            console.error('End poll error:', err);
        }
    }
}

window.FacultyClassroomController = FacultyClassroomController;
