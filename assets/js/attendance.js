/**
 * EduSync Faculty Live Attendance Controller & Session Manager
 * Supports 3 Secure Attendance Modes:
 * 1. Dynamic QR Code Attendance (QR)
 * 2. 6-Digit Temporary PIN Code Attendance (PIN)
 * 3. Combined QR + PIN Attendance (QR_PIN)
 * 
 * Features:
 * - Dynamic SVG/Canvas QR Code generation with countdown rotation
 * - 6-Digit PIN Display with countdown timer (e.g. "PIN expires in: 00:42")
 * - Independent or synchronized PIN rotation and QR token refreshing
 * - Real-time live status polling (attendees, present/pending counts, failed attempts)
 * - Interactive Leaflet Geo-Fence Map with classroom perimeter circle and live attendee pins
 */

class DynamicQRAttendance {
    constructor(config) {
        this.sessionId = config.sessionId || null;
        this.attendanceMethod = config.attendanceMethod || 'QR'; // 'QR', 'PIN', 'QR_PIN'
        this.expirationSeconds = config.expirationSeconds || 60;
        
        // Element IDs
        this.qrContainerId = config.qrContainerId || 'qr-canvas';
        this.qrTimerElementId = config.qrTimerElementId || 'qr-timer';
        this.pinElementId = config.pinElementId || 'pin-display';
        this.pinTimerElementId = config.pinTimerElementId || 'pin-timer';
        
        this.totalStudentsElementId = config.totalStudentsElementId || 'total-students';
        this.presentCountElementId = config.presentCountElementId || 'attendee-count';
        this.pendingCountElementId = config.pendingCountElementId || 'pending-count';
        this.failedCountElementId = config.failedCountElementId || 'failed-count';
        
        this.qrCountElementId = config.qrCountElementId || 'qr-count';
        this.pinCountElementId = config.pinCountElementId || 'pin-count';
        this.qrPinCountElementId = config.qrPinCountElementId || 'qr-pin-count';
        
        this.attendeeTableBodyId = config.attendeeTableBodyId || 'attendee-list-body';

        this.qrCodeInstance = null;
        this.qrRemainingSeconds = this.expirationSeconds;
        this.pinRemainingSeconds = this.expirationSeconds;
        this.currentPin = config.initialPin || '------';
        
        this.timerInterval = null;
        this.pollInterval = null;
        this.isRefreshing = false;
        this.isRotatingPin = false;

        // Map settings
        this.map = null;
        this.classroomCircle = null;
        this.studentMarkers = [];
        this.classroomData = config.classroom || null;
    }

    init() {
        this.startTimers();
        this.startStatusPolling();
        if (document.getElementById('attendance-map')) {
            this.initMap();
        }
        if (this.currentPin && document.getElementById(this.pinElementId)) {
            this.renderPIN(this.currentPin);
        }
    }

    renderQR(payloadString) {
        const container = document.getElementById(this.qrContainerId);
        if (!container) return;

        container.innerHTML = '';
        if (typeof QRCode !== 'undefined') {
            this.qrCodeInstance = new QRCode(container, {
                text: payloadString,
                width: 250,
                height: 250,
                colorDark: "#0f172a",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.M
            });
        } else {
            container.innerHTML = `<div class="p-3 text-danger">QRCode library is not loaded.</div>`;
        }
    }

    renderPIN(pinCode) {
        this.currentPin = pinCode;
        const pinEl = document.getElementById(this.pinElementId);
        if (!pinEl) return;

        pinEl.innerHTML = '';
        const digits = String(pinCode).split('');
        digits.forEach(d => {
            const box = document.createElement('span');
            box.className = 'pin-digit-box shadow-sm';
            box.textContent = d;
            pinEl.appendChild(box);
        });
    }

    startTimers() {
        if (this.timerInterval) clearInterval(this.timerInterval);

        const formatTime = (secs) => {
            const m = Math.floor(secs / 60);
            const s = secs % 60;
            return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        };

        const updateDisplay = () => {
            // Update QR Timer
            const qrTimerEl = document.getElementById(this.qrTimerElementId);
            if (qrTimerEl) {
                qrTimerEl.textContent = `Expires in: ${this.qrRemainingSeconds} seconds`;
                if (this.qrRemainingSeconds <= 10) {
                    qrTimerEl.classList.add('text-danger', 'fw-bold');
                } else {
                    qrTimerEl.classList.remove('text-danger', 'fw-bold');
                }
            }

            // Update PIN Timer
            const pinTimerEl = document.getElementById(this.pinTimerElementId);
            if (pinTimerEl) {
                pinTimerEl.textContent = `PIN expires in: ${formatTime(this.pinRemainingSeconds)}`;
                if (this.pinRemainingSeconds <= 15) {
                    pinTimerEl.classList.add('text-danger', 'fw-bold');
                } else {
                    pinTimerEl.classList.remove('text-danger', 'fw-bold');
                }
            }

            // Check expirations
            if (this.attendanceMethod === 'QR' || this.attendanceMethod === 'QR_PIN') {
                if (this.qrRemainingSeconds <= 0) {
                    this.refreshToken();
                } else {
                    this.qrRemainingSeconds--;
                }
            }

            if (this.attendanceMethod === 'PIN' || this.attendanceMethod === 'QR_PIN') {
                if (this.pinRemainingSeconds <= 0) {
                    this.rotatePIN();
                } else {
                    this.pinRemainingSeconds--;
                }
            }
        };

        updateDisplay();
        this.timerInterval = setInterval(updateDisplay, 1000);
    }

