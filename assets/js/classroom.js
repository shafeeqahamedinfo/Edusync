/**
 * EduSync Student Classroom Real-Time Viewer & Interaction Controller
 */

class StudentClassroomViewer {
    constructor(sessionId) {
        this.sessionId = sessionId;
        this.currentSlide = 1;
        this.lastPollId = null;
        this.syncInterval = null;
        this.hasEnded = false;
    }

    init() {
        this.syncState();
        this.syncInterval = setInterval(() => this.syncState(), 1500);
        this.loadQuestions();
        setInterval(() => this.loadQuestions(), 3000);
    }

    async syncState() {
        if (this.hasEnded) return;

        try {
            const res = await EduSync.api(`/edu/api/presentation/get-state.php?session_id=${this.sessionId}`);
            if (res.success && res.data) {
                const data = res.data;

                // 1. Check if presentation ended
                if (data.status === 'ended') {
                    this.hasEnded = true;
                    clearInterval(this.syncInterval);
                    this.showEndedModal();
                    return;
                }

                // 2. Check if presentation paused
                const pauseBanner = document.getElementById('student-paused-banner');
                if (pauseBanner) {
                    pauseBanner.style.display = (data.status === 'paused') ? 'block' : 'none';
                }

                // 3. Slide sync
                if (data.current_slide !== this.currentSlide || !this.initialized) {
                    this.initialized = true;
                    this.currentSlide = data.current_slide;
                    this.renderSlide(data.current_slide, data.total_slides, data.current_slide_data, data.file_path);
                }

                // 4. Check for active poll
                if (data.active_poll) {
                    if (this.lastPollId !== data.active_poll.id && !data.active_poll.has_voted) {
                        this.lastPollId = data.active_poll.id;
                        this.showPollModal(data.active_poll);
                    }
                }
            }
        } catch (err) {
            console.error('Student sync error:', err);
        }
    }

    renderSlide(current, total, slideData, filePath = null) {
        const counterEl = document.getElementById('student-slide-counter');
        if (counterEl) counterEl.textContent = `Slide ${current} of ${total}`;

        const progressEl = document.getElementById('student-slide-progress');
        if (progressEl) {
            const pct = Math.round((current / total) * 100);
            progressEl.style.width = `${pct}%`;
        }

        const titleEl = document.getElementById('student-slide-title');
        const bodyEl = document.getElementById('student-slide-content');

        if (titleEl && slideData) {
            titleEl.style.opacity = '0';
            setTimeout(() => {
                titleEl.textContent = slideData.title || `Slide ${current}`;
                titleEl.style.opacity = '1';
            }, 150);
        }

        if (bodyEl && slideData) {
            bodyEl.style.opacity = '0';
            setTimeout(() => {
                bodyEl.textContent = slideData.content_text || '';
                bodyEl.style.opacity = '1';
            }, 150);
        }

        // Sync document frame if available
        const docFrame = document.getElementById('student-pdf-viewer') || document.getElementById('student-pdf-frame');
        if (docFrame && filePath) {
            docFrame.src = `/edu/${filePath}#page=${current}&zoom=page-fit`;
        }
    }

    showEndedModal() {
        const theatreEl = document.querySelector('.presentation-theatre');
        if (theatreEl) {
            theatreEl.innerHTML = `
                <div class="presentation-stage text-center p-5">
                    <div class="card card-custom p-5 border-0 shadow-lg text-center mx-auto" style="max-width:550px;">
                        <div class="text-primary mb-3">
                            <i class="bi bi-mortarboard-fill" style="font-size:4rem; color:#4f46e5;"></i>
                        </div>
                        <h3 class="fw-bold text-dark">Classroom Session Ended</h3>
                        <p class="text-muted mb-4">The instructor has concluded this interactive presentation. Please provide your valuable feedback for this session.</p>
                        <div class="d-flex gap-2 justify-content-center">
                            <a href="/edu/student/feedback.php?session_id=${this.sessionId}" class="btn btn-primary px-4 py-2"><i class="bi bi-star-fill me-1"></i>Give Feedback</a>
                            <a href="/edu/student/dashboard.php" class="btn btn-outline-secondary px-4 py-2">Back to Dashboard</a>
                        </div>
                    </div>
                </div>
            `;
        }
    }

