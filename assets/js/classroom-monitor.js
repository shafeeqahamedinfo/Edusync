/**
 * EduSync ClassroomActivityMonitor
 * Fullscreen Lock, Browser Activity Monitoring, Event Classification & Deduplication,
 * Three-Strike Enforcement, Offline Retry Queue, and Mobile/Tablet Compatibility.
 *
 * Security & Browser Honesty:
 * A normal web application cannot block OS shortcuts (e.g. Alt+Tab), app switching,
 * browser closing, or mobile home buttons. We use feature detection and only monitor
 * supported browser APIs without misclassifying unsupported OS behavior.
 */
class ClassroomActivityMonitor {
    constructor(config) {
        this.sessionId = Number(config.sessionId);
        this.participationId = Number(config.participationId || 0);
        this.participationUid = config.participationUid || '';
        this.csrfToken = config.csrfToken || '';
        this.violationCount = Number(config.violationCount || 0);
        this.maxViolations = Number(config.maxViolations || 3);
        this.participationStatus = config.participationStatus || 'ACTIVE';
        this.onTerminated = typeof config.onTerminated === 'function' ? config.onTerminated : () => {};
        this.onReentryRequired = typeof config.onReentryRequired === 'function' ? config.onReentryRequired : () => window.location.reload();
        this.onStateSynced = typeof config.onStateSynced === 'function' ? config.onStateSynced : () => {};

        this.capabilities = ClassroomActivityMonitor.detectCapabilities();
        this.fullscreenArmed = false;
        this.isIntentionalExit = false;
        this.isRequestingFullscreen = false;
        this.isTerminated = ['ENDED', 'REENTRY_APPROVAL_REQUIRED', 'BLOCKED'].includes(this.participationStatus);
        this.isOffline = !navigator.onLine;

        // Deduplication & classification buffers
        this.actionCooldownMs = 2600;
        this.lastActionTimestamp = 0;
        this.classifyBufferTimer = null;
        this.bufferedSignals = new Set();
        this.mobileHideTimer = null;

        // Retry queue persisted per participationUid
        this.queueKey = `edusync_lc_vqueue_${this.participationUid || this.sessionId}`;
        this.isFlushingQueue = false;
        this.heartbeatTimer = null;
        this.flushTimer = null;

        // Bound handlers
        this._onVisibilityChange = this.handleVisibilityChange.bind(this);
        this._onWindowBlur = this.handleWindowBlur.bind(this);
        this._onWindowFocus = this.handleWindowFocus.bind(this);
        this._onPageHide = this.handlePageHide.bind(this);
        this._onPageShow = this.handlePageShow.bind(this);
        this._onFullscreenChange = this.handleFullscreenChange.bind(this);
        this._onOnline = this.handleOnline.bind(this);
        this._onOffline = this.handleOffline.bind(this);
        this._removeDesktopFullscreenListener = null;
    }

