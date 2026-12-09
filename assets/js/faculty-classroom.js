/**
 * EduSync Faculty Advanced Interactive Classroom Controller
 * Handles Slide Sync, Digital Whiteboard, Live Polls, Doubts, Chat, Participants, WebRTC, and Attendance Hub
 */

class FacultyInteractiveClassroom {
    constructor(sessionId, sessionCode) {
        this.sessionId = sessionId;
        this.sessionCode = sessionCode;
        this.currentSlide = 1;
        this.totalSlides = 1;
        this.lastEventId = 0;
        this.pollInterval = null;
        this.durationInterval = null;
        this.durationSeconds = 0;
        this.isWhiteboardMode = false;
        this.zoomLevel = 1.0;

        // Whiteboard Tool State
        this.wbTool = 'pen'; // 'pen', 'highlighter', 'eraser', 'line', 'rect', 'circle', 'text'
        this.wbColor = '#010108ff';
        this.wbSize = 3;
        this.isDrawing = false;
        this.wbHistory = [];
        this.wbRedo = [];

        this.filePath = '';
        this.fileName = '';
        this.fileType = '';
        this.stageMode = 'document';

        // PDF.js Slide Presentation Engine State
        this.pdfDoc = null;
        this.currentLoadedFilePath = '';
        this.isRenderingPage = false;
        this.pendingPageNum = null;
        this.pendingDirection = null;
        this.slideMoveDirection = 'next';

        // WebRTC Screen Share
        this.screenStream = null;
    }

    init() {
        this.initWhiteboardCanvas();
        this.initPresentationKeyboardShortcuts();
        this.loadSessionState();
        this.loadSlidesDrawer();
        this.loadQuestions();
        this.loadChatMessages();
        this.loadParticipants();
        this.loadResources();
        this.startEventLoop();
        this.startDurationTimer();
        this.renderJoinQR();
    }

