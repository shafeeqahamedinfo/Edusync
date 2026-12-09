/**
 * EduSync Student Attendance Scanner & Verification Orchestrator
 * Supports 3 Secure Modes:
 * 1. Dynamic QR Code Scanning (Camera + Payload Parser)
 * 2. 6-Digit PIN Code Submission
 * 3. Combined QR + PIN Verification
 * 
 * Complies with Enhanced Attendance Specification:
 * - Server-side Haversine Geo-Fence Verification
 * - High-precision GPS accuracy check
 * - Anti-replay and anti-duplicate detection
 * - Clear granular rejection/verification feedbacks
 */

class StudentQRScanner {
    constructor(config) {
        this.readerElementId = config.readerElementId || 'reader';
        this.statusElementId = config.statusElementId || 'scanner-status';
        this.resultContainerId = config.resultContainerId || 'scan-result-container';
        
        this.html5QrCode = null;
        this.isProcessing = false;
        this.isCameraActive = false;
        this.cachedQrPayload = null;
    }

    async startCamera() {
        const statusEl = document.getElementById(this.statusElementId);
        if (statusEl) {
            statusEl.innerHTML = `
                <div class="d-flex align-items-center justify-content-center gap-2 text-primary py-2">
                    <div class="spinner-border spinner-border-sm" role="status"></div>
                    <span class="fw-semibold">Requesting camera permission & initializing feed...</span>
                </div>
            `;
        }

        try {
            if (typeof Html5Qrcode === 'undefined') {
                throw new Error("Html5Qrcode scanner library is not loaded.");
            }

            this.html5QrCode = new Html5Qrcode(this.readerElementId);

            const qrConfig = {
                fps: 12,
                qrbox: (viewfinderWidth, viewfinderHeight) => {
                    const minEdge = Math.min(viewfinderWidth, viewfinderHeight);
                    const qrboxSize = Math.floor(minEdge * 0.75);
                    return { width: qrboxSize, height: qrboxSize };
                },
                aspectRatio: 1.0
            };

            await this.html5QrCode.start(
                { facingMode: "environment" },
                qrConfig,
                (decodedText) => this.onScanSuccess(decodedText),
                (errorMessage) => {
                    // Ongoing frame scanning non-match
                }
            );

            this.isCameraActive = true;
            if (statusEl) {
                statusEl.innerHTML = `
                    <div class="alert alert-success border-0 py-2 px-3 small d-flex align-items-center justify-content-center gap-2 mb-0 shadow-sm">
                        <span class="pulse-indicator"></span>
                        <strong class="text-success"><i class="bi bi-camera-video me-1"></i>Camera Active:</strong> Align QR code inside frame
                    </div>
                `;
            }
        } catch (err) {
            console.error("Camera startup error:", err);
            this.isCameraActive = false;
            if (statusEl) {
                statusEl.innerHTML = `
                    <div class="alert alert-warning py-3 px-3 small border-0 shadow-sm text-start">
                        <div class="d-flex align-items-center gap-2 mb-2 text-warning-emphasis fw-bold">
                            <i class="bi bi-camera-video-off fs-5"></i>
                            <span>Camera Access Notice</span>
                        </div>
                        <p class="mb-2 text-secondary">
                            ${err.message || "Could not access device camera."} Please allow camera permissions in your browser.
                        </p>
                        <div class="small text-muted">
                            <i class="bi bi-info-circle me-1"></i>You can also test with the simulated payload helper below.
                        </div>
                    </div>
                `;
            }
        }
    }

    async stopCamera() {
        if (this.html5QrCode && this.isCameraActive) {
            try {
                await this.html5QrCode.stop();
                this.isCameraActive = false;
            } catch (err) {
                console.error("Error stopping camera:", err);
            }
        }
    }