    async refreshToken() {
        if (this.isRefreshing || !this.sessionId) return;
        this.isRefreshing = true;

        try {
            const res = await EduSync.api(`/edu/api/attendance/refresh-token.php?session_id=${this.sessionId}`);
            if (res.success && res.data) {
                if (res.data.qr_payload) {
                    this.renderQR(res.data.qr_payload);
                }
                if (res.data.pin_code) {
                    this.renderPIN(res.data.pin_code);
                }

                const exp = res.data.expiration_seconds || this.expirationSeconds;
                this.qrRemainingSeconds = exp;
                this.pinRemainingSeconds = exp;

                if (res.data.stats) {
                    this.updateStatsUI(res.data.stats);
                }
            } else {
                EduSync.toast(res.message || 'Token refresh failed', 'warning');
            }
        } catch (err) {
            console.error('Refresh token error:', err);
        } finally {
            this.isRefreshing = false;
        }
    }

    async rotatePIN() {
        if (this.isRotatingPin || !this.sessionId) return;
        this.isRotatingPin = true;

        try {
            const res = await EduSync.api(`/edu/api/attendance/rotate-pin.php?session_id=${this.sessionId}`, 'POST');
            if (res.success && res.data) {
                this.renderPIN(res.data.pin_code);
                this.pinRemainingSeconds = res.data.expiration_seconds || this.expirationSeconds;
                EduSync.toast('New attendance PIN generated.', 'info');

                if (res.data.stats) {
                    this.updateStatsUI(res.data.stats);
                }
            } else {
                EduSync.toast(res.message || 'PIN rotation failed', 'warning');
            }
        } catch (err) {
            console.error('Rotate PIN error:', err);
        } finally {
            this.isRotatingPin = false;
        }
    }

    startStatusPolling() {
        if (this.pollInterval) clearInterval(this.pollInterval);

        const poll = async () => {
            if (!this.sessionId) return;
            try {
                const res = await EduSync.api(`/edu/api/attendance/status.php?session_id=${this.sessionId}`);
                if (res.success && res.data) {
                    this.updateStatsUI(res.data);
                }
            } catch (err) {
                console.error('Polling error:', err);
            }
        };

        poll();
        this.pollInterval = setInterval(poll, 3000);
    }

