/**
 * EduSync Student Interactive Classroom Viewer
 * Real-time Slide Sync, Digital Whiteboard, Live Polls, Doubts & Upvoting, Raise Hand, Emoji Reactions, and Chat
 */

class StudentInteractiveClassroom {
    constructor(sessionId) {
        this.sessionId = sessionId;
        this.currentSlide = 1;
        this.liveSlide = 1;
        this.totalSlides = 1;
        this.slideControlEnabled = false;
        this.lastSlideData = null;
        this.slidesCache = {};
        this.lastEventId = 0;
        this.pollInterval = null;
        this.durationInterval = null;
        this.durationSeconds = 0;
        this.hasEnded = false;
        this.isHandRaised = false;
        this.canDraw = false;
        this.currentPollId = null;

        // Whiteboard Canvas
        this.canvas = null;
        this.ctx = null;
        this.isDrawing = false;
        this.wbColor = '#10b981';
        this.wbSize = 3;
        this.filePath = '';
        this.stageMode = 'document';

        // PDF.js Presentation Engine & Smooth Slide Move
        this.pdfDoc = null;
        this.currentLoadedFilePath = null;
        this.isRenderingPage = false;
        this.pendingPageNum = null;
        this.pendingDirection = null;
        this.lastRenderedSlide = 1;
    }

    init() {
        this.initCanvas();
        this.syncState();
        this.loadQuestions();
        this.loadChatMessages();
        this.loadResources();
        this.startSyncLoop();
        this.startDurationTimer();
    }