    /**
     * Parse raw scanned text into { session_id, session_code, token, expires_at }
     */
    parsePayload(rawText) {
        if (!rawText) return null;
        rawText = rawText.trim();

        // 1. JSON format
        if (rawText.startsWith('{') && rawText.endsWith('}')) {
            try {
                const json = JSON.parse(rawText);
                const session = json.session_code || json.session_id;
                const token = json.token || json.qr_token;
                if (session && token) {
                    return {
                        sessionId: session,
                        sessionCode: json.session_code || session,
                        token: token,
                        expiresAt: json.expires_at || null
                    };
                }
            } catch (e) {}
        }

        // 2. Line-based format (EDUSYNC\nSESSION: ...\nTOKEN: ...\nEXPIRES: ...)
        const lines = rawText.split(/\r?\n/);
        let sessionVal = null;
        let tokenVal = null;
        let expiresVal = null;

        for (const line of lines) {
            const trimmed = line.trim();
            // Handle key: val or key=val
            let delimiter = null;
            if (trimmed.includes(':')) delimiter = ':';
            else if (trimmed.includes('=')) delimiter = '=';

            if (delimiter) {
                const parts = trimmed.split(delimiter);
                const key = parts[0].trim().toUpperCase();
                const val = parts.slice(1).join(delimiter).trim();

                if (key === 'SESSION' || key === 'SESSION_CODE' || key === 'SESSION_ID') {
                    sessionVal = val;
                } else if (key === 'TOKEN' || key === 'QR_TOKEN') {
                    tokenVal = val;
                } else if (key === 'EXPIRES' || key === 'EXPIRES_AT') {
                    expiresVal = val;
                }
            }
        }

        if (sessionVal && tokenVal) {
            return {
                sessionId: sessionVal,
                sessionCode: sessionVal,
                token: tokenVal,
                expiresAt: expiresVal
            };
        }

        return null;
    }

    /**
     * Acquire GPS coordinates with high accuracy or fall back to simulation coordinates
     */
    async acquireGPS() {
        let coords = null;
        try {
            coords = await EduSyncGeo.getLocation(100);
        } catch (geoError) {
            console.warn("GPS acquisition notice:", geoError);

            // Check if test coordinate provided in manual test form
            const testLat = document.getElementById('test-lat')?.value;
            const testLon = document.getElementById('test-lon')?.value;
            const testAcc = document.getElementById('test-acc')?.value || 8;

            if (testLat && testLon && !isNaN(parseFloat(testLat))) {
                coords = {
                    latitude: parseFloat(testLat),
                    longitude: parseFloat(testLon),
                    accuracy: parseFloat(testAcc)
                };
                EduSync.toast("Using simulated test coordinates.", "info");
            } else {
                let failMessage = "Location permission is required for attendance verification.";
                if (geoError.code === 'PERMISSION_DENIED') {
                    failMessage = "Unable to verify your location.\n\nPlease enable location permission in your browser and try again.";
                } else if (geoError.code === 'LOW_ACCURACY') {
                    failMessage = "Location accuracy is too low. Please move to an area with better GPS reception and try again.";
                } else if (geoError.message) {
                    failMessage = geoError.message;
                }
                throw new Error(failMessage);
            }
        }
        return coords;
    }

    /**
     * QR Scan Success Handler
     */
    async onScanSuccess(qrText) {
        if (this.isProcessing) return;
        this.isProcessing = true;

        await this.stopCamera();

        const statusEl = document.getElementById(this.statusElementId);
        if (statusEl) {
            statusEl.innerHTML = `
                <div class="card card-custom p-3 border-primary mb-3 bg-light">
                    <div class="d-flex align-items-center gap-2 text-primary fw-semibold mb-1">
                        <i class="bi bi-qr-code-scan"></i>
                        <span>QR Code Detected!</span>
                    </div>
                    <div class="small text-muted mb-2">
                        Validating QR credentials and acquiring GPS coordinates...
                    </div>
                    <div class="d-flex align-items-center gap-2 text-secondary small">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <span>Acquiring high-precision GPS coordinates...</span>
                    </div>
                </div>
            `;
        }

        // 1. Parse QR payload
        const payload = this.parsePayload(qrText);
        if (!payload) {
            this.showResult(false, "Invalid attendance QR code.", null);
            this.isProcessing = false;
            return;
        }

        this.cachedQrPayload = payload;

        // Check if active session is QR_PIN mode: prompt for PIN before marking
        const currentSessionMethod = window.activeSessionMethod || 'QR';
        if (currentSessionMethod === 'QR_PIN') {
            const qrPinStep = document.getElementById('qr-pin-step-container');
            if (qrPinStep) {
                qrPinStep.style.display = 'block';
                if (statusEl) {
                    statusEl.innerHTML = `
                        <div class="alert alert-info border-0 p-3 mb-3 small d-flex align-items-center gap-2">
                            <i class="bi bi-key-fill fs-5 text-primary"></i>
                            <div>
                                <strong>Step 1 Complete: QR Scanned!</strong><br>
                                Please enter the 6-digit PIN displayed on the classroom screen to complete QR + PIN attendance.
                            </div>
                        </div>
                    `;
                }
                const pinInput = document.getElementById('qr-pin-code-input');
                if (pinInput) pinInput.focus();
                this.isProcessing = false;
                return;
            }
        }

        // 2. Acquire GPS & Mark Attendance (for QR-only mode)
        let coords;
        try {
            coords = await this.acquireGPS();
        } catch (err) {
            this.showResult(false, err.message, null);
            this.isProcessing = false;
            return;
        }

        // 3. Submit to server
        if (statusEl) {
            statusEl.innerHTML = `
                <div class="d-flex align-items-center justify-content-center gap-2 text-primary py-3">
                    <div class="spinner-border spinner-border-sm" role="status"></div>
                    <span class="fw-semibold">Computing server-side Haversine distance & validating geo-fence...</span>
                </div>
            `;
        }

        try {
            const apiRes = await EduSync.api('/edu/api/attendance/mark.php', 'POST', {
                session_id: payload.sessionId,
                qr_token: payload.token,
                latitude: coords.latitude,
                longitude: coords.longitude,
                accuracy: coords.accuracy
            });

            if (apiRes.success) {
                this.showResult(true, apiRes.message || "✓ Attendance Marked Successfully", apiRes.data);
            } else {
                this.showResult(false, apiRes.message || "Attendance verification failed.", apiRes.data);
            }
        } catch (netErr) {
            this.showResult(false, "Server communication error: " + (netErr.message || 'Network failure'), null);
        } finally {
            this.isProcessing = false;
        }
    }