    /**
     * Detect device category, browser name, and fullscreen support.
     */
    static detectCapabilities() {
        const ua = navigator.userAgent || '';
        const platform = navigator.platform || '';
        const maxTouch = navigator.maxTouchPoints || 0;

        let deviceType = 'Desktop';
        if (/iPhone/i.test(ua)) {
            deviceType = 'iPhone';
        } else if (/iPad/i.test(ua) || (/Macintosh/i.test(ua) && maxTouch > 1)) {
            deviceType = 'iPad';
        } else if (/Android/i.test(ua)) {
            deviceType = /Mobile/i.test(ua) ? 'Android Phone' : 'Android Tablet';
        } else if (/Mobile|Tablet/i.test(ua)) {
            deviceType = 'Mobile';
        } else if (/Mac|Win|Linux/i.test(platform) && ('ontouchstart' in window && maxTouch > 0)) {
            deviceType = 'Laptop';
        }

        let browserName = 'Unknown';
        if (/Edg\//i.test(ua)) browserName = 'Microsoft Edge';
        else if (/SamsungBrowser/i.test(ua)) browserName = 'Samsung Internet';
        else if (/CriOS/i.test(ua)) browserName = 'Chrome iOS';
        else if (/FxiOS/i.test(ua)) browserName = 'Firefox iOS';
        else if (/Chrome/i.test(ua) && !/Edg/i.test(ua)) browserName = 'Chrome';
        else if (/Firefox/i.test(ua)) browserName = 'Firefox';
        else if (/Safari/i.test(ua) && !/Chrome/i.test(ua)) browserName = 'Safari';

        const docEl = document.documentElement;
        const canRequest = !!(docEl && (docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.mozRequestFullScreen || docEl.msRequestFullscreen));
        const fsEnabled = !!(document.fullscreenEnabled || document.webkitFullscreenEnabled || document.mozFullScreenEnabled || document.msFullscreenEnabled);
        const desktopFullscreen = window.eduSyncDesktop && window.eduSyncDesktop.fullscreen;
        const desktopFullscreenSupported = !!(
            desktopFullscreen &&
            typeof desktopFullscreen.isActive === 'function' &&
            typeof desktopFullscreen.setActive === 'function'
        );
        const isIOS = (deviceType === 'iPhone' || deviceType === 'iPad');
        // iPhone Safari does not support documentElement.requestFullscreen()
        const fullscreenSupported = desktopFullscreenSupported || !!(canRequest && fsEnabled && deviceType !== 'iPhone');

        return {
            deviceType,
            browserName,
            isMobileOrTablet: (deviceType !== 'Desktop' && deviceType !== 'Laptop'),
            isIOS,
            fullscreenSupported,
            desktopFullscreenSupported,
            visibilitySupported: typeof document.visibilityState !== 'undefined'
        };
    }

    static isCurrentlyFullscreen() {
        const desktopFullscreen = window.eduSyncDesktop && window.eduSyncDesktop.fullscreen;
        return !!(
            document.fullscreenElement ||
            document.webkitFullscreenElement ||
            document.mozFullScreenElement ||
            document.msFullscreenElement ||
            (desktopFullscreen && desktopFullscreen.isActive())
        );
    }

    static async requestElementFullscreen(element) {
        const desktopFullscreen = window.eduSyncDesktop && window.eduSyncDesktop.fullscreen;
        if (desktopFullscreen && typeof desktopFullscreen.setActive === 'function') {
            return !!(await desktopFullscreen.setActive(true));
        }

        const el = element || document.documentElement;
        if (!el) return false;
        try {
            if (el.requestFullscreen) {
                await el.requestFullscreen();
                return true;
            }
            if (el.webkitRequestFullscreen) {
                el.webkitRequestFullscreen();
                return true;
            }
            if (el.mozRequestFullScreen) {
                el.mozRequestFullScreen();
                return true;
            }
            if (el.msRequestFullscreen) {
                el.msRequestFullscreen();
                return true;
            }
        } catch (err) {
            console.warn('Fullscreen request declined or unsupported:', err);
        }
        return false;
    }

    async init() {
        this.renderCapabilityNotice();
        this.updateViolationBadge(this.violationCount);
        this.updateFullscreenIndicator();
        this.updateConnectionIndicator(this.isOffline ? 'offline' : 'connected');

        if (this.isTerminated) {
            if (this.participationStatus === 'REENTRY_APPROVAL_REQUIRED' || this.participationStatus === 'BLOCKED') {
                this.onReentryRequired({
                    violation_count: this.violationCount,
                    participation_status: this.participationStatus,
                    warning_message: ClassroomActivityMonitor.getWarningText(this.violationCount, this.maxViolations)
                });
            } else {
                this.onTerminated({
                    violation_count: this.violationCount,
                    participation_status: 'ENDED',
                    warning_message: ClassroomActivityMonitor.getWarningText(this.violationCount, this.maxViolations)
                });
            }
            return;
        }

        // Restore authoritative state from server
        await this.restoreFromServer();
        if (this.isTerminated) return;

        // Setup initial fullscreen gate if fullscreen is supported and not active yet
        this.syncFullscreenGate();

        // Bind browser activity listeners
        document.addEventListener('visibilitychange', this._onVisibilityChange);
        window.addEventListener('blur', this._onWindowBlur);
        window.addEventListener('focus', this._onWindowFocus);
        window.addEventListener('pagehide', this._onPageHide);
        window.addEventListener('pageshow', this._onPageShow);
        document.addEventListener('fullscreenchange', this._onFullscreenChange);
        document.addEventListener('webkitfullscreenchange', this._onFullscreenChange);
        const desktopFullscreen = window.eduSyncDesktop && window.eduSyncDesktop.fullscreen;
        if (desktopFullscreen && typeof desktopFullscreen.onChange === 'function') {
            this._removeDesktopFullscreenListener = desktopFullscreen.onChange(this._onFullscreenChange);
        }
        window.addEventListener('online', this._onOnline);
        window.addEventListener('offline', this._onOffline);

        // Flush any queued violations from a prior brief disconnect
        this.flushPendingQueue();

        // Periodic connection heartbeat & queue retry
        this.heartbeatTimer = setInterval(() => this.sendHeartbeat(), 8000);
        this.flushTimer = setInterval(() => this.flushPendingQueue(), 5000);
    }

    destroy() {
        document.removeEventListener('visibilitychange', this._onVisibilityChange);
        window.removeEventListener('blur', this._onWindowBlur);
        window.removeEventListener('focus', this._onWindowFocus);
        window.removeEventListener('pagehide', this._onPageHide);
        window.removeEventListener('pageshow', this._onPageShow);
        document.removeEventListener('fullscreenchange', this._onFullscreenChange);
        document.removeEventListener('webkitfullscreenchange', this._onFullscreenChange);
        if (this._removeDesktopFullscreenListener) {
            this._removeDesktopFullscreenListener();
            this._removeDesktopFullscreenListener = null;
        }
        window.removeEventListener('online', this._onOnline);
        window.removeEventListener('offline', this._onOffline);
        clearInterval(this.heartbeatTimer);
        clearInterval(this.flushTimer);
        clearTimeout(this.classifyBufferTimer);
        clearTimeout(this.mobileHideTimer);
    }

    renderCapabilityNotice() {
        const banner = document.getElementById('monitor-limitation-banner');
        const textEl = document.getElementById('monitor-limitation-text');
        if (!banner || !textEl) return;

        if (!this.capabilities.fullscreenSupported) {
            textEl.textContent = `Fullscreen lock is not supported on ${this.capabilities.deviceType} (${this.capabilities.browserName}). Supported page visibility monitoring is active; incoming OS notifications or calls are not automatically flagged.`;
            banner.classList.remove('d-none');
        } else {
            banner.classList.add('d-none');
        }
    }

    syncFullscreenGate() {
        const gate = document.getElementById('fullscreen-entry-gate');
        if (!gate) return;

        if (!this.capabilities.fullscreenSupported) {
            gate.classList.add('d-none');
            return;
        }

        if (ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            this.fullscreenArmed = true;
            gate.classList.add('d-none');
        } else if (!this.fullscreenArmed) {
            gate.classList.remove('d-none');
        }
    }

    async enterFullscreenFromUserGesture() {
        if (!this.capabilities.fullscreenSupported) return false;
        this.isRequestingFullscreen = true;
        const ok = await ClassroomActivityMonitor.requestElementFullscreen(document.documentElement);
        setTimeout(() => { this.isRequestingFullscreen = false; }, 500);

        if (ok || ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            this.fullscreenArmed = true;
            const gate = document.getElementById('fullscreen-entry-gate');
            if (gate) gate.classList.add('d-none');
            this.updateFullscreenIndicator();
            this.sendHeartbeat();
        }
        return ok;
    }

    async restoreFromServer() {
        try {
            const res = await this.fetchWithTimeout(`/edu/api/classroom/restore.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.csrfToken
                },
                body: JSON.stringify({
                    session_id: this.sessionId,
                    device_type: this.capabilities.deviceType,
                    browser_name: this.capabilities.browserName,
                    fullscreen_supported: this.capabilities.fullscreenSupported
                })
            }, 8000);

            const data = await res.json();
            if (!res.ok || !data.success) {
                if (res.status === 403 || (data && data.data && data.data.terminated)) {
                    const msg = (data && data.message) || '';
                    if (msg.includes('Re-entry') || msg.includes('rejected')) {
                        this.handleReentryRequiredState({ violation_count: this.maxViolations, participation_status: 'REENTRY_APPROVAL_REQUIRED', warning_message: msg });
                    } else {
                        this.handleTerminatedState({
                            violation_count: this.maxViolations,
                            participation_status: 'ENDED',
                            warning_message: msg
                        });
                    }
                }
                return;
            }

            const s = data.data;
            this.participationId = s.participation_id || this.participationId;
            this.participationUid = s.participation_uid || this.participationUid;
            this.violationCount = Number(s.violation_count || 0);
            this.maxViolations = Number(s.max_violations || this.maxViolations || 3);
            this.participationStatus = s.participation_status || 'ACTIVE';
            this.csrfToken = s.csrf_token || this.csrfToken;
            this.queueKey = `edusync_lc_vqueue_${this.participationUid || this.sessionId}`;

            this.updateViolationBadge(this.violationCount);
            this.onStateSynced(s);

            if (this.participationStatus === 'REENTRY_APPROVAL_REQUIRED' || this.participationStatus === 'BLOCKED') {
                this.handleReentryRequiredState(s);
            } else if (this.participationStatus === 'ENDED') {
                this.handleTerminatedState(s);
            }
        } catch (err) {
            console.warn('Session restore fallback (network issue):', err);
            this.updateConnectionIndicator('reconnecting');
        }
    }

    // ------------------------------------------------------------------------
    // Browser Activity Event Handlers + Classification & Deduplication
    // ------------------------------------------------------------------------
    handleVisibilityChange() {
        if (this.isTerminated || this.isIntentionalExit) return;

        if (document.visibilityState === 'hidden') {
            if (this.capabilities.isMobileOrTablet) {
                // On mobile/tablet, wait 900ms so transient OS notification shades or call popups
                // that immediately restore visibility are NOT misclassified as violations.
                clearTimeout(this.mobileHideTimer);
                this.mobileHideTimer = setTimeout(() => {
                    if (document.visibilityState === 'hidden' && !this.isTerminated && !this.isIntentionalExit) {
                        this.queueClassifiedSignal('TAB_SWITCH');
                    }
                }, 900);
            } else {
                this.queueClassifiedSignal('TAB_SWITCH');
            }
        } else if (document.visibilityState === 'visible') {
            clearTimeout(this.mobileHideTimer);
            this.sendHeartbeat();
        }
    }

    handleWindowBlur() {
        if (this.isTerminated || this.isIntentionalExit || this.isRequestingFullscreen) return;
        // On mobile/tablet, virtual keyboard & native browser bars trigger blur frequently; rely on visibilitychange.
        if (this.capabilities.isMobileOrTablet) return;

        // Delay slightly so if document.hasFocus() recovers immediately or visibilitychange fires too,
        // both are merged into ONE single classified action.
        setTimeout(() => {
            if (this.isTerminated || this.isIntentionalExit || this.isRequestingFullscreen) return;
            if (!document.hasFocus()) {
                this.queueClassifiedSignal(document.visibilityState === 'hidden' ? 'TAB_SWITCH' : 'WINDOW_BLUR');
            }
        }, 120);
    }

    handleWindowFocus() {
        if (this.isTerminated) return;
        clearTimeout(this.mobileHideTimer);
        this.updateFullscreenIndicator();
    }

    handlePageHide(e) {
        if (this.isTerminated || this.isIntentionalExit) return;
        // Do NOT count bfcache / page refresh lifecycle transitions if page was already hidden
        // or if this is a standard browser refresh. We only signal PAGE_HIDDEN when leaving to another page
        // without intentional exit, and server burst dedup + client cooldown ensure 1 action = max 1 strike.
        if (e && e.persisted) return;

        // Avoid punishing simple F5/refresh: detect navigation reload via PerformanceNavigationTiming on next load,
        // and use visibilityState instead of penalizing unload directly on desktop refresh.
        if (document.visibilityState === 'hidden') {
            this.queueClassifiedSignal('PAGE_HIDDEN');
        }
    }

    handlePageShow() {
        if (this.isTerminated) return;
        clearTimeout(this.mobileHideTimer);
        this.restoreFromServer();
    }

    handleFullscreenChange() {
        this.updateFullscreenIndicator();
        if (this.isTerminated || this.isIntentionalExit || this.isRequestingFullscreen) return;
        if (!this.capabilities.fullscreenSupported) return;

        if (ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            this.fullscreenArmed = true;
            const gate = document.getElementById('fullscreen-entry-gate');
            if (gate) gate.classList.add('d-none');
            this.sendHeartbeat();
        } else if (this.fullscreenArmed) {
            // Student exited fullscreen after it was armed
            this.queueClassifiedSignal('FULLSCREEN_EXIT');
        }
    }

    handleOnline() {
        this.isOffline = false;
        this.updateConnectionIndicator('connected');
        this.restoreFromServer();
        this.flushPendingQueue();
    }

    handleOffline() {
        this.isOffline = true;
        this.updateConnectionIndicator('offline');
    }

    /**
     * Collects signals within a 180ms burst window and classifies them into ONE single violation.
     * Priority: NAVIGATION_AWAY > TAB_SWITCH > PAGE_HIDDEN > FULLSCREEN_EXIT > WINDOW_BLUR
     */
    queueClassifiedSignal(signalType) {
        if (this.isTerminated || this.isIntentionalExit) return;

        const now = Date.now();
        if (now - this.lastActionTimestamp < this.actionCooldownMs) {
            // Same user action burst already processed
            return;
        }

        this.bufferedSignals.add(signalType);
        clearTimeout(this.classifyBufferTimer);

        this.classifyBufferTimer = setTimeout(() => {
            if (this.isTerminated || this.isIntentionalExit) return;
            const t = Date.now();
            if (t - this.lastActionTimestamp < this.actionCooldownMs) {
                this.bufferedSignals.clear();
                return;
            }

            const signals = Array.from(this.bufferedSignals);
            this.bufferedSignals.clear();
            if (signals.length === 0) return;

            const priority = ['NAVIGATION_AWAY', 'TAB_SWITCH', 'PAGE_HIDDEN', 'FULLSCREEN_EXIT', 'WINDOW_BLUR'];
            let chosen = signals[0];
            for (const p of priority) {
                if (signals.includes(p)) {
                    chosen = p;
                    break;
                }
            }

            this.lastActionTimestamp = Date.now();
            const eventId = `evt_${this.participationId || this.sessionId}_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;

            this.dispatchViolation({
                session_id: this.sessionId,
                participation_id: this.participationId,
                violation_type: chosen,
                event_id: eventId,
                device_type: this.capabilities.deviceType,
                browser_name: this.capabilities.browserName,
                details: `Signals: ${signals.join(', ')}`
            });
        }, 180);
    }

    async dispatchViolation(payload) {
        if (this.isTerminated) return;

        // Optimistic UI warning shouldn't replace server authority, so send to server and queue on failure
        try {
            const res = await this.fetchWithTimeout('/edu/api/classroom/violation.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.csrfToken
                },
                body: JSON.stringify(payload)
            }, 7000);

            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || `HTTP ${res.status}`);
            }

            this.applyViolationServerResponse(json.data);
        } catch (err) {
            console.warn('Violation report failed (queued for retry):', err);
            this.enqueueFailedViolation(payload);
            this.updateConnectionIndicator(navigator.onLine ? 'reconnecting' : 'offline');
        }
    }

    applyViolationServerResponse(data) {
        if (!data) return;
        this.violationCount = Number(data.violation_count ?? this.violationCount);
        this.maxViolations = Number(data.max_violations ?? this.maxViolations);
        this.participationStatus = data.participation_status || this.participationStatus;
        this.updateViolationBadge(this.violationCount);

        if (data.requires_reentry || this.participationStatus === 'REENTRY_APPROVAL_REQUIRED' || this.participationStatus === 'BLOCKED') {
            this.handleReentryRequiredState(data);
            return;
        }

        if (data.terminated || this.participationStatus === 'ENDED' || this.violationCount >= this.maxViolations) {
            this.handleTerminatedState(data);
            return;
        }

        if (!data.deduplicated) {
            this.showWarningModal(this.violationCount, data.warning_message || ClassroomActivityMonitor.getWarningText(this.violationCount, this.maxViolations));
        }
    }

    enqueueFailedViolation(payload) {
        try {
            const list = JSON.parse(localStorage.getItem(this.queueKey) || '[]');
            if (!list.some(item => item.event_id === payload.event_id)) {
                list.push(payload);
                localStorage.setItem(this.queueKey, JSON.stringify(list));
            }
        } catch (e) {}
    }

    async flushPendingQueue() {
        if (this.isFlushingQueue || this.isTerminated || !navigator.onLine) return;
        let list = [];
        try {
            list = JSON.parse(localStorage.getItem(this.queueKey) || '[]');
        } catch (e) {
            list = [];
        }
        if (!Array.isArray(list) || list.length === 0) return;

        this.isFlushingQueue = true;
        try {
            const remaining = [];
            for (const item of list) {
                try {
                    const res = await this.fetchWithTimeout('/edu/api/classroom/violation.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': this.csrfToken
                        },
                        body: JSON.stringify(item)
                    }, 7000);
                    const json = await res.json();
                    if (res.ok && json.success) {
                        this.applyViolationServerResponse(json.data);
                    } else if (res.status >= 400 && res.status < 500) {
                        // Drop invalid/terminated item
                    } else {
                        remaining.push(item);
                    }
                } catch (e) {
                    remaining.push(item);
                }
            }
            localStorage.setItem(this.queueKey, JSON.stringify(remaining));
            if (remaining.length === 0 && navigator.onLine) {
                this.updateConnectionIndicator('connected');
            }
        } finally {
            this.isFlushingQueue = false;
        }
    }

    async sendHeartbeat() {
        if (this.isTerminated || !navigator.onLine) {
            if (!navigator.onLine) this.updateConnectionIndicator('offline');
            return;
        }
        try {
            const res = await this.fetchWithTimeout('/edu/api/classroom/connection-status.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    session_id: this.sessionId,
                    fullscreen_active: ClassroomActivityMonitor.isCurrentlyFullscreen()
                })
            }, 6000);
            const json = await res.json();
            if (res.ok && json.success && json.data) {
                this.updateConnectionIndicator('connected');
                const d = json.data;
                if (typeof d.violation_count !== 'undefined') {
                    this.violationCount = Number(d.violation_count);
                    this.updateViolationBadge(this.violationCount);
                }
                if (d.participation_status === 'REENTRY_APPROVAL_REQUIRED' || d.participation_status === 'BLOCKED') {
                    this.handleReentryRequiredState(d);
                } else if (d.participation_status === 'ENDED') {
                    this.handleTerminatedState(d);
                }
            }
        } catch (err) {
            this.updateConnectionIndicator('reconnecting');
        }
    }

    async exitClassroomVoluntarily() {
        this.isIntentionalExit = true;
        try {
            await this.fetchWithTimeout('/edu/api/classroom/leave.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.csrfToken
                },
                body: JSON.stringify({ session_id: this.sessionId })
            }, 5000);
        } catch (e) {}

        if (ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            try {
                if (document.exitFullscreen) await document.exitFullscreen();
                else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
            } catch (e) {}
        }
        window.location.href = '/edu/student/dashboard.php';
    }

    handleReentryRequiredState(data) {
        if (this.isTerminated && document.getElementById('classroom-reentry-view')) {
            return;
        }
        this.isTerminated = true;
        this.participationStatus = data.participation_status || 'REENTRY_APPROVAL_REQUIRED';
        this.violationCount = Number(data.violation_count ?? this.maxViolations);
        this.updateViolationBadge(this.violationCount);
        this.destroy();

        const warnModalEl = document.getElementById('classroomWarningModal');
        if (warnModalEl) {
            bootstrap.Modal.getInstance(warnModalEl)?.hide();
        }
        if (ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            try {
                if (document.exitFullscreen) document.exitFullscreen();
                else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
            } catch (e) {}
        }

        this.onReentryRequired(data);
    }

    handleTerminatedState(data) {
        if (this.isTerminated && document.getElementById('classroom-terminated-view')) {
            return;
        }
        this.isTerminated = true;
        this.participationStatus = 'ENDED';
        this.violationCount = Number(data.violation_count ?? this.maxViolations);
        this.updateViolationBadge(this.violationCount);
        this.destroy();

        // Hide warning modal if open
        const warnModalEl = document.getElementById('classroomWarningModal');
        if (warnModalEl) {
            bootstrap.Modal.getInstance(warnModalEl)?.hide();
        }

        // Exit fullscreen cleanly
        if (ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            try {
                if (document.exitFullscreen) document.exitFullscreen();
                else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
            } catch (e) {}
        }

        this.onTerminated(data);
    }

    // ------------------------------------------------------------------------
    // UI Indicators & Modals
    // ------------------------------------------------------------------------
    updateViolationBadge(count) {
        const badge = document.getElementById('student-violation-badge');
        const text = document.getElementById('student-violation-count-text');
        if (text) text.textContent = `Violations: ${count}/${this.maxViolations}`;
        if (badge) {
            badge.className = 'badge font-mono px-3 py-2 fw-bold ';
            if (count === 0) badge.className += 'bg-success text-white';
            else if (count === 1) badge.className += 'bg-warning text-dark';
            else badge.className += 'bg-danger text-white';
        }
    }

    updateFullscreenIndicator() {
        const badge = document.getElementById('student-fullscreen-badge');
        const returnBtn = document.getElementById('btn-return-fullscreen');
        if (!badge) return;

        if (!this.capabilities.fullscreenSupported) {
            badge.className = 'badge bg-secondary text-white px-2 py-2';
            badge.innerHTML = '<i class="bi bi-phone me-1"></i>Fullscreen Unsupported';
            if (returnBtn) returnBtn.classList.add('d-none');
            return;
        }

        if (ClassroomActivityMonitor.isCurrentlyFullscreen()) {
            badge.className = 'badge bg-success-subtle text-success border border-success px-2 py-2';
            badge.innerHTML = '<i class="bi bi-fullscreen me-1"></i>Fullscreen Locked';
            if (returnBtn) returnBtn.classList.add('d-none');
        } else {
            badge.className = 'badge bg-warning text-dark px-2 py-2';
            badge.innerHTML = '<i class="bi bi-fullscreen-exit me-1"></i>Fullscreen Exited';
            if (returnBtn) returnBtn.classList.remove('d-none');
        }
    }

    updateConnectionIndicator(state) {
        const el = document.getElementById('student-connection-badge');
        if (!el) return;
        if (state === 'connected') {
            el.className = 'badge bg-success bg-opacity-25 text-white border border-success px-2 py-2';
            el.innerHTML = '<i class="bi bi-wifi me-1 text-success"></i>Connected';
        } else if (state === 'offline') {
            el.className = 'badge bg-danger text-white px-2 py-2';
            el.innerHTML = '<i class="bi bi-wifi-off me-1"></i>Offline (Retrying)';
        } else {
            el.className = 'badge bg-warning text-dark px-2 py-2';
            el.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Reconnecting...';
        }
    }

    showWarningModal(count, message) {
        const modalEl = document.getElementById('classroomWarningModal');
        const titleEl = document.getElementById('warning-modal-title');
        const msgEl = document.getElementById('warning-modal-message');
        const subEl = document.getElementById('warning-modal-subtext');
        const headerEl = document.getElementById('warning-modal-header');
        const continueBtn = document.getElementById('btn-warning-return-fullscreen');

        if (!modalEl || !msgEl) return;

        if (count >= 2 || (this.maxViolations > 1 && count >= this.maxViolations - 1)) {
            if (headerEl) headerEl.className = 'modal-header bg-danger text-white border-0';
            if (titleEl) {
                titleEl.className = 'modal-title fw-bold text-white';
                titleEl.innerHTML = `<i class="bi bi-exclamation-octagon-fill me-2"></i>Final Warning (${count}/${this.maxViolations})`;
            }
            if (subEl) subEl.textContent = 'One more violation will pause classroom access and require instructor re-entry approval.';
        } else {
            if (headerEl) headerEl.className = 'modal-header bg-warning text-dark border-0';
            if (titleEl) {
                titleEl.className = 'modal-title fw-bold text-dark';
                titleEl.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-2"></i>First Warning (${count}/${this.maxViolations})`;
            }
            if (subEl) subEl.textContent = 'Please remain inside the live classroom window and keep fullscreen active.';
        }

        msgEl.textContent = message;

        if (continueBtn) {
            continueBtn.textContent = this.capabilities.fullscreenSupported
                ? 'Return to Fullscreen & Continue'
                : 'Return to Classroom & Continue';
            continueBtn.onclick = async () => {
                if (this.capabilities.fullscreenSupported) {
                    await this.enterFullscreenFromUserGesture();
                }
                bootstrap.Modal.getInstance(modalEl)?.hide();
            };
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }

    static getWarningText(count, maxViolations = 3) {
        if (maxViolations > 1 && count <= 1) {
            return `Warning 1/${maxViolations}: You have left the live classroom or exited fullscreen. Please return to the classroom immediately.`;
        }
        if (count < maxViolations) {
            return `Warning ${count}/${maxViolations}: This is your final warning. One more violation will pause your live classroom access and require staff re-entry approval.`;
        }
        return `Warning ${maxViolations}/${maxViolations}: Maximum violations reached. Classroom access is temporarily blocked until your instructor approves re-entry.`;
    }

    async fetchWithTimeout(url, options = {}, timeoutMs = 7000) {
        const controller = new AbortController();
        const id = setTimeout(() => controller.abort(), timeoutMs);
        try {
            return await fetch(url, Object.assign({}, options, { signal: controller.signal }));
        } finally {
            clearTimeout(id);
        }
    }
}