    initCanvas() {
        this.canvas = document.getElementById('studentWhiteboardCanvas');
        if (!this.canvas) return;
        this.ctx = this.canvas.getContext('2d');
        this.resizeCanvas();

        let resizeTimer = null;
        const handleScreenChange = () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                this.resizeCanvas();
                if (this.pdfDoc && this.filePath) {
                    this.renderPdfSlide(this.currentSlide, 'none');
                }
            }, 120);
        };
        window.addEventListener('resize', handleScreenChange);
        document.addEventListener('fullscreenchange', handleScreenChange);
        document.addEventListener('webkitfullscreenchange', handleScreenChange);

        // Drawing listeners (active if drawing permitted)
        this.canvas.addEventListener('mousedown', (e) => this.startDraw(e));
        this.canvas.addEventListener('mousemove', (e) => this.draw(e));
        this.canvas.addEventListener('mouseup', () => this.stopDraw());
        this.canvas.addEventListener('mouseleave', () => this.stopDraw());

        this.canvas.addEventListener('touchstart', (e) => {
            const touch = e.touches[0];
            const mouseEvent = new MouseEvent('mousedown', { clientX: touch.clientX, clientY: touch.clientY });
            this.canvas.dispatchEvent(mouseEvent);
        }, { passive: false });

        this.canvas.addEventListener('touchmove', (e) => {
            if (this.canDraw) e.preventDefault();
            const touch = e.touches[0];
            const mouseEvent = new MouseEvent('mousemove', { clientX: touch.clientX, clientY: touch.clientY });
            this.canvas.dispatchEvent(mouseEvent);
        }, { passive: false });

        this.canvas.addEventListener('touchend', () => {
            const mouseEvent = new MouseEvent('mouseup', {});
            this.canvas.dispatchEvent(mouseEvent);
        });
    }

    resizeCanvas() {
        if (!this.canvas) return;
        const rect = this.canvas.getBoundingClientRect();
        this.canvas.width = rect.width;
        this.canvas.height = rect.height;
    }

    startSyncLoop() {
        this.pollInterval = setInterval(() => {
            if (!this.hasEnded) {
                this.pollEvents();
            }
        }, 1500);
    }

    startDurationTimer() {
        this.durationInterval = setInterval(() => {
            if (this.hasEnded) return;
            this.durationSeconds++;
            const mins = String(Math.floor(this.durationSeconds / 60)).padStart(2, '0');
            const secs = String(this.durationSeconds % 60).padStart(2, '0');
            const timerEl = document.getElementById('student-session-duration');
            if (timerEl) timerEl.textContent = `${mins}:${secs}`;
        }, 1000);
    }

    // 1. Synchronization & Event Handling
    async pollEvents() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/events.php?session_id=${this.sessionId}&last_event_id=${this.lastEventId}`);
            if (res.success && res.data) {
                const data = res.data;
                this.lastEventId = data.last_event_id;

                // Session status check
                if (data.session_status === 'ended') {
                    this.triggerSessionEnded();
                    return;
                }
                if (data.participation_status === 'REENTRY_APPROVAL_REQUIRED' || data.participation_status === 'BLOCKED') {
                    if (window.classroomMonitor) {
                        window.classroomMonitor.handleReentryRequiredState({ violation_count: data.violation_count || 3, participation_status: data.participation_status });
                    } else {
                        window.location.reload();
                    }
                    return;
                }
                if (data.participation_status === 'ENDED') {
                    if (window.classroomMonitor) {
                        window.classroomMonitor.handleTerminatedState({
                            violation_count: data.violation_count ?? 0,
                            max_violations: data.max_violations ?? 3,
                            exit_reason: data.exit_reason || 'ENDED',
                            warning_message: data.warning_message,
                            participation_status: 'ENDED'
                        });
                    } else {
                        this.triggerParticipationTerminated(data);
                    }
                    return;
                }

                // Live status badge
                const liveBadge = document.getElementById('student-live-status-badge');
                if (liveBadge) {
                    liveBadge.innerHTML = (data.session_status === 'paused')
                        ? '<span class="pulse-beacon"></span> PAUSED'
                        : '<span class="pulse-beacon pulse-beacon-success"></span> LIVE';
                }

                // Authorized slide control toggle
                this.updateSlideControlPermission(!!data.student_slide_control_enabled);

                // Paused notice
                const pausedBanner = document.getElementById('student-paused-banner');
                if (pausedBanner) {
                    pausedBanner.style.display = (data.session_status === 'paused') ? 'block' : 'none';
                }

                // Screen share video toggle
                const videoEl = document.getElementById('studentScreenShareVideo');
                const slideEl = document.getElementById('student-slide-stage-card');
                if (videoEl && slideEl) {
                    videoEl.style.display = data.screen_share ? 'block' : 'none';
                    slideEl.style.display = data.screen_share ? 'none' : 'block';
                }

                // Drawing permission toggle
                this.canDraw = !!data.is_drawing;
                if (this.canvas) {
                    this.canvas.style.pointerEvents = this.canDraw ? 'auto' : 'none';
                    this.canvas.style.cursor = this.canDraw ? 'crosshair' : 'default';
                }
                const drawBadge = document.getElementById('student-drawing-badge');
                if (drawBadge) drawBadge.style.display = this.canDraw ? 'inline-flex' : 'none';

                // Slide sync when instructor advances/changes live slide
                if (data.current_slide !== this.liveSlide) {
                    this.liveSlide = data.current_slide;
                    this.syncState();
                }

                // Deck metadata sync
                if (data.file_path && data.file_path !== this.filePath) {
                    this.filePath = data.file_path;
                    this.totalSlides = data.total_slides || this.totalSlides;
                    if (data.title) {
                        const titleHeader = document.querySelector('.classroom-telemetry-bar h4');
                        if (titleHeader) titleHeader.textContent = data.title;
                    }
                    this.renderSlide(this.currentSlide, this.totalSlides, null);
                }

                // Attendance link notice (only for manually opened QR/PIN attendance, not auto LIVE_GPS)
                if (data.manual_attendance_open) {
                    const attBanner = document.getElementById('student-attendance-alert');
                    if (attBanner) attBanner.classList.remove('d-none');
                }

                // Process events
                if (Array.isArray(data.events)) {
                    for (const ev of data.events) {
                        this.handleEvent(ev);
                    }
                }
            } else if (res.data && res.data.terminated) {
                if (res.data.requires_reentry) {
                    window.location.reload();
                    return;
                }
                const vCount = res.data.violation_count ?? 0;
                const maxV = res.data.max_violations ?? 3;
                const reason = res.data.exit_reason || (vCount >= maxV ? 'MAX_VIOLATIONS' : 'ENDED');
                if (window.classroomMonitor) {
                    window.classroomMonitor.handleTerminatedState({ violation_count: vCount, max_violations: maxV, exit_reason: reason, participation_status: 'ENDED', warning_message: res.message });
                } else {
                    this.triggerParticipationTerminated({ violation_count: vCount, max_violations: maxV, exit_reason: reason, warning_message: res.message });
                }
            }
        } catch (err) {
            console.error('Student event loop error:', err);
        }
    }

    handleEvent(ev) {
        switch (ev.event_type) {
            case 'deck_switched':
                if (ev.payload) {
                    this.filePath = ev.payload.file_path || '';
                    this.totalSlides = ev.payload.total_slides || 1;
                    this.currentSlide = 1;
                    const titleHeader = document.querySelector('.classroom-telemetry-bar h4');
                    if (titleHeader) titleHeader.textContent = ev.payload.title;
                    this.renderSlide(1, this.totalSlides, null);
                    EduSync.toast(`Instructor switched presentation deck to "${ev.payload.title}"`, 'info');
                }
                break;
            case 'slide_sync':
                this.syncState();
                break;
            case 'session_ended':
                this.triggerSessionEnded();
                break;
            case 'new_poll':
                this.showPollModal(ev.payload);
                break;
            case 'poll_ended':
                this.renderPollResults(ev.payload);
                break;
            case 'poll_vote_update':
                if (this.currentPollId === ev.payload.poll_id) {
                    this.updatePollPercentages(ev.payload.options);
                }
                break;
            case 'new_chat_message':
                this.appendChatMessage(ev.payload);
                break;
            case 'question_answered':
                this.loadQuestions();
                EduSync.toast('Your instructor just answered a question!', 'info');
                break;
            case 'reaction':
                this.showFloatingReaction(ev.payload.emoji);
                break;
            case 'whiteboard_draw':
                this.renderStroke(ev.payload);
                break;
            case 'whiteboard_clear':
                this.clearCanvas();
                break;
            case 'attendance_opened':
                const attBanner = document.getElementById('student-attendance-alert');
                if (attBanner) attBanner.classList.remove('d-none');
                EduSync.toast('Attendance has been opened for this period!', 'warning');
                break;
            case 'student_slide_control_toggle':
                this.updateSlideControlPermission(!!(ev.payload && ev.payload.enabled));
                break;
        }
    }

    updateSlideControlPermission(enabled) {
        this.slideControlEnabled = !!enabled;
        this.updateSlideNavButtons();
    }

    updateSlideNavButtons() {
        const prevBtn = document.getElementById('btn-student-prev-slide');
        const nextBtn = document.getElementById('btn-student-next-slide');
        if (prevBtn) {
            prevBtn.disabled = (this.currentSlide <= 1);
            prevBtn.title = this.slideControlEnabled
                ? 'Previous slide (broadcasts to class)'
                : 'Previous slide (local preview)';
        }
        if (nextBtn) {
            nextBtn.disabled = (this.currentSlide >= this.totalSlides);
            nextBtn.title = this.slideControlEnabled
                ? 'Next slide (broadcasts to class)'
                : 'Next slide (local preview)';
        }
        const syncLabel = document.getElementById('student-sync-label');
        const followBtn = document.getElementById('btn-follow-live-slide');
        if (syncLabel && followBtn) {
            if (this.currentSlide !== this.liveSlide) {
                syncLabel.textContent = `Follow Live (${this.liveSlide})`;
                followBtn.classList.remove('text-light', 'text-opacity-75');
                followBtn.classList.add('text-warning', 'fw-bold');
            } else {
                syncLabel.textContent = 'Synced';
                followBtn.classList.remove('text-warning', 'fw-bold');
                followBtn.classList.add('text-light', 'text-opacity-75');
            }
        }
    }

    followLiveSlide() {
        const dir = this.liveSlide >= this.currentSlide ? 'next' : 'prev';
        this.currentSlide = this.liveSlide;
        this.renderSlide(this.currentSlide, this.totalSlides, this.slidesCache[this.currentSlide] || this.lastSlideData, dir);
        this.updateSlideNavButtons();
    }

    async navigateSlide(action) {
        if (this.slideControlEnabled) {
            try {
                const res = await EduSync.api('/edu/api/classroom/position.php', 'POST', {
                    session_id: this.sessionId,
                    action: action
                });
                if (res.success && res.data) {
                    this.liveSlide = res.data.current_slide || this.liveSlide;
                    await this.syncState();
                } else {
                    EduSync.toast(res.message || 'Could not navigate slide.', 'warning');
                }
            } catch (err) {
                EduSync.toast('Could not navigate slide: ' + err.message, 'danger');
            }
            return;
        }

        // Local slide browsing when instructor controls live broadcast
        const target = action === 'prev'
            ? Math.max(1, this.currentSlide - 1)
            : Math.min(this.totalSlides, this.currentSlide + 1);
        if (target === this.currentSlide) return;

        const dir = target >= this.currentSlide ? 'next' : 'prev';
        this.currentSlide = target;
        this.renderSlide(this.currentSlide, this.totalSlides, this.slidesCache[this.currentSlide] || null, dir);
        this.updateSlideNavButtons();
    }

    async syncState() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/state.php?session_id=${this.sessionId}`);
            if (res.success && res.data) {
                const s = res.data;
                const oldSlide = this.currentSlide;
                this.liveSlide = s.current_slide;
                this.currentSlide = s.current_slide;
                this.totalSlides = s.total_slides;
                this.filePath = s.file_path || '';
                this.canDraw = s.is_drawing_permitted;
                this.isHandRaised = s.is_hand_raised;
                if (s.current_slide_data) {
                    this.lastSlideData = s.current_slide_data;
                    this.slidesCache[this.currentSlide] = s.current_slide_data;
                }

                // Update stage with slide movement direction
                const direction = this.currentSlide >= oldSlide ? 'next' : 'prev';
                this.renderSlide(s.current_slide, s.total_slides, s.current_slide_data, direction);
                this.updateSlideNavButtons();

                // Update raise hand button state
                const handBtn = document.getElementById('btn-raise-hand');
                if (handBtn) {
                    if (this.isHandRaised) {
                        handBtn.className = 'btn btn-warning btn-sm px-3 fw-bold';
                        handBtn.innerHTML = '<i class="bi bi-hand-thumbs-up-fill me-1"></i>Hand Raised';
                    } else {
                        handBtn.className = 'btn btn-outline-light btn-sm px-3';
                        handBtn.innerHTML = '<i class="bi bi-hand-index-thumb me-1"></i>Raise Hand';
                    }
                }

                // Check active poll
                if (s.active_poll && !s.active_poll.has_voted && this.currentPollId !== s.active_poll.id) {
                    this.showPollModal(s.active_poll);
                }
            }
        } catch (err) {
            console.error('Student syncState error:', err);
        }
    }

    setStageMode(mode) {
        this.stageMode = mode;
        const btnDoc = document.getElementById('btn-student-doc');
        const btnNotes = document.getElementById('btn-student-notes');
        if (btnDoc && btnNotes) {
            if (mode === 'document') {
                btnDoc.classList.add('active');
                btnNotes.classList.remove('active');
            } else {
                btnDoc.classList.remove('active');
                btnNotes.classList.add('active');
            }
        }
        this.renderSlide(this.currentSlide, this.totalSlides, this.slidesCache[this.currentSlide] || this.lastSlideData);
        this.updateSlideNavButtons();
    }

    renderSlide(current, total, slideData, direction = 'next') {
        const counterEl = document.getElementById('student-slide-counter');
        if (counterEl) counterEl.textContent = `Slide ${current} / ${total}`;

        const progressEl = document.getElementById('student-slide-progress');
        if (progressEl) progressEl.style.width = `${Math.round((current / total) * 100)}%`;

        const titleEl = document.getElementById('student-slide-title');
        const bodyEl = document.getElementById('student-slide-content');

        const activeData = slideData || this.slidesCache[current] || this.lastSlideData;
        if (activeData) {
            if (titleEl) titleEl.textContent = activeData.title || `Slide ${current} of ${total}`;
            if (bodyEl) bodyEl.textContent = activeData.content_text || `Viewing slide ${current} of ${total}.`;
        } else {
            if (titleEl) titleEl.textContent = `Slide ${current} of ${total}`;
            if (bodyEl) bodyEl.textContent = `Presentation: ${this.filePath ? this.filePath.split('/').pop() : 'Live Classroom'} (Slide ${current} / ${total})`;
        }

        // Synchronize embedded presentation deck
        const docWrapper = document.getElementById('student-doc-wrapper');
        const textWrapper = document.getElementById('student-text-slide-wrapper');
        const toggleGroup = document.getElementById('studentViewModeToggle');
        const stage = document.getElementById('student-slide-stage-card');
        const badge = document.getElementById('student-deck-badge');
        const openTabBtn = document.getElementById('btn-student-open-doc');

        const isPdf = this.filePath && (this.filePath.toLowerCase().endsWith('.pdf') || (this.fileType && this.fileType.includes('pdf')));

        if (isPdf && docWrapper) {
            if (toggleGroup) toggleGroup.style.display = 'inline-flex';
            if (badge) {
                const fName = this.filePath.split('/').pop();
                badge.innerHTML = `<i class="bi bi-file-earmark-pdf text-danger me-1"></i>${fName}`;
            }
            if (openTabBtn) {
                openTabBtn.href = `/edu/${this.filePath}`;
                openTabBtn.style.display = 'inline-block';
            }

            if (this.stageMode === 'notes') {
                docWrapper.style.display = 'none';
                if (textWrapper) textWrapper.style.display = 'block';
                if (stage) {
                    stage.classList.remove('has-doc-view');
                    stage.style.padding = '2.5rem';
                    stage.style.justifyContent = 'center';
                }
            } else {
                docWrapper.style.display = 'flex';
                if (textWrapper) textWrapper.style.display = 'none';
                if (stage) {
                    stage.classList.add('has-doc-view');
                    stage.style.padding = '1.25rem';
                    stage.style.justifyContent = 'flex-start';
                }

                if (!this.pdfDoc || this.currentLoadedFilePath !== this.filePath) {
                    this.loadPdfDocument(this.filePath).then(success => {
                        if (success) {
                            this.renderPdfSlide(current, direction);
                        }
                    });
                } else {
                    this.renderPdfSlide(current, direction);
                }
            }
        } else {
            if (toggleGroup) toggleGroup.style.display = 'none';
            if (openTabBtn) openTabBtn.style.display = 'none';
            if (docWrapper) docWrapper.style.display = 'none';
            if (textWrapper) textWrapper.style.display = 'block';
            if (stage) {
                stage.classList.remove('has-doc-view');
                stage.style.padding = '2.5rem';
                stage.style.justifyContent = 'center';
            }
        }
    }

    // ------------------------------------------------------------------------
    // PDF.js Slide Presentation Engine (Slide Movement & Smooth Transitions)
    // ------------------------------------------------------------------------
    async loadPdfDocument(filePath) {
        if (!window.pdfjsLib) {
            console.warn('PDF.js library is not available in window.pdfjsLib');
            return false;
        }
        if (this.currentLoadedFilePath === filePath && this.pdfDoc) {
            return true;
        }

        const loader = document.getElementById('student-slide-render-loading');
        if (loader) loader.style.display = 'flex';

        try {
            const pdfUrl = filePath.startsWith('/') || filePath.startsWith('http') ? filePath : `/edu/${filePath}`;
            const loadingTask = window.pdfjsLib.getDocument({
                url: pdfUrl,
                cMapUrl: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/cmaps/',
                cMapPacked: true
            });

            this.pdfDoc = await loadingTask.promise;
            this.currentLoadedFilePath = filePath;
            this.totalSlides = this.pdfDoc.numPages;

            if (loader) loader.style.display = 'none';
            return true;
        } catch (err) {
            console.error('Failed to load PDF document for student presentation:', err);
            if (loader) loader.style.display = 'none';
            return false;
        }
    }

    async renderPdfSlide(pageNum, direction = 'next') {
        if (!this.pdfDoc) return;
        const canvas = document.getElementById('student-slide-canvas');
        const container = document.getElementById('student-slide-frame-container');
        if (!canvas || !container) return;

        if (this.isRenderingPage) {
            this.pendingPageNum = pageNum;
            this.pendingDirection = direction;
            return;
        }
        this.isRenderingPage = true;

        const loader = document.getElementById('student-slide-render-loading');
        if (loader) loader.style.display = 'flex';

        try {
            const page = await this.pdfDoc.getPage(pageNum);

            // Responsive dimensions matching actual stage container (only use 100vh when stage itself is fullscreen)
            const fsEl = document.fullscreenElement || document.webkitFullscreenElement;
            const stageEl = document.querySelector('.classroom-theatre-stage');
            const isStageFs = !!(fsEl && stageEl && fsEl === stageEl);
            const stageWrapper = document.getElementById('student-doc-wrapper');
            let availWidth;
            let availHeight;

            if (isStageFs) {
                availWidth = window.innerWidth - 32;
                availHeight = window.innerHeight - 130;
            } else {
                const wrapperW = (stageWrapper && stageWrapper.clientWidth > 0) ? stageWrapper.clientWidth : (window.innerWidth - 48);
                const wrapperH = (stageWrapper && stageWrapper.clientHeight > 0) ? stageWrapper.clientHeight : (window.innerHeight * 0.52);
                availWidth = Math.max(260, wrapperW - 28);
                availHeight = Math.max(180, wrapperH - 32);
            }

            const unscaledViewport = page.getViewport({ scale: 1.0 });
            const scaleX = availWidth / unscaledViewport.width;
            const scaleY = availHeight / unscaledViewport.height;
            const fitScale = Math.min(scaleX, scaleY);

            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const viewport = page.getViewport({ scale: fitScale });

            const scaledW = Math.floor(viewport.width);
            const scaledH = Math.floor(viewport.height);

            canvas.width = Math.floor(viewport.width * dpr);
            canvas.height = Math.floor(viewport.height * dpr);
            canvas.style.width = `${scaledW}px`;
            canvas.style.height = `${scaledH}px`;

            // Explicitly sync container to slide frame and center it horizontally
            container.style.width = `${scaledW}px`;
            container.style.height = `${scaledH}px`;
            container.style.margin = '0 auto';

            const ctx = canvas.getContext('2d');
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            const renderContext = {
                canvasContext: ctx,
                viewport: viewport
            };

            await page.render(renderContext).promise;

            // Trigger Smooth Slide Move Animation (Slide In Left/Right)
            if (direction !== 'none') {
                container.classList.remove('slide-move-next', 'slide-move-prev');
                void container.offsetWidth; // Force reflow to restart CSS animation
                container.classList.add(direction === 'prev' ? 'slide-move-prev' : 'slide-move-next');
            }

            // Synchronize the Whiteboard overlay canvas size with the slide
            this.syncWhiteboardOverlay(viewport.width, viewport.height);

        } catch (err) {
            console.error('Error rendering student PDF slide page:', err);
        } finally {
            if (loader) loader.style.display = 'none';
            this.isRenderingPage = false;

            if (this.pendingPageNum !== null) {
                const nextP = this.pendingPageNum;
                const nextD = this.pendingDirection;
                this.pendingPageNum = null;
                this.pendingDirection = null;
                this.renderPdfSlide(nextP, nextD);
            }
        }
    }

    syncWhiteboardOverlay(width, height) {
        const wb = document.getElementById('studentWhiteboardCanvas');
        if (wb) {
            wb.width = width;
            wb.height = height;
            wb.style.width = `${width}px`;
            wb.style.height = `${height}px`;
            this.canvas = wb;
            this.ctx = wb.getContext('2d');
        }
    }

    toggleFullscreen() {
        const elem = document.querySelector('.classroom-theatre-stage') || document.getElementById('student-theatre-container');
        if (!elem) return;
        if (!document.fullscreenElement && !document.webkitFullscreenElement) {
            if (elem.requestFullscreen) {
                elem.requestFullscreen().catch(err => console.warn('Fullscreen request failed:', err));
            } else if (elem.webkitRequestFullscreen) {
                elem.webkitRequestFullscreen();
            }
        } else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
            } else if (document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            }
        }
    }

    // 2. Collaborative Whiteboard Drawing
    startDraw(e) {
        if (!this.canDraw) return;
        this.isDrawing = true;
        const rect = this.canvas.getBoundingClientRect();
        this.prevX = (e.clientX - rect.left) * (this.canvas.width / rect.width);
        this.prevY = (e.clientY - rect.top) * (this.canvas.height / rect.height);
    }

    draw(e) {
        if (!this.isDrawing || !this.canDraw) return;
        const rect = this.canvas.getBoundingClientRect();
        const currX = (e.clientX - rect.left) * (this.canvas.width / rect.width);
        const currY = (e.clientY - rect.top) * (this.canvas.height / rect.height);

        this.ctx.beginPath();
        this.ctx.moveTo(this.prevX, this.prevY);
        this.ctx.lineTo(currX, currY);
        this.ctx.strokeStyle = this.wbColor;
        this.ctx.lineWidth = this.wbSize;
        this.ctx.lineCap = 'round';
        this.ctx.stroke();

        EduSync.api('/edu/api/classroom/whiteboard.php', 'POST', {
            session_id: this.sessionId,
            action: 'stroke',
            stroke: {
                prevX: this.prevX / this.canvas.width,
                prevY: this.prevY / this.canvas.height,
                currX: currX / this.canvas.width,
                currY: currY / this.canvas.height,
                color: this.wbColor,
                size: this.wbSize,
                tool: 'pen'
            }
        });

        this.prevX = currX;
        this.prevY = currY;
    }

    stopDraw() {
        this.isDrawing = false;
    }

    renderStroke(stroke) {
        if (!this.ctx || !this.canvas) return;
        const pX = stroke.prevX * this.canvas.width;
        const pY = stroke.prevY * this.canvas.height;
        const cX = stroke.currX * this.canvas.width;
        const cY = stroke.currY * this.canvas.height;

        this.ctx.beginPath();
        this.ctx.moveTo(pX, pY);
        this.ctx.lineTo(cX, cY);
        this.ctx.strokeStyle = stroke.color || '#4f46e5';
        this.ctx.lineWidth = stroke.size || 3;
        this.ctx.lineCap = 'round';
        this.ctx.stroke();
    }

    clearCanvas() {
        if (this.ctx && this.canvas) {
            this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
        }
    }

    // 3. Doubts & Questions Feed
    async loadQuestions() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/questions.php?session_id=${this.sessionId}`);
            const listEl = document.getElementById('student-questions-list');
            if (res.success && Array.isArray(res.data.questions) && listEl) {
                if (res.data.questions.length === 0) {
                    listEl.innerHTML = `<div class="text-center py-4 text-muted small">No doubts asked yet. Have a question? Ask your instructor below.</div>`;
                    return;
                }

                listEl.innerHTML = res.data.questions.map(q => `
                    <div class="question-item-card ${q.is_pinned ? 'pinned' : ''}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="badge ${q.is_anonymous ? 'bg-secondary' : 'bg-primary'} badge-sm me-1">${q.author_name}</span>
                                ${q.is_pinned ? '<span class="badge bg-danger badge-sm"><i class="bi bi-pin-angle-fill me-1"></i>Pinned</span>' : ''}
                                <small class="text-muted ms-1">${q.created_at}</small>
                            </div>
                            <button class="upvote-badge-btn ${q.user_voted ? 'voted' : ''}" 
                                    onclick="window.studentClassroom.upvoteQuestion(${q.id}, this)">
                                <i class="bi bi-hand-thumbs-up-fill me-1"></i><span class="count">${q.upvotes}</span>
                            </button>
                        </div>
                        <p class="mb-2 text-dark small fw-medium">${q.question_text}</p>
                        ${q.is_answered ? `
                            <div class="p-2 bg-success bg-opacity-10 rounded border border-success border-opacity-25 small text-success">
                                <strong><i class="bi bi-check-circle-fill me-1"></i>Instructor:</strong> ${q.answer_text}
                            </div>
                        ` : ''}
                    </div>
                `).join('');
            }
        } catch (err) {
            console.error('Error loading questions:', err);
        }
    }

    async submitQuestion() {
        const textEl = document.getElementById('student-question-input');
        const anonEl = document.getElementById('student-question-anon');
        const text = textEl?.value.trim();
        const isAnon = anonEl?.checked || false;

        if (!text) {
            EduSync.toast('Please enter your question text', 'warning');
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/classroom/questions.php', 'POST', {
                session_id: this.sessionId,
                action: 'ask',
                question_text: text,
                is_anonymous: isAnon
            });
            if (res.success) {
                EduSync.toast('Question submitted to instructor!', 'success');
                textEl.value = '';
                bootstrap.Modal.getInstance(document.getElementById('askQuestionModal'))?.hide();
                this.loadQuestions();
            }
        } catch (err) {
            EduSync.toast('Failed to submit question: ' + err.message, 'danger');
        }
    }

    async upvoteQuestion(qId, btnEl) {
        try {
            const res = await EduSync.api('/edu/api/classroom/questions.php', 'POST', {
                session_id: this.sessionId,
                action: 'upvote',
                question_id: qId
            });
            if (res.success && res.data) {
                btnEl.classList.add('voted');
                const countSpan = btnEl.querySelector('.count');
                if (countSpan) countSpan.textContent = res.data.upvotes;
            }
        } catch (err) {
            EduSync.toast('Already voted', 'info');
        }
    }

    // 4. Live Polls & Quizzes
    showPollModal(poll) {
        this.currentPollId = poll.id;
        const modalEl = document.getElementById('studentLivePollModal');
        if (!modalEl) return;

        document.getElementById('poll-modal-question').textContent = poll.question;
        const optContainer = document.getElementById('poll-modal-options');

        if (optContainer && Array.isArray(poll.options)) {
            optContainer.innerHTML = poll.options.map((opt, idx) => `
                <div class="form-check p-3 border rounded mb-2 bg-light hover-lift">
                    <input class="form-check-input ms-0 me-2" type="radio" name="poll_option_choice" id="opt-${opt.id}" value="${opt.id}" required>
                    <label class="form-check-label fw-semibold text-dark w-100" for="opt-${opt.id}">
                        ${opt.text}
                    </label>
                </div>
            `).join('');
        }

        const modal = new bootstrap.Modal(modalEl);
        modal.show();

        // Start local countdown
        if (poll.timer_seconds) {
            let left = poll.timer_seconds;
            const bar = document.getElementById('student-poll-timer-bar');
            if (bar) {
                const t = setInterval(() => {
                    left--;
                    const pct = Math.max(0, (left / poll.timer_seconds) * 100);
                    bar.style.width = `${pct}%`;
                    if (left <= 0) {
                        clearInterval(t);
                    }
                }, 1000);
            }
        }
    }

    async submitPollVote() {
        const selected = document.querySelector('input[name="poll_option_choice"]:checked');
        if (!selected) {
            EduSync.toast('Please select an option to submit', 'warning');
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/classroom/polls.php', 'POST', {
                session_id: this.sessionId,
                action: 'vote',
                poll_id: this.currentPollId,
                option_id: parseInt(selected.value, 10)
            });
            if (res.success) {
                EduSync.toast('Your answer has been recorded!', 'success');
                bootstrap.Modal.getInstance(document.getElementById('studentLivePollModal'))?.hide();
            }
        } catch (err) {
            EduSync.toast(err.message || 'Error recording vote', 'danger');
        }
    }

    renderPollResults(payload) {
        // Show results notification
        EduSync.toast('Poll has ended! Check the results breakdown.', 'info');
    }

    updatePollPercentages(options) {
        // Real-time percentages update if results modal is open
    }

    // 5. Raise Hand & Emoji Reactions
    async toggleRaiseHand() {
        this.isHandRaised = !this.isHandRaised;
        try {
            const res = await EduSync.api('/edu/api/classroom/raise-hand.php', 'POST', {
                session_id: this.sessionId,
                raised: this.isHandRaised
            });
            if (res.success) {
                const handBtn = document.getElementById('btn-raise-hand');
                if (this.isHandRaised) {
                    handBtn.className = 'btn btn-warning btn-sm px-3 fw-bold';
                    handBtn.innerHTML = '<i class="bi bi-hand-thumbs-up-fill me-1"></i>Hand Raised';
                    EduSync.toast('Hand raised. Instructor has been notified.', 'warning');
                } else {
                    handBtn.className = 'btn btn-outline-light btn-sm px-3';
                    handBtn.innerHTML = '<i class="bi bi-hand-index-thumb me-1"></i>Raise Hand';
                    EduSync.toast('Hand lowered.', 'info');
                }
            }
        } catch (err) {
            EduSync.toast('Error toggling hand: ' + err.message, 'danger');
        }
    }

    async sendReaction(emoji) {
        this.showFloatingReaction(emoji);
        try {
            await EduSync.api('/edu/api/classroom/reaction.php', 'POST', {
                session_id: this.sessionId,
                emoji: emoji
            });
        } catch (err) {
            console.error('Reaction dispatch error:', err);
        }
    }

    showFloatingReaction(emoji) {
        const container = document.getElementById('student-floating-reactions-box');
        if (!container) return;

        const el = document.createElement('div');
        el.className = 'floating-reaction-item';
        el.textContent = emoji;
        el.style.left = `${Math.floor(Math.random() * 60)}px`;
        container.appendChild(el);

        setTimeout(() => el.remove(), 2900);
    }

    // 6. Real-Time Chat
    async loadChatMessages() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/chat.php?session_id=${this.sessionId}`);
            const feed = document.getElementById('student-chat-feed');
            if (res.success && Array.isArray(res.data.messages) && feed) {
                feed.innerHTML = res.data.messages.map(m => this.renderChatHtml(m)).join('');
                feed.scrollTop = feed.scrollHeight;
            }
        } catch (err) {
            console.error('Error loading chat:', err);
        }
    }

    appendChatMessage(m) {
        const feed = document.getElementById('student-chat-feed');
        if (feed) {
            feed.insertAdjacentHTML('beforeend', this.renderChatHtml(m));
            feed.scrollTop = feed.scrollHeight;
        }
    }

    renderChatHtml(m) {
        const isFaculty = m.user_role === 'Faculty';
        return `
            <div class="chat-message-bubble ${isFaculty ? 'chat-faculty' : 'chat-student'}">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <strong class="${isFaculty ? 'text-primary' : 'text-dark'} small">${m.user_name} ${isFaculty ? '<span class="badge bg-primary badge-sm ms-1">Instructor</span>' : ''}</strong>
                    <small class="text-muted" style="font-size:0.7rem;">${m.created_at}</small>
                </div>
                <div>${m.message}</div>
            </div>
        `;
    }

    async sendChatMessage(e) {
        e.preventDefault();
        const input = document.getElementById('student-chat-input');
        const text = input.value.trim();
        if (!text) return;

        try {
            const res = await EduSync.api('/edu/api/classroom/chat.php', 'POST', {
                session_id: this.sessionId,
                message: text
            });
            if (res.success) {
                input.value = '';
                this.loadChatMessages();
            }
        } catch (err) {
            EduSync.toast(err.message || 'Chat error', 'danger');
        }
    }

    // 7. Resources & Whiteboard Gallery
    async loadResources() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/resources.php?session_id=${this.sessionId}`);
            const listEl = document.getElementById('student-resources-list');
            if (res.success && Array.isArray(res.data.resources) && listEl) {
                if (res.data.resources.length === 0) {
                    listEl.innerHTML = `<div class="text-center py-4 text-muted small">No class materials or notes uploaded yet.</div>`;
                    return;
                }
                listEl.innerHTML = res.data.resources.map(r => `
                    <div class="p-2 mb-2 bg-light rounded border d-flex justify-content-between align-items-center">
                        <div>
                            <i class="bi bi-file-earmark-arrow-down text-primary me-2"></i>
                            <strong class="small text-dark">${r.title}</strong>
                            <small class="text-muted d-block">${r.created_at}</small>
                        </div>
                        <a href="/edu/${r.file_path}" target="_blank" class="btn btn-sm btn-outline-primary" download>
                            <i class="bi bi-download"></i>
                        </a>
                    </div>
                `).join('');
            }
        } catch (err) {
            console.error('Error loading resources:', err);
        }
    }

    // 8. Session Ended Handler
    triggerSessionEnded() {
        this.hasEnded = true;
        clearInterval(this.pollInterval);
        clearInterval(this.durationInterval);

        const theatre = document.getElementById('student-theatre-container');
        if (theatre) {
            theatre.innerHTML = `
                <div class="card card-custom p-5 text-center my-4 border-0 shadow-lg" style="background: linear-gradient(135deg, #1e1b4b 0%, #0f172a 100%); color: #fff;">
                    <div class="mb-3 text-warning">
                        <i class="bi bi-mortarboard-fill" style="font-size: 4rem;"></i>
                    </div>
                    <h2 class="fw-bold mb-2 text-white" style="color: #ffffff !important;">Classroom Session Ended</h2>
                    <p class="text-light text-opacity-80 mb-4" style="max-width: 500px; margin: 0 auto;">
                        The instructor has officially concluded today's interactive classroom lecture. Further interactions are disabled.
                    </p>
                    <div class="d-flex justify-content-center gap-3">
                        <a href="/edu/student/attendance.php" class="btn btn-primary px-4 py-2 fw-semibold text-decoration-none">
                            <i class="bi bi-calendar-check me-1"></i>View Attendance
                        </a>
                        <a href="/edu/student/dashboard.php" class="btn btn-outline-light px-4 py-2 text-decoration-none">
                            <i class="bi bi-house-door me-1"></i>Return to Dashboard
                        </a>
                    </div>
                </div>
            `;
        }
    }

    triggerParticipationTerminated(data = {}) {
        this.hasEnded = true;
        clearInterval(this.pollInterval);
        clearInterval(this.durationInterval);

        const gate = document.getElementById('fullscreen-entry-gate');
        if (gate) gate.classList.add('d-none');

        const vCount = data.violation_count ?? 0;
        const maxV = data.max_violations ?? 3;
        const reason = data.exit_reason || (vCount >= maxV ? 'MAX_VIOLATIONS' : 'ENDED');
        const msg = data.warning_message || (
            vCount >= maxV
                ? `Warning ${vCount}/${maxV}: Maximum violations reached. Your live classroom participation has been automatically ended.`
                : 'Your live classroom participation has ended.'
        );

        const theatre = document.getElementById('student-theatre-container');
        if (theatre) {
            theatre.innerHTML = `
                <div id="classroom-terminated-view" class="card card-custom p-5 text-center my-4 border-0 shadow-lg" style="background: linear-gradient(135deg, #450a0a 0%, #0f172a 100%); color: #fff;">
                    <div class="mb-3 text-danger">
                        <i class="bi bi-shield-x" style="font-size: 4rem;"></i>
                    </div>
                    <h2 class="fw-bold mb-2 text-white" style="color: #ffffff !important;">Live Classroom Participation Ended</h2>
                    <p class="text-light text-opacity-90 mb-3" style="max-width: 540px; margin: 0 auto;">
                        ${msg}
                    </p>
                    <div class="d-flex justify-content-center flex-wrap gap-2 mb-4">
                        <span class="badge ${vCount >= maxV ? 'bg-danger' : 'bg-success'} px-3 py-2 font-mono">Violations: ${vCount}/${maxV}</span>
                        <span class="badge bg-secondary px-3 py-2 font-mono">Reason: ${reason}</span>
                    </div>
                    <div class="d-flex justify-content-center flex-wrap gap-3">
                        <a href="/edu/student/dashboard.php" class="btn btn-primary px-4 py-2 fw-semibold text-decoration-none">
                            <i class="bi bi-house-door me-1"></i>Return to Dashboard
                        </a>
                        <a href="/edu/student/join-classroom.php" class="btn btn-outline-light px-4 py-2 text-decoration-none">
                            <i class="bi bi-arrow-left me-1"></i>Back to Join Classroom
                        </a>
                    </div>
                </div>
            `;
        }
    }
}