    /**
     * PIN-only Submission Handler (Section 6 & 7)
     */
    async submitPinAttendance(pinCode, sessionId = null) {
        if (this.isProcessing) return;
        this.isProcessing = true;

        pinCode = String(pinCode).trim();
        if (!/^\d{4}$|^\d{6}$/.test(pinCode)) {
            EduSync.toast('Please enter a valid 4-digit or 6-digit attendance PIN.', 'warning');
            this.isProcessing = false;
            return;
        }

        const statusEl = document.getElementById(this.statusElementId);
        if (statusEl) {
            statusEl.innerHTML = `
                <div class="d-flex align-items-center justify-content-center gap-2 text-primary py-3">
                    <div class="spinner-border spinner-border-sm" role="status"></div>
                    <span class="fw-semibold">Validating PIN & acquiring GPS coordinates...</span>
                </div>
            `;
        }

        // 1. Acquire GPS Location (Section 7: PIN Correct -> Request Location -> Get GPS)
        let coords;
        try {
            coords = await this.acquireGPS();
        } catch (err) {
            this.showResult(false, err.message, null);
            this.isProcessing = false;
            return;
        }

        // 2. Submit PIN & Location to server for Geo-Fence check
        try {
            const apiRes = await EduSync.api('/edu/api/attendance/mark.php', 'POST', {
                session_id: sessionId,
                pin_code: pinCode,
                latitude: coords.latitude,
                longitude: coords.longitude,
                accuracy: coords.accuracy
            });

            if (apiRes.success) {
                this.showResult(true, apiRes.message || "✓ Attendance Marked Successfully", apiRes.data);
            } else {
                this.showResult(false, apiRes.message || "Attendance verification failed.", apiRes.data);
            }
        } catch (netErr) {
            this.showResult(false, "Server communication error: " + (netErr.message || 'Network failure'), null);
        } finally {
            this.isProcessing = false;
        }
    }

    /**
     * QR + PIN Combined Submission Handler (Section 8)
     */
    async submitQRPinAttendance(pinCode) {
        if (this.isProcessing) return;
        this.isProcessing = true;

        pinCode = String(pinCode).trim();
        if (!/^\d{4}$|^\d{6}$/.test(pinCode)) {
            EduSync.toast('Please enter a valid 4-digit or 6-digit attendance PIN.', 'warning');
            this.isProcessing = false;
            return;
        }

        if (!this.cachedQrPayload) {
            EduSync.toast('Please scan the QR code first.', 'warning');
            this.isProcessing = false;
            return;
        }

        // 1. Acquire GPS Coordinates
        let coords;
        try {
            coords = await this.acquireGPS();
        } catch (err) {
            this.showResult(false, err.message, null);
            this.isProcessing = false;
            return;
        }

        // 2. Submit QR + PIN + GPS to server
        try {
            const apiRes = await EduSync.api('/edu/api/attendance/mark.php', 'POST', {
                session_id: this.cachedQrPayload.sessionId,
                qr_token: this.cachedQrPayload.token,
                pin_code: pinCode,
                latitude: coords.latitude,
                longitude: coords.longitude,
                accuracy: coords.accuracy
            });

            if (apiRes.success) {
                this.showResult(true, apiRes.message || "✓ Attendance Marked Successfully", apiRes.data);
            } else {
                this.showResult(false, apiRes.message || "Attendance verification failed.", apiRes.data);
            }
        } catch (netErr) {
            this.showResult(false, "Server communication error: " + (netErr.message || 'Network failure'), null);
        } finally {
            this.isProcessing = false;
        }
    }