    initPresentationKeyboardShortcuts() {
        window.addEventListener('keydown', (e) => {
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
            if (e.key === 'ArrowRight' || e.key === 'PageDown' || e.key === ' ' || e.key === 'n') {
                e.preventDefault();
                this.changeSlide('next');
            } else if (e.key === 'ArrowLeft' || e.key === 'PageUp' || e.key === 'p') {
                e.preventDefault();
                this.changeSlide('prev');
            } else if (e.key === 'Home') {
                e.preventDefault();
                this.changeSlide('first');
            } else if (e.key === 'End') {
                e.preventDefault();
                this.changeSlide('last');
            }
        });

        let resizeTimer = null;
        const handleScreenChange = () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                if (this.pdfDoc && this.currentSlide) {
                    this.renderPdfSlide(this.currentSlide, 'none');
                }
            }, 120);
        };
        window.addEventListener('resize', handleScreenChange);
        document.addEventListener('fullscreenchange', handleScreenChange);
        document.addEventListener('webkitfullscreenchange', handleScreenChange);
    }

    // 1. Session State & Event Polling Loop
    startEventLoop() {
        // Fast polling fallback for events
        this.pollInterval = setInterval(() => {
            this.pollEvents();
        }, 1500);
    }

    async pollEvents() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/events.php?session_id=${this.sessionId}&last_event_id=${this.lastEventId}`);
            if (res.success && res.data) {
                const data = res.data;
                this.lastEventId = data.last_event_id;

                // Update Telemetry Counters
                const pCountEl = document.getElementById('connected-students-count');
                if (pCountEl) pCountEl.textContent = data.participants;

                const hCountEl = document.getElementById('hands-raised-count');
                if (hCountEl) {
                    hCountEl.textContent = data.hands_raised;
                    hCountEl.closest('.badge-hand').style.display = data.hands_raised > 0 ? 'inline-flex' : 'none';
                }

                // Telemetry checks for live presentation deck sync
                if (data.file_path && data.file_path !== this.filePath) {
                    this.filePath = data.file_path;
                    this.totalSlides = data.total_slides || this.totalSlides;
                    if (data.title) {
                        const titleHeader = document.querySelector('.classroom-telemetry-bar h3');
                        if (titleHeader) titleHeader.textContent = data.title;
                    }
                    this.renderSlideContent(this.currentSlide, this.totalSlides, null);
                    this.loadSlidesDrawer();
                }

                // Process Any Incoming Real-time Events
                if (Array.isArray(data.events)) {
                    for (const ev of data.events) {
                        this.handleRealtimeEvent(ev);
                    }
                }
            }
        } catch (err) {
            console.error('Classroom event loop error:', err);
        }
    }

    handleRealtimeEvent(ev) {
        switch (ev.event_type) {
            case 'deck_switched':
                if (ev.payload) {
                    this.presentationId = ev.payload.presentation_id;
                    this.filePath = ev.payload.file_path || '';
                    this.fileName = ev.payload.file_name || '';
                    this.fileType = ev.payload.file_type || '';
                    this.totalSlides = ev.payload.total_slides || 1;
                    this.currentSlide = 1;
                    const titleHeader = document.querySelector('.classroom-telemetry-bar h3');
                    if (titleHeader) titleHeader.textContent = ev.payload.title;
                    this.renderSlideContent(1, this.totalSlides, null);
                    this.loadSlidesDrawer();
                    EduSync.toast(`Live presentation switched to "${ev.payload.title}"`, 'info');
                }
                break;
            case 'new_question':
                this.loadQuestions();
                EduSync.toast('New student doubt received', 'info');
                break;
            case 'new_chat_message':
                this.appendChatMessage(ev.payload);
                break;
            case 'poll_vote_update':
                this.updateLivePollResults(ev.payload);
                break;
            case 'raise_hand':
                this.loadParticipants();
                EduSync.toast('A student raised their hand 🙋', 'warning');
                break;
            case 'reaction':
                this.showFloatingReaction(ev.payload.emoji);
                break;
            case 'whiteboard_draw':
                if (this.isWhiteboardMode) {
                    this.renderRemoteStroke(ev.payload);
                }
                break;
        }
    }

    async loadSessionState() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/state.php?session_id=${this.sessionId}`);
            if (res.success && res.data) {
                const s = res.data;
                this.currentSlide = s.current_slide;
                this.totalSlides = s.total_slides;
                this.filePath = s.file_path || '';
                this.fileName = s.file_name || '';
                this.fileType = s.file_type || '';
                this.durationSeconds = s.duration_seconds || 0;
                if (s.last_event_id && this.lastEventId === 0) {
                    this.lastEventId = s.last_event_id;
                }

                this.renderSlideContent(s.current_slide, s.total_slides, s.current_slide_data);
                this.updateStatusBadge(s.status);

                if (s.active_poll) {
                    this.renderActivePollCard(s.active_poll);
                }
            }
        } catch (err) {
            console.error('Error loading session state:', err);
        }
    }

    setStageMode(mode) {
        this.stageMode = mode;
        const btnDoc = document.getElementById('btn-mode-doc');
        const btnNotes = document.getElementById('btn-mode-notes');
        if (btnDoc && btnNotes) {
            if (mode === 'document') {
                btnDoc.classList.add('active');
                btnNotes.classList.remove('active');
            } else {
                btnDoc.classList.remove('active');
                btnNotes.classList.add('active');
            }
        }
        this.renderSlideContent(this.currentSlide, this.totalSlides, null);
    }

    startDurationTimer() {
        this.durationInterval = setInterval(() => {
            this.durationSeconds++;
            const mins = String(Math.floor(this.durationSeconds / 60)).padStart(2, '0');
            const secs = String(this.durationSeconds % 60).padStart(2, '0');
            const timerEl = document.getElementById('session-duration-timer');
            if (timerEl) timerEl.textContent = `${mins}:${secs}`;
        }, 1000);
    }

    updateStatusBadge(status) {
        const badge = document.getElementById('session-status-badge');
        if (!badge) return;

        if (status === 'paused') {
            badge.className = 'badge bg-warning text-dark px-3 py-2 fw-semibold';
            badge.innerHTML = '<i class="bi bi-pause-circle-fill me-1"></i>Session Paused';
        } else if (status === 'active') {
            badge.className = 'badge bg-success px-3 py-2 fw-semibold d-inline-flex align-items-center gap-1';
            badge.innerHTML = '<span class="pulse-beacon pulse-beacon-success"></span>Live Broadcasting';
        } else {
            badge.className = 'badge bg-secondary px-3 py-2 fw-semibold';
            badge.innerHTML = 'Session Ended';
        }
    }

    // 2. Slide Navigation & Presentation Controls
    async changeSlide(action, targetSlide = null) {
        let direction = 'next';
        if (action === 'prev' || action === 'first') {
            direction = 'prev';
        } else if (action === 'goto' && targetSlide !== null) {
            direction = parseInt(targetSlide, 10) < this.currentSlide ? 'prev' : 'next';
        }

        try {
            const res = await EduSync.api('/edu/api/classroom/slide.php', 'POST', {
                session_id: this.sessionId,
                action: action,
                target_slide: targetSlide
            });
            if (res.success && res.data) {
                const prevSlide = this.currentSlide;
                this.currentSlide = res.data.current_slide;
                this.totalSlides = res.data.total_slides;
                direction = this.currentSlide < prevSlide ? 'prev' : 'next';

                this.renderSlideContent(this.currentSlide, this.totalSlides, res.data.current_slide_data, direction);
                this.clearWhiteboardCanvas(false);
                this.updateActiveThumbnail(this.currentSlide);
            }
        } catch (err) {
            EduSync.toast('Slide navigation failed: ' + err.message, 'danger');
        }
    }

    renderSlideContent(current, total, slideData, direction = 'next') {
        const counterEl = document.getElementById('slide-counter-badge');
        if (counterEl) counterEl.textContent = `Slide ${current} / ${total}`;

        const progressEl = document.getElementById('slide-progress-bar');
        if (progressEl) progressEl.style.width = `${Math.round((current / total) * 100)}%`;

        const titleEl = document.getElementById('active-slide-title');
        const bodyEl = document.getElementById('active-slide-content');
        const notesEl = document.getElementById('active-slide-notes');

        if (slideData) {
            if (titleEl) titleEl.textContent = slideData.title || `Slide ${current}`;
            if (bodyEl) bodyEl.textContent = slideData.content_text || '';
            if (notesEl) notesEl.textContent = slideData.notes || 'No instructor notes for this slide.';
        }

        const jumpSelect = document.getElementById('jump-slide-select');
        if (jumpSelect) jumpSelect.value = current;

        // Synchronize presentation viewer
        const docWrapper = document.getElementById('classroom-doc-wrapper');
        const textWrapper = document.getElementById('classroom-text-slide-wrapper');
        const toggleGroup = document.getElementById('viewModeToggleGroup');
        const stage = document.getElementById('slide-stage-card');
        const badge = document.getElementById('active-deck-name-badge');
        const openTabBtn = document.getElementById('btn-open-doc-tab');

        const isPdf = this.filePath && (this.filePath.toLowerCase().endsWith('.pdf') || (this.fileType && this.fileType.includes('pdf')));

        if (isPdf && docWrapper) {
            if (toggleGroup) toggleGroup.style.display = 'inline-flex';
            if (badge && this.fileName) {
                badge.innerHTML = `<i class="bi bi-file-earmark-pdf text-danger me-1"></i>${this.fileName}`;
            }
            if (openTabBtn) {
                openTabBtn.href = `/edu/${this.filePath}`;
                openTabBtn.style.display = 'inline-block';
            }

            const notesCard = document.getElementById('classroom-notes-card');
            if (this.stageMode === 'notes') {
                docWrapper.style.display = 'none';
                if (textWrapper) textWrapper.style.display = 'block';
                if (notesCard) notesCard.style.display = 'block';
                if (stage) {
                    stage.classList.remove('has-doc-view');
                    stage.style.padding = '2.5rem';
                    stage.style.justifyContent = 'center';
                }
            } else {
                docWrapper.style.display = 'flex';
                if (textWrapper) textWrapper.style.display = 'none';
                if (notesCard) notesCard.style.display = 'none';
                if (stage) {
                    stage.classList.add('has-doc-view');
                    stage.style.padding = '0.75rem';
                    stage.style.justifyContent = 'flex-start';
                }

                // Load PDF and render current slide with slide move transition
                this.loadPdfDocument(this.filePath).then(loaded => {
                    if (loaded) {
                        this.renderPdfSlide(current, direction);
                    }
                });
            }
        } else {
            if (toggleGroup) toggleGroup.style.display = 'none';
            if (openTabBtn) openTabBtn.style.display = 'none';
            if (docWrapper) docWrapper.style.display = 'none';
            if (textWrapper) textWrapper.style.display = 'block';
            const notesCard = document.getElementById('classroom-notes-card');
            if (notesCard) notesCard.style.display = 'block';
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

        const loader = document.getElementById('slide-render-loading');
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

            // Generate live thumbnail previews in the drawer
            this.renderPdfThumbnails();

            return true;
        } catch (err) {
            console.error('Failed to load PDF document for presentation:', err);
            if (loader) loader.style.display = 'none';
            return false;
        }
    }

    async renderPdfSlide(pageNum, direction = 'next') {
        if (!this.pdfDoc) return;
        const canvas = document.getElementById('classroom-slide-canvas');
        const container = document.getElementById('slide-frame-container');
        if (!canvas || !container) return;

        if (this.isRenderingPage) {
            this.pendingPageNum = pageNum;
            this.pendingDirection = direction;
            return;
        }
        this.isRenderingPage = true;

        const loader = document.getElementById('slide-render-loading');
        if (loader) loader.style.display = 'flex';

        try {
            const page = await this.pdfDoc.getPage(pageNum);

            // Responsive dimensions matching actual stage container (works in both normal & fullscreen)
            const stageWrapper = document.getElementById('classroom-doc-wrapper');
            const wrapperW = (stageWrapper && stageWrapper.clientWidth > 0) ? stageWrapper.clientWidth : (window.innerWidth - 64);
            const wrapperH = (stageWrapper && stageWrapper.clientHeight > 0) ? stageWrapper.clientHeight : (window.innerHeight * 0.48);
            const availWidth = Math.max(260, wrapperW - 28);
            const availHeight = Math.max(180, wrapperH - 28);

            const unscaledViewport = page.getViewport({ scale: 1.0 });
            const scaleX = availWidth / unscaledViewport.width;
            const scaleY = availHeight / unscaledViewport.height;
            const fitScale = Math.min(scaleX, scaleY) * (this.zoomScale || 1.0);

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
            this.syncWhiteboardOverlay(scaledW, scaledH);

        } catch (err) {
            console.error('Error rendering PDF slide page:', err);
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
        const wb = document.getElementById('whiteboardCanvas');
        if (wb) {
            wb.width = width;
            wb.height = height;
            wb.style.width = `${width}px`;
            wb.style.height = `${height}px`;
            this.canvas = wb;
            this.ctx = wb.getContext('2d');
        }
    }

    toggleZoom(dir) {
        if (!this.zoomScale) this.zoomScale = 1.0;
        if (dir === 'in') {
            this.zoomScale = Math.min(2.0, this.zoomScale + 0.15);
        } else if (dir === 'out') {
            this.zoomScale = Math.max(0.6, this.zoomScale - 0.15);
        } else {
            this.zoomScale = 1.0;
        }
        this.renderPdfSlide(this.currentSlide, 'none');
    }

    toggleFullscreen() {
        const elem = document.getElementById('presentation-theatre-wrapper');
        if (!elem) return;
        if (!document.fullscreenElement) {
            elem.requestFullscreen().catch(err => {
                console.warn('Fullscreen request failed:', err);
            });
        } else {
            document.exitFullscreen();
        }
    }

    async renderPdfThumbnails() {
        if (!this.pdfDoc) return;
        const drawer = document.getElementById('slides-thumbnails-drawer');
        const jumpSelect = document.getElementById('jump-slide-select');
        if (!drawer) return;

        drawer.innerHTML = '';
        if (jumpSelect) jumpSelect.innerHTML = '';

        const numPages = this.pdfDoc.numPages;

        for (let i = 1; i <= numPages; i++) {
            // Jump select option
            if (jumpSelect) {
                const opt = document.createElement('option');
                opt.value = i;
                opt.textContent = `Slide ${i} of ${numPages}`;
                jumpSelect.appendChild(opt);
            }

            // Thumbnail card
            const thumbCard = document.createElement('div');
            thumbCard.className = `thumb-card ${i === this.currentSlide ? 'active' : ''}`;
            thumbCard.id = `thumb-card-${i}`;
            thumbCard.onclick = () => this.changeSlide('goto', i);

            const thumbCanvas = document.createElement('canvas');
            thumbCanvas.className = 'thumb-preview-canvas';
            thumbCanvas.width = 116;
            thumbCanvas.height = 76;

            const badge = document.createElement('span');
            badge.className = 'thumb-number-badge';
            badge.textContent = `#${i}`;

            thumbCard.appendChild(thumbCanvas);
            thumbCard.appendChild(badge);
            drawer.appendChild(thumbCard);

            // Asynchronously render mini thumbnail
            this.renderSingleThumbnail(i, thumbCanvas);
        }

        if (jumpSelect) jumpSelect.value = this.currentSlide;
        this.updateActiveThumbnail(this.currentSlide);
    }

    async renderSingleThumbnail(pageNum, canvas) {
        try {
            const page = await this.pdfDoc.getPage(pageNum);
            const vp = page.getViewport({ scale: 1.0 });
            const scale = Math.min(canvas.width / vp.width, canvas.height / vp.height);
            const scaledVp = page.getViewport({ scale: scale });
            const ctx = canvas.getContext('2d');
            await page.render({ canvasContext: ctx, viewport: scaledVp }).promise;
        } catch (e) {
            // fallback
        }
    }

    async resumeSession() {
        try {
            const res = await EduSync.api('/edu/api/classroom/resume.php', 'POST', {
                session_id: this.sessionId
            });
            if (res.success && res.data) {
                this.updateStatusBadge('active');
                const banner = document.getElementById('session-ended-reopen-banner');
                if (banner) banner.style.display = 'none';
                EduSync.toast('Session reactivated! Live broadcasting resumed.', 'success');
            } else {
                EduSync.toast(res.message || 'Error resuming session', 'danger');
            }
        } catch (err) {
            EduSync.toast('Resume error: ' + err.message, 'danger');
        }
    }

    async switchDeck(presentationId) {
        try {
            const res = await EduSync.api('/edu/api/classroom/switch-deck.php', 'POST', {
                session_id: this.sessionId,
                presentation_id: presentationId
            });
            if (res.success && res.data) {
                const s = res.data;
                this.presentationId = s.presentation_id;
                this.currentSlide = 1;
                this.totalSlides = s.total_slides;
                this.filePath = s.file_path || '';
                this.fileName = s.file_name || '';
                this.fileType = s.file_type || '';

                // Reset PDF cache so new deck loads cleanly
                this.pdfDoc = null;
                this.currentLoadedFilePath = '';

                // Update UI headers
                const titleHeader = document.querySelector('.classroom-telemetry-bar h3');
                if (titleHeader) titleHeader.textContent = s.title;

                const badge = document.getElementById('active-deck-name-badge');
                if (badge) badge.innerHTML = `<i class="bi bi-file-earmark-pdf text-danger me-1"></i>${this.fileName || s.title}`;

                const openTabBtn = document.getElementById('btn-open-doc-tab');
                if (openTabBtn) {
                    openTabBtn.href = `/edu/${this.filePath}`;
                    openTabBtn.style.display = this.filePath ? 'inline-block' : 'none';
                }

                // Render new slide content
                this.renderSlideContent(1, this.totalSlides, s.current_slide_data, 'next');
                this.clearWhiteboardCanvas(false);
                await this.loadSlidesDrawer();

                EduSync.toast(`Live presentation switched to "${s.title}"!`, 'success');
            } else {
                EduSync.toast(res.message || 'Failed to switch deck', 'danger');
            }
        } catch (err) {
            EduSync.toast('Switch deck error: ' + err.message, 'danger');
        }
    }

    async loadSlidesDrawer() {
        if (this.pdfDoc) {
            this.renderPdfThumbnails();
            return;
        }

        try {
            const res = await EduSync.api(`/edu/api/classroom/slides.php?session_id=${this.sessionId}`);
            const drawer = document.getElementById('slides-thumbnails-drawer');
            const jumpSelect = document.getElementById('jump-slide-select');

            if (res.success && Array.isArray(res.data.slides) && drawer) {
                drawer.innerHTML = res.data.slides.map(s => `
                    <div class="thumb-card ${s.slide_number == this.currentSlide ? 'active' : ''}" 
                         id="thumb-card-${s.slide_number}"
                         onclick="window.facultyClassroom.changeSlide('goto', ${s.slide_number})">
                        <div class="thumb-fallback-text">
                            <div class="fw-bold mb-1">#${s.slide_number}</div>
                            <div class="text-truncate">${s.title}</div>
                        </div>
                    </div>
                `).join('');

                if (jumpSelect) {
                    jumpSelect.innerHTML = res.data.slides.map(s => `
                        <option value="${s.slide_number}">Slide ${s.slide_number}: ${s.title.substring(0, 24)}...</option>
                    `).join('');
                    jumpSelect.value = this.currentSlide;
                }
            }
        } catch (err) {
            console.error('Error loading slide thumbnails:', err);
        }
    }

    updateActiveThumbnail(slideNum) {
        document.querySelectorAll('.thumb-card').forEach(c => c.classList.remove('active'));
        const active = document.getElementById(`thumb-card-${slideNum}`);
        const drawer = document.getElementById('slides-thumbnails-drawer');
        if (active && drawer) {
            active.classList.add('active');
            const targetLeft = active.offsetLeft - (drawer.clientWidth / 2) + (active.clientWidth / 2);
            drawer.scrollTo({ left: Math.max(0, targetLeft), behavior: 'smooth' });
        }
    }

    // 3. Digital Whiteboard & Slide Annotation Engine
    initWhiteboardCanvas() {
        this.canvas = document.getElementById('whiteboardCanvas');
        if (!this.canvas) return;
        this.ctx = this.canvas.getContext('2d');
        this.resizeWhiteboard();

        window.addEventListener('resize', () => this.resizeWhiteboard());

        // Mouse & Touch Event Bindings
        this.canvas.addEventListener('mousedown', (e) => this.startDrawing(e));
        this.canvas.addEventListener('mousemove', (e) => this.draw(e));
        this.canvas.addEventListener('mouseup', () => this.stopDrawing());
        this.canvas.addEventListener('mouseleave', () => this.stopDrawing());

        this.canvas.addEventListener('touchstart', (e) => {
            const touch = e.touches[0];
            const mouseEvent = new MouseEvent('mousedown', { clientX: touch.clientX, clientY: touch.clientY });
            this.canvas.dispatchEvent(mouseEvent);
        }, { passive: false });

        this.canvas.addEventListener('touchmove', (e) => {
            e.preventDefault();
            const touch = e.touches[0];
            const mouseEvent = new MouseEvent('mousemove', { clientX: touch.clientX, clientY: touch.clientY });
            this.canvas.dispatchEvent(mouseEvent);
        }, { passive: false });

        this.canvas.addEventListener('touchend', () => {
            const mouseEvent = new MouseEvent('mouseup', {});
            this.canvas.dispatchEvent(mouseEvent);
        });
    }

    resizeWhiteboard() {
        if (!this.canvas) return;
        const rect = this.canvas.getBoundingClientRect();
        this.canvas.width = rect.width;
        this.canvas.height = rect.height;
    }

    toggleWhiteboardMode(enable = null) {
        this.isWhiteboardMode = (enable !== null) ? enable : !this.isWhiteboardMode;
        const toolbox = document.getElementById('whiteboard-toolbox-panel');
        const overlay = document.getElementById('whiteboardCanvas');
        const btn = document.getElementById('toggle-wb-btn');

        if (this.isWhiteboardMode) {
            toolbox.style.display = 'inline-flex';
            overlay.style.pointerEvents = 'auto';
            btn?.classList.replace('btn-outline-light', 'btn-primary');
            EduSync.toast('Digital Whiteboard & Annotation Active', 'info');
        } else {
            toolbox.style.display = 'none';
            overlay.style.pointerEvents = 'none';
            btn?.classList.replace('btn-primary', 'btn-outline-light');
        }

        // Notify server
        EduSync.api('/edu/api/classroom/permission.php', 'POST', {
            session_id: this.sessionId,
            action: 'whiteboard',
            value: this.isWhiteboardMode
        });
    }

    setWbTool(tool) {
        this.wbTool = tool;
        document.querySelectorAll('.wb-tool-btn').forEach(b => b.classList.remove('active'));
        document.getElementById(`tool-btn-${tool}`)?.classList.add('active');
    }

    setWbColor(color, el) {
        this.wbColor = color;
        document.querySelectorAll('.wb-color-dot').forEach(d => d.classList.remove('active'));
        el.classList.add('active');
    }

    setWbSize(size) {
        this.wbSize = parseInt(size, 10);
    }

    getCanvasCoords(e) {
        const rect = this.canvas.getBoundingClientRect();
        return {
            x: (e.clientX - rect.left) * (this.canvas.width / rect.width),
            y: (e.clientY - rect.top) * (this.canvas.height / rect.height)
        };
    }

    startDrawing(e) {
        if (!this.isWhiteboardMode) return;
        this.isDrawing = true;
        const coords = this.getCanvasCoords(e);
        this.prevX = coords.x;
        this.prevY = coords.y;

        // Save state for undo
        this.saveWbSnapshotState();
    }

    draw(e) {
        if (!this.isDrawing || !this.isWhiteboardMode) return;
        const coords = this.getCanvasCoords(e);
        const currX = coords.x;
        const currY = coords.y;

        this.ctx.beginPath();
        this.ctx.moveTo(this.prevX, this.prevY);
        this.ctx.lineTo(currX, currY);

        if (this.wbTool === 'eraser') {
            this.ctx.strokeStyle = '#0b0f19';
            this.ctx.lineWidth = this.wbSize * 4;
        } else if (this.wbTool === 'highlighter') {
            this.ctx.strokeStyle = this.wbColor + '66'; // semi-transparent
            this.ctx.lineWidth = this.wbSize * 3;
        } else {
            this.ctx.strokeStyle = this.wbColor;
            this.ctx.lineWidth = this.wbSize;
        }

        this.ctx.lineCap = 'round';
        this.ctx.lineJoin = 'round';
        this.ctx.stroke();

        // Broadcast stroke event to students
        const strokeData = {
            prevX: this.prevX / this.canvas.width,
            prevY: this.prevY / this.canvas.height,
            currX: currX / this.canvas.width,
            currY: currY / this.canvas.height,
            color: this.wbColor,
            size: this.wbSize,
            tool: this.wbTool
        };

        EduSync.api('/edu/api/classroom/whiteboard.php', 'POST', {
            session_id: this.sessionId,
            action: 'stroke',
            stroke: strokeData
        });

        this.prevX = currX;
        this.prevY = currY;
    }

    stopDrawing() {
        this.isDrawing = false;
    }

    renderRemoteStroke(stroke) {
        if (!this.ctx || !this.canvas) return;
        const pX = stroke.prevX * this.canvas.width;
        const pY = stroke.prevY * this.canvas.height;
        const cX = stroke.currX * this.canvas.width;
        const cY = stroke.currY * this.canvas.height;

        this.ctx.beginPath();
        this.ctx.moveTo(pX, pY);
        this.ctx.lineTo(cX, cY);
        this.ctx.strokeStyle = stroke.tool === 'highlighter' ? stroke.color + '66' : stroke.color;
        this.ctx.lineWidth = stroke.size;
        this.ctx.lineCap = 'round';
        this.ctx.stroke();
    }

    saveWbSnapshotState() {
        if (this.wbHistory.length > 20) this.wbHistory.shift();
        this.wbHistory.push(this.ctx.getImageData(0, 0, this.canvas.width, this.canvas.height));
        this.wbRedo = [];
    }

    undoWhiteboard() {
        if (this.wbHistory.length > 0) {
            this.wbRedo.push(this.ctx.getImageData(0, 0, this.canvas.width, this.canvas.height));
            const last = this.wbHistory.pop();
            this.ctx.putImageData(last, 0, 0);
        }
    }

    redoWhiteboard() {
        if (this.wbRedo.length > 0) {
            this.wbHistory.push(this.ctx.getImageData(0, 0, this.canvas.width, this.canvas.height));
            const state = this.wbRedo.pop();
            this.ctx.putImageData(state, 0, 0);
        }
    }

    clearWhiteboardCanvas(broadcast = true) {
        if (!this.canvas) return;
        this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
        if (broadcast) {
            EduSync.api('/edu/api/classroom/whiteboard.php', 'POST', {
                session_id: this.sessionId,
                action: 'clear'
            });
            EduSync.toast('Whiteboard canvas cleared', 'info');
        }
    }

    async saveWhiteboardSnapshot() {
        try {
            const dataUrl = this.canvas.toDataURL('image/png');
            const res = await EduSync.api('/edu/api/classroom/whiteboard.php', 'POST', {
                session_id: this.sessionId,
                action: 'save_snapshot',
                slide_number: this.currentSlide,
                image_data: dataUrl
            });
            if (res.success) {
                EduSync.toast('Whiteboard snapshot saved to Resources gallery!', 'success');
                this.loadResources();
            }
        } catch (err) {
            EduSync.toast('Failed to save snapshot: ' + err.message, 'danger');
        }
    }

    // 4. Questions & Doubt Clearance
    async loadQuestions() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/questions.php?session_id=${this.sessionId}`);
            const listEl = document.getElementById('faculty-questions-list');
            const badgeEl = document.getElementById('unanswered-questions-badge');

            if (res.success && Array.isArray(res.data.questions) && listEl) {
                const questions = res.data.questions;
                const unanswered = questions.filter(q => !q.is_answered).length;
                if (badgeEl) badgeEl.textContent = unanswered;

                if (questions.length === 0) {
                    listEl.innerHTML = `<div class="text-center py-4 text-muted small"><i class="bi bi-chat-heart text-secondary fs-4 d-block mb-1"></i>No student doubts submitted yet.</div>`;
                    return;
                }

                listEl.innerHTML = questions.map(q => `
                    <div class="question-item-card ${q.is_pinned ? 'pinned' : ''}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="badge ${q.is_anonymous ? 'bg-secondary' : 'bg-primary'} badge-sm me-1">${q.author_name}</span>
                                ${q.is_pinned ? '<span class="badge bg-danger badge-sm"><i class="bi bi-pin-angle-fill me-1"></i>Pinned</span>' : ''}
                                <small class="text-muted ms-1">${q.created_at}</small>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <span class="badge bg-light text-dark border">
                                    <i class="bi bi-hand-thumbs-up-fill text-primary me-1"></i>${q.upvotes}
                                </span>
                                <button class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="window.facultyClassroom.togglePinQuestion(${q.id}, ${!q.is_pinned})" title="${q.is_pinned ? 'Unpin' : 'Pin'}">
                                    <i class="bi bi-pin-angle"></i>
                                </button>
                            </div>
                        </div>
                        <p class="mb-2 text-dark fw-medium small">${q.question_text}</p>
                        ${q.is_answered ? `
                            <div class="p-2 bg-success-subtle rounded border border-success-subtle small text-success-emphasis">
                                <strong><i class="bi bi-check-circle-fill me-1"></i>Faculty Answer:</strong> ${q.answer_text}
                            </div>
                        ` : `
                            <button class="btn btn-sm btn-primary py-1 px-3" onclick="window.facultyClassroom.openAnswerModal(${q.id}, '${escape(q.question_text)}')">
                                <i class="bi bi-reply-fill me-1"></i>Answer Doubt
                            </button>
                        `}
                    </div>
                `).join('');
            }
        } catch (err) {
            console.error('Error loading questions:', err);
        }
    }

    openAnswerModal(qId, escapedText) {
        document.getElementById('answer_question_id').value = qId;
        document.getElementById('answer_question_prompt').textContent = unescape(escapedText);
        document.getElementById('answer_text_input').value = '';
        new bootstrap.Modal(document.getElementById('answerQuestionModal')).show();
    }

    async submitAnswer() {
        const qId = document.getElementById('answer_question_id').value;
        const text = document.getElementById('answer_text_input').value.trim();
        const isPrivate = document.getElementById('answer_is_private')?.checked || false;

        if (!text) {
            EduSync.toast('Please enter answer text', 'warning');
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/classroom/questions.php', 'POST', {
                session_id: this.sessionId,
                action: 'answer',
                question_id: qId,
                answer_text: text,
                is_private: isPrivate
            });
            if (res.success) {
                EduSync.toast('Answer broadcasted to students!', 'success');
                bootstrap.Modal.getInstance(document.getElementById('answerQuestionModal'))?.hide();
                this.loadQuestions();
            }
        } catch (err) {
            EduSync.toast('Failed to answer: ' + err.message, 'danger');
        }
    }

    async togglePinQuestion(qId, pinned) {
        try {
            await EduSync.api('/edu/api/classroom/questions.php', 'POST', {
                session_id: this.sessionId,
                action: 'pin',
                question_id: qId,
                pinned: pinned
            });
            this.loadQuestions();
        } catch (err) {
            EduSync.toast('Error pinning question', 'danger');
        }
    }

    // 5. Live Polls & Interactive Quizzes
    async createPoll(formData) {
        try {
            const res = await EduSync.api('/edu/api/classroom/polls.php', 'POST', {
                session_id: this.sessionId,
                action: 'create',
                question: formData.question,
                options: formData.options,
                poll_type: formData.poll_type,
                timer_seconds: formData.timer_seconds,
                is_anonymous: formData.is_anonymous,
                correct_option_index: formData.correct_option_index,
                points: formData.points
            });

            if (res.success && res.data) {
                EduSync.toast('Live Poll broadcasted to all students!', 'success');
                this.renderActivePollCard(res.data);
            }
        } catch (err) {
            EduSync.toast('Failed to create poll: ' + err.message, 'danger');
        }
    }

    renderActivePollCard(poll) {
        const card = document.getElementById('active-poll-card');
        if (!card) return;

        card.style.display = 'block';
        document.getElementById('poll-display-question').textContent = poll.question;
        document.getElementById('poll-total-votes').textContent = `${poll.total_votes || 0} Responses`;

        const optionsContainer = document.getElementById('poll-options-breakdown');
        if (optionsContainer && Array.isArray(poll.options)) {
            optionsContainer.innerHTML = poll.options.map(opt => `
                <div class="poll-option-container">
                    <div class="poll-option-bar" style="width: ${opt.percentage || 0}%;"></div>
                    <div class="poll-option-content">
                        <span class="fw-medium">${opt.text}</span>
                        <span class="badge bg-primary">${opt.votes_count || 0} (${opt.percentage || 0}%)</span>
                    </div>
                </div>
            `).join('');
        }

        // Timer progress countdown
        if (poll.timer_seconds) {
            this.startPollCountdown(poll.timer_seconds);
        }
    }

    updateLivePollResults(payload) {
        document.getElementById('poll-total-votes').textContent = `${payload.total_votes} Responses`;
        const optionsContainer = document.getElementById('poll-options-breakdown');
        if (optionsContainer && Array.isArray(payload.options)) {
            optionsContainer.innerHTML = payload.options.map(opt => `
                <div class="poll-option-container">
                    <div class="poll-option-bar" style="width: ${opt.percentage}%;"></div>
                    <div class="poll-option-content">
                        <span class="fw-medium">${opt.text}</span>
                        <span class="badge bg-primary">${opt.votes_count} (${opt.percentage}%)</span>
                    </div>
                </div>
            `).join('');
        }
    }

    startPollCountdown(seconds) {
        const bar = document.getElementById('poll-timer-progress');
        if (!bar) return;
        let left = seconds;
        bar.style.width = '100%';

        const timer = setInterval(() => {
            left--;
            const pct = Math.max(0, (left / seconds) * 100);
            bar.style.width = `${pct}%`;
            if (left <= 0) {
                clearInterval(timer);
                EduSync.toast('Poll timer completed!', 'info');
            }
        }, 1000);
    }

    async closeActivePoll(pollId) {
        try {
            const res = await EduSync.api('/edu/api/classroom/polls.php', 'POST', {
                session_id: this.sessionId,
                action: 'close',
                poll_id: pollId
            });
            if (res.success) {
                EduSync.toast('Poll closed and final scores compiled.', 'info');
                document.getElementById('active-poll-card').style.display = 'none';
            }
        } catch (err) {
            EduSync.toast('Error closing poll: ' + err.message, 'danger');
        }
    }

    async confirmQuizScores(pollId) {
        try {
            const res = await EduSync.api('/edu/api/classroom/polls.php', 'POST', {
                session_id: this.sessionId,
                action: 'confirm_scores',
                poll_id: pollId
            });
            if (res.success) {
                EduSync.toast(`Official scores confirmed for ${res.data.awarded_count} students!`, 'success');
            }
        } catch (err) {
            EduSync.toast('Score confirmation: ' + err.message, 'warning');
        }
    }

    // 6. Moderated Class Chat
    async loadChatMessages() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/chat.php?session_id=${this.sessionId}`);
            const feed = document.getElementById('classroom-chat-feed');
            if (res.success && Array.isArray(res.data.messages) && feed) {
                feed.innerHTML = res.data.messages.map(m => this.renderChatBubbleHtml(m)).join('');
                feed.scrollTop = feed.scrollHeight;
            }
        } catch (err) {
            console.error('Error loading chat:', err);
        }
    }

    appendChatMessage(m) {
        const feed = document.getElementById('classroom-chat-feed');
        if (feed) {
            feed.insertAdjacentHTML('beforeend', this.renderChatBubbleHtml(m));
            feed.scrollTop = feed.scrollHeight;
        }
    }

    renderChatBubbleHtml(m) {
        const isFaculty = m.user_role === 'Faculty';
        return `
            <div class="chat-message-bubble ${isFaculty ? 'chat-faculty' : 'chat-student'}">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <strong class="${isFaculty ? 'text-primary' : 'text-dark'} small">${m.user_name} ${isFaculty ? '<span class="badge bg-primary badge-sm ms-1">Instructor</span>' : ''}</strong>
                    <div class="d-flex align-items-center gap-1">
                        <small class="text-muted" style="font-size:0.7rem;">${m.created_at}</small>
                        <button class="btn btn-link p-0 text-danger ms-1" style="font-size:0.75rem;" onclick="window.facultyClassroom.moderateMessage(${m.id})" title="Moderate / Hide"><i class="bi bi-x-circle"></i></button>
                    </div>
                </div>
                <div>${m.message}</div>
            </div>
        `;
    }

    async sendChatMessage(e) {
        e.preventDefault();
        const input = document.getElementById('chat-message-input');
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
            EduSync.toast('Chat error: ' + err.message, 'danger');
        }
    }

    async moderateMessage(msgId) {
        try {
            await EduSync.api('/edu/api/classroom/chat.php', 'POST', {
                session_id: this.sessionId,
                action: 'moderate',
                message_id: msgId
            });
            EduSync.toast('Message moderated and hidden', 'info');
            this.loadChatMessages();
        } catch (err) {
            EduSync.toast('Moderation error: ' + err.message, 'danger');
        }
    }

    // 7. Participants, Raised Hands Queue & Collaborative Drawing
    async loadParticipants() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/participants.php?session_id=${this.sessionId}`);
            const listEl = document.getElementById('participants-list-body');
            const handQueueEl = document.getElementById('raised-hands-queue');

            if (res.success && Array.isArray(res.data.participants)) {
                const parts = res.data.participants;
                const hands = parts.filter(p => p.hand_raised);

                if (handQueueEl) {
                    if (hands.length === 0) {
                        handQueueEl.innerHTML = `<span class="text-muted small">No raised hands right now.</span>`;
                    } else {
                        handQueueEl.innerHTML = hands.map(h => `
                            <div class="p-2 mb-2 bg-warning bg-opacity-10 border border-warning rounded d-flex justify-content-between align-items-center">
                                <div>
                                    <strong class="text-dark small">🙋 ${h.name}</strong>
                                    <small class="text-muted d-block font-mono">${h.register_number || 'Enrolled'}</small>
                                </div>
                                <span class="badge bg-warning text-dark">Wants to speak</span>
                            </div>
                        `).join('');
                    }
                }

                if (listEl) {
                    listEl.innerHTML = parts.map(p => `
                        <div class="d-flex justify-content-between align-items-center p-2 mb-1 rounded bg-light border">
                            <div>
                                <span class="badge ${p.connection_status === 'online' ? 'bg-success' : 'bg-secondary'} me-1" style="font-size:0.65rem;">${p.connection_status}</span>
                                <strong class="small text-dark">${p.name}</strong>
                                <small class="text-muted ms-1 font-mono">${p.register_number || ''}</small>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="draw-perm-${p.student_id}" 
                                       ${p.drawing_permitted ? 'checked' : ''} 
                                       onchange="window.facultyClassroom.toggleStudentDrawingPerm(${p.student_id}, this.checked)">
                                <label class="form-check-label small" for="draw-perm-${p.student_id}" title="Allow Collaborative Whiteboard Drawing">Draw</label>
                            </div>
                        </div>
                    `).join('');
                }
            }
        } catch (err) {
            console.error('Error loading participants:', err);
        }
    }

    async toggleStudentDrawingPerm(studentId, permitted) {
        try {
            await EduSync.api('/edu/api/classroom/permission.php', 'POST', {
                session_id: this.sessionId,
                action: 'participant_drawing',
                student_id: studentId,
                value: permitted
            });
            EduSync.toast(`Drawing permission ${permitted ? 'granted' : 'revoked'}`, 'info');
        } catch (err) {
            EduSync.toast('Permission error', 'danger');
        }
    }

    async lowerAllHands() {
        try {
            await EduSync.api('/edu/api/classroom/permission.php', 'POST', {
                session_id: this.sessionId,
                action: 'lower_hands'
            });
            EduSync.toast('All student hands lowered', 'info');
            this.loadParticipants();
        } catch (err) {
            EduSync.toast('Error lowering hands', 'danger');
        }
    }

    // 8. Period Attendance Integration
    async openPeriodAttendance(method = 'QR', radius = 50) {
        try {
            const res = await EduSync.api('/edu/api/classroom/attendance.php', 'POST', {
                session_id: this.sessionId,
                method: method,
                radius: radius
            });
            if (res.success && res.data) {
                EduSync.toast('Period Attendance Session Launched & Linked!', 'success');
                const banner = document.getElementById('classroom-attendance-banner');
                if (banner) {
                    banner.style.display = 'block';
                    document.getElementById('attendance-pin-badge').textContent = res.data.session_code;
                }
            }
        } catch (err) {
            EduSync.toast('Attendance launch failed: ' + err.message, 'danger');
        }
    }

    // 9. WebRTC Screen Sharing
    async toggleScreenShare() {
        if (!this.screenStream) {
            try {
                this.screenStream = await navigator.mediaDevices.getDisplayMedia({
                    video: { cursor: 'always' },
                    audio: false
                });

                const videoEl = document.getElementById('screenShareVideo');
                const slideEl = document.getElementById('slide-stage-card');

                if (videoEl && slideEl) {
                    videoEl.srcObject = this.screenStream;
                    videoEl.style.display = 'block';
                    slideEl.style.display = 'none';
                }

                // Notify backend
                EduSync.api('/edu/api/classroom/webrtc.php', 'POST', {
                    session_id: this.sessionId,
                    action: 'toggle_share',
                    active: true
                });

                document.getElementById('btn-screen-share')?.classList.replace('btn-outline-light', 'btn-success');
                EduSync.toast('Live Screen Sharing Active across all connected devices', 'success');

                this.screenStream.getVideoTracks()[0].onended = () => {
                    this.stopScreenShare();
                };
            } catch (err) {
                EduSync.toast('Screen share cancelled or permission denied: ' + err.message, 'warning');
            }
        } else {
            this.stopScreenShare();
        }
    }

    stopScreenShare() {
        if (this.screenStream) {
            this.screenStream.getTracks().forEach(t => t.stop());
            this.screenStream = null;
        }

        const videoEl = document.getElementById('screenShareVideo');
        const slideEl = document.getElementById('slide-stage-card');

        if (videoEl && slideEl) {
            videoEl.style.display = 'none';
            slideEl.style.display = 'block';
        }

        EduSync.api('/edu/api/classroom/webrtc.php', 'POST', {
            session_id: this.sessionId,
            action: 'toggle_share',
            active: false
        });

        document.getElementById('btn-screen-share')?.classList.replace('btn-success', 'btn-outline-light');
        EduSync.toast('Screen share ended', 'info');
    }

    // 10. Resources Management
    async loadResources() {
        try {
            const res = await EduSync.api(`/edu/api/classroom/resources.php?session_id=${this.sessionId}`);
            const listEl = document.getElementById('classroom-resources-list');
            if (res.success && Array.isArray(res.data.resources) && listEl) {
                if (res.data.resources.length === 0) {
                    listEl.innerHTML = `<div class="text-center py-4 text-muted small">No reference materials or notes uploaded yet.</div>`;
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

    // 11. Lifecycle: Pause & End
    async togglePause() {
        try {
            const res = await EduSync.api('/edu/api/classroom/pause.php', 'POST', { session_id: this.sessionId });
            if (res.success && res.data) {
                this.updateStatusBadge(res.data.status);
                EduSync.toast(`Session is now ${res.data.status}`, 'info');
            }
        } catch (err) {
            EduSync.toast('Error toggling pause', 'danger');
        }
    }

    async endSession() {
        if (!confirm('Are you sure you want to end this live classroom? Student participation will stop and attendance will be calculated.')) {
            return;
        }

        try {
            const res = await EduSync.api('/edu/api/classroom/end.php', 'POST', { session_id: this.sessionId });
            if (res.success) {
                EduSync.toast('Classroom ended! Attendance calculated automatically from GPS & participation.', 'success');
                setTimeout(() => {
                    window.location.href = `/edu/faculty/start-classroom.php?session_id=${this.sessionId}&attendance_summary=1`;
                }, 700);
            }
        } catch (err) {
            EduSync.toast('Error ending session: ' + err.message, 'danger');
        }
    }

    renderJoinQR() {
        const qrContainer = document.getElementById('classroom-join-qr-code');
        if (qrContainer && typeof QRCode !== 'undefined') {
            const joinUrl = window.location.origin + `/edu/student/join-classroom.php?code=${this.sessionCode}`;
            new QRCode(qrContainer, {
                text: joinUrl,
                width: 190,
                height: 190,
                colorDark: "#0f172a",
                colorLight: "#ffffff"
            });
        }
    }

    showFloatingReaction(emoji) {
        const container = document.getElementById('floating-reactions-box');
        if (!container) return;

        const el = document.createElement('div');
        el.className = 'floating-reaction-item';
        el.textContent = emoji;
        el.style.left = `${Math.floor(Math.random() * 60)}px`;
        container.appendChild(el);

        setTimeout(() => el.remove(), 2900);
    }
}