    updateStatsUI(stats) {
        if (!stats) return;

        const totEl = document.getElementById(this.totalStudentsElementId);
        if (totEl && stats.total_students !== undefined) totEl.textContent = stats.total_students;

        const presEl = document.getElementById(this.presentCountElementId);
        if (presEl && stats.students_present !== undefined) presEl.textContent = stats.students_present;

        const pendEl = document.getElementById(this.pendingCountElementId);
        if (pendEl && stats.students_pending !== undefined) pendEl.textContent = stats.students_pending;

        const failEl = document.getElementById(this.failedCountElementId);
        if (failEl && stats.failed_attempts !== undefined) failEl.textContent = stats.failed_attempts;

        const qrCntEl = document.getElementById(this.qrCountElementId);
        if (qrCntEl && stats.qr_count !== undefined) qrCntEl.textContent = stats.qr_count;

        const pinCntEl = document.getElementById(this.pinCountElementId);
        if (pinCntEl && stats.pin_count !== undefined) pinCntEl.textContent = stats.pin_count;

        const qrPinCntEl = document.getElementById(this.qrPinCountElementId);
        if (qrPinCntEl && stats.qr_pin_count !== undefined) qrPinCntEl.textContent = stats.qr_pin_count;

        // Keep PIN digits in sync
        if (stats.pin_code && stats.pin_code !== this.currentPin) {
            this.renderPIN(stats.pin_code);
        }

        // Update Attendees Table
        const tbody = document.getElementById(this.attendeeTableBodyId);
        if (tbody && Array.isArray(stats.attendees)) {
            if (stats.attendees.length === 0) {
                tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted"><i class="bi bi-person-x me-2"></i>No attendance recorded yet. Waiting for students to check in...</td></tr>`;
            } else {
                tbody.innerHTML = stats.attendees.map((att, idx) => {
                    let methodBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono">QR</span>';
                    if (att.attendance_method === 'PIN') {
                        methodBadge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle font-mono">PIN</span>';
                    } else if (att.attendance_method === 'QR_PIN') {
                        methodBadge = '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle font-mono">QR + PIN</span>';
                    }

                    const distText = att.distance_meters !== null && att.distance_meters !== undefined 
                        ? `${Math.round(att.distance_meters)}m` 
                        : (att.calculated_distance ? `${Math.round(att.calculated_distance)}m` : 'Verified');

                    return `
                        <tr>
                            <td><strong>${idx + 1}</strong></td>
                            <td>
                                <div class="fw-semibold text-dark">${att.student_name}</div>
                                <small class="text-muted font-mono">${att.register_number}</small>
                            </td>
                            <td>${methodBadge}</td>
                            <td>
                                <span class="badge bg-success-subtle text-success fw-bold font-mono">
                                    <i class="bi bi-geo-alt-fill me-1"></i>${distText}
                                </span>
                            </td>
                            <td><small class="text-muted">${att.marked_at_formatted || att.marked_at}</small></td>
                            <td><span class="badge bg-success text-white">✓ Present</span></td>
                        </tr>
                    `;
                }).join('');
            }

            // Update Map Markers if map is initialized
            this.updateMapMarkers(stats.attendees, stats.classroom);
        }
    }

    initMap() {
        const mapEl = document.getElementById('attendance-map');
        if (!mapEl || typeof L === 'undefined') return;
        if (this.map) return;

        const defaultLat = this.classroomData?.latitude || 12.97159870;
        const defaultLon = this.classroomData?.longitude || 77.59456270;
        const radius = this.classroomData?.allowed_radius || 50;

        this.map = L.map('attendance-map').setView([defaultLat, defaultLon], 18);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 21,
            attribution: '&copy; OpenStreetMap'
        }).addTo(this.map);

        // Classroom Pin
        const classIcon = L.divIcon({
            html: '<div style="background:#2563eb; color:white; border-radius:50%; width:34px; height:34px; display:flex; align-items:center; justify-content:center; box-shadow:0 3px 8px rgba(0,0,0,0.3); border:2px solid white;"><i class="bi bi-building"></i></div>',
            className: '',
            iconSize: [34, 34],
            iconAnchor: [17, 17]
        });

        L.marker([defaultLat, defaultLon], { icon: classIcon })
            .addTo(this.map)
            .bindPopup(`<b>${this.classroomData?.name || 'Classroom'}</b><br>Perimeter Radius: ${radius}m`)
            .openPopup();

        // Geo-Fence Perimeter Circle
        this.classroomCircle = L.circle([defaultLat, defaultLon], {
            color: '#2563eb',
            fillColor: '#3b82f6',
            fillOpacity: 0.15,
            radius: radius,
            weight: 2,
            dashArray: '4, 6'
        }).addTo(this.map);
    }

    updateMapMarkers(attendees, classroom) {
        if (!this.map || !Array.isArray(attendees)) return;

        // Clear previous markers
        this.studentMarkers.forEach(m => this.map.removeLayer(m));
        this.studentMarkers = [];

        attendees.forEach(a => {
            const lat = parseFloat(a.latitude || a.student_latitude);
            const lng = parseFloat(a.longitude || a.student_longitude);
            if (!lat || !lng) return;

            const marker = L.circleMarker([lat, lng], {
                radius: 7,
                fillColor: '#10b981',
                color: '#ffffff',
                weight: 2,
                opacity: 1,
                fillOpacity: 0.95
            }).addTo(this.map);

            const dist = a.distance_meters || a.calculated_distance || 'In range';
            const method = a.attendance_method || 'QR';
            marker.bindPopup(`
                <div style="font-size:12px;">
                    <strong>${a.student_name}</strong> (${a.register_number})<br>
                    Method: <b>${method}</b><br>
                    Distance: <b>${dist}m</b><br>
                    Time: ${a.marked_at_formatted || a.marked_at}
                </div>
            `);

            this.studentMarkers.push(marker);
        });
    }

    destroy() {
        if (this.timerInterval) clearInterval(this.timerInterval);
        if (this.pollInterval) clearInterval(this.pollInterval);
        if (this.map) {
            this.map.remove();
            this.map = null;
        }
    }
}

window.DynamicQRAttendance = DynamicQRAttendance;