    /**
     * Display Result Card with exact wording matching Section 3, 7, 8, 10, 12
     */
    showResult(success, message, data = null) {
        const resultEl = document.getElementById(this.resultContainerId);
        const statusEl = document.getElementById(this.statusElementId);

        if (statusEl) statusEl.innerHTML = '';
        if (!resultEl) return;

        resultEl.style.display = 'block';

        if (success) {
            const distance = data?.distance !== undefined ? data.distance : (data?.calculated_distance !== undefined ? data.calculated_distance : 0);
            const radius = data?.allowed_radius || 50;
            const accuracy = data?.gps_accuracy || 8;
            const method = data?.attendance_method || 'QR';

            const qrBadge = (data?.qr_verified === 'YES') ? '<span class="badge bg-success-subtle text-success">YES</span>' : '<span class="badge bg-light text-muted border">N/A</span>';
            const pinBadge = (data?.pin_verified === 'YES') ? '<span class="badge bg-success-subtle text-success">YES</span>' : '<span class="badge bg-light text-muted border">N/A</span>';

            resultEl.innerHTML = `
                <div class="card card-custom border-success p-4 text-center shadow-lg animate__animated animate__fadeIn">
                    <div class="d-inline-flex align-items-center justify-content-center bg-success text-white rounded-circle mx-auto mb-3 shadow" style="width: 72px; height: 72px;">
                        <i class="bi bi-check-lg fs-1 fw-bold"></i>
                    </div>

                    <h3 class="fw-bold text-success mb-1">✓ Attendance Marked Successfully</h3>
                    <p class="text-secondary fw-semibold mb-3">You are inside the permitted classroom area.<br><span class="badge bg-success-subtle text-success fs-6 mt-1">Distance: ${distance} meters (Radius: ${radius}m)</span></p>

                    <div class="bg-light rounded-3 p-3 mb-4 text-start small border">
                        <div class="row g-2">
                            <div class="col-6">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">Attendance Status</span>
                                <strong class="text-success"><i class="bi bi-patch-check-fill me-1"></i>PRESENT</strong>
                            </div>
                            <div class="col-6">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">Method</span>
                                <span class="badge bg-primary font-mono">${method}</span>
                            </div>
                            <div class="col-4">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">QR Verified</span>
                                ${qrBadge}
                            </div>
                            <div class="col-4">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">PIN Verified</span>
                                ${pinBadge}
                            </div>
                            <div class="col-4">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">Geo Verified</span>
                                <span class="badge bg-success-subtle text-success">YES</span>
                            </div>
                            <div class="col-6 mt-2">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">Distance from Classroom</span>
                                <span class="fw-bold font-mono text-dark">${distance} meters</span>
                            </div>
                            <div class="col-6 mt-2">
                                <span class="text-muted d-block x-small text-uppercase fw-bold">GPS Accuracy</span>
                                <span class="fw-bold font-mono text-secondary">${accuracy} meters</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-center gap-2">
                        <a href="/edu/student/attendance.php" class="btn btn-primary px-4 fw-bold">
                            <i class="bi bi-journal-check me-1"></i>View Attendance History
                        </a>
                    </div>
                </div>
            `;
        } else {
            // Check if duplicate attendance
            const isDuplicate = message.includes('Already Recorded') || message.includes('already marked');
            const isOutsideGeo = message.includes('outside the permitted') || message.includes('outside the classroom');

            let headerTitle = "✕ Attendance Rejected";
            let iconClass = "bi-x-circle-fill text-danger";
            let borderClass = "border-danger";

            if (isDuplicate) {
                headerTitle = "Attendance Already Recorded";
                iconClass = "bi-exclamation-circle-fill text-warning";
                borderClass = "border-warning";
            }

            resultEl.innerHTML = `
                <div class="card card-custom ${borderClass} p-4 text-center shadow-lg animate__animated animate__fadeIn">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mx-auto mb-3" style="width: 64px; height: 64px;">
                        <i class="bi ${iconClass} fs-1"></i>
                    </div>

                    <h4 class="fw-bold mb-2">${headerTitle}</h4>
                    <div class="alert alert-light border p-3 small text-secondary mb-3 text-start whitespace-pre-line" style="white-space: pre-line;">
                        ${message}
                    </div>

                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="location.reload()">
                            <i class="bi bi-arrow-clockwise me-1"></i>Try Again
                        </button>
                    </div>
                </div>
            `;
        }

        resultEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

window.StudentQRScanner = StudentQRScanner;