    // Live Questions
    async submitQuestion() {
        const input = document.getElementById('student-question-input');
        const text = input ? input.value.trim() : '';
        if (!text) {
            EduSync.toast('Please write a question first.', 'warning');
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/questions/create.php', 'POST', {
                session_id: this.sessionId,
                question: text
            });

            if (res.success) {
                EduSync.toast('Question sent to instructor!', 'success');
                if (input) input.value = '';
                // Close modal if open
                const modalEl = document.getElementById('askQuestionModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                }
                this.loadQuestions();
            } else {
                EduSync.toast(res.message || 'Error posting question', 'warning');
            }
        } catch (err) {
            console.error('Submit question error:', err);
        }
    }

    async loadQuestions() {
        try {
            const res = await EduSync.api(`/edu/api/questions/list.php?session_id=${this.sessionId}`);
            const listEl = document.getElementById('student-questions-list');
            if (!listEl) return;

            if (res.success && Array.isArray(res.data)) {
                if (res.data.length === 0) {
                    listEl.innerHTML = `<div class="text-center py-3 text-muted small"><i class="bi bi-chat-left-dots me-1"></i>No questions submitted yet.</div>`;
                } else {
                    listEl.innerHTML = res.data.map(q => `
                        <div class="card card-custom p-3 mb-2 small ${q.is_answered ? 'border-success' : 'border-light'}">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="fw-bold">${q.student_name}</span>
                                <span class="badge ${q.is_answered ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary'}">${q.is_answered ? 'Answered' : 'Pending'}</span>
                            </div>
                            <p class="mb-1 text-dark">${q.question_text}</p>
                            ${q.is_answered ? `
                                <div class="bg-success-subtle p-2 rounded text-success mt-1">
                                    <i class="bi bi-check2-circle me-1"></i><strong>Instructor:</strong> ${q.answer_text}
                                </div>
                            ` : ''}
                        </div>
                    `).join('');
                }
            }
        } catch (err) {
            console.error('Load questions error:', err);
        }
    }

    // Live Polls
    showPollModal(pollData) {
        const modalEl = document.getElementById('livePollModal');
        if (!modalEl) return;

        document.getElementById('poll-modal-question').textContent = pollData.question;
        const optionsContainer = document.getElementById('poll-modal-options');
        
        optionsContainer.innerHTML = pollData.options.map(opt => `
            <div class="form-check p-3 border rounded mb-2 hover-lift" style="cursor:pointer;" onclick="this.querySelector('input').checked=true;">
                <input class="form-check-input ms-0 me-3" type="radio" name="poll_option" id="opt_${opt.id}" value="${opt.id}">
                <label class="form-check-label fw-semibold text-dark" for="opt_${opt.id}" style="cursor:pointer;">
                    ${opt.option_text}
                </label>
            </div>
        `).join('');

        if (typeof bootstrap !== 'undefined') {
            const modal = new bootstrap.Modal(modalEl);
            modal.show();
        }
    }

    async submitPollVote() {
        const selected = document.querySelector('input[name="poll_option"]:checked');
        if (!selected) {
            EduSync.toast('Please select an option to vote.', 'warning');
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/polls/vote.php', 'POST', {
                poll_id: this.lastPollId,
                option_id: selected.value
            });

            if (res.success) {
                EduSync.toast('Vote recorded successfully!', 'success');
                const modalEl = document.getElementById('livePollModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                }
            } else {
                EduSync.toast(res.message || 'Voting failed', 'warning');
            }
        } catch (err) {
            console.error('Vote error:', err);
        }
    }
}

window.StudentClassroomViewer = StudentClassroomViewer;
