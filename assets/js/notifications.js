/**
 * EduSync Notifications, Alarms & Sound System
 * Full-featured Web Notifications API, Web Audio API chime synthesizer,
 * live AJAX polling, and Service Worker / Web Push integration.
 */
(function() {
    'use strict';

    const EduNotifications = {
        lastNotificationId: 0,
        pollingInterval: null,
        audioContext: null,
        soundEnabled: true,
        soundVolume: 0.8,
        soundTone: 'chime', // 'chime', 'bell', 'beep', 'alarm'
        browserNotificationsEnabled: false,
        swRegistration: null,

        init() {
            // Read stored sound settings from localStorage
            try {
                const storedSound = localStorage.getItem('edusync_sound_enabled');
                if (storedSound !== null) this.soundEnabled = storedSound === 'true';

                const storedVol = localStorage.getItem('edusync_sound_volume');
                if (storedVol !== null) this.soundVolume = parseFloat(storedVol);

                const storedTone = localStorage.getItem('edusync_sound_tone');
                if (storedTone) this.soundTone = storedTone;
            } catch (e) {}

            this.checkPermissionStatus();
            this.registerServiceWorker();

            // Ensure no on-screen notification popups exist
            const residualToast = document.getElementById('edusyncToastContainer');
            if (residualToast) residualToast.remove();

            this.startPolling();
            this.attachGlobalEventListeners();

            // Store initial max notification ID from DOM if present
            const notifItems = document.querySelectorAll('[data-notification-id]');
            notifItems.forEach(item => {
                const id = parseInt(item.getAttribute('data-notification-id'), 10);
                if (id > this.lastNotificationId) this.lastNotificationId = id;
            });
        },

        checkPermissionStatus() {
            if (!("Notification" in window)) {
                this.browserNotificationsEnabled = false;
                return 'unsupported';
            }
            this.browserNotificationsEnabled = Notification.permission === 'granted';
            return Notification.permission;
        },

        async requestPermission() {
            if (!("Notification" in window)) {
                alert("Desktop notifications are not supported in this browser.");
                return 'unsupported';
            }
            try {
                const perm = await Notification.requestPermission();
                this.browserNotificationsEnabled = perm === 'granted';
                // Quiet activation: No on-screen popup
                return perm;
            } catch (e) {
                console.error("Notification permission error:", e);
                return 'denied';
            }
        },

        // Web Audio API Synthesizer (Instant, reliable, zero external asset dependencies)
        getAudioContext() {
            if (!this.audioContext) {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (AudioCtx) {
                    this.audioContext = new AudioCtx();
                }
            }
            if (this.audioContext && this.audioContext.state === 'suspended') {
                this.audioContext.resume();
            }
            return this.audioContext;
        },

        playSound(overrideTone = null) {
            if (!this.soundEnabled || this.soundVolume <= 0) return;
            const ctx = this.getAudioContext();
            if (!ctx) return;

            const tone = overrideTone || this.soundTone;
            const now = ctx.currentTime;
            const masterGain = ctx.createGain();
            masterGain.gain.setValueAtTime(this.soundVolume, now);
            masterGain.connect(ctx.destination);

            if (tone === 'chime') {
                // Two-tone pleasant ascending chime (E5 -> B5)
                [659.25, 987.77].forEach((freq, i) => {
                    const osc = ctx.createOscillator();
                    const noteGain = ctx.createGain();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(freq, now + (i * 0.12));
                    noteGain.gain.setValueAtTime(0, now + (i * 0.12));
                    noteGain.gain.linearRampToValueAtTime(0.5, now + (i * 0.12) + 0.02);
                    noteGain.gain.exponentialRampToValueAtTime(0.001, now + (i * 0.12) + 0.5);
                    osc.connect(noteGain);
                    noteGain.connect(masterGain);
                    osc.start(now + (i * 0.12));
                    osc.stop(now + (i * 0.12) + 0.55);
                });
            } else if (tone === 'bell') {
                // Resonant bell chime (A5 with metallic overtone)
                const osc1 = ctx.createOscillator();
                const osc2 = ctx.createOscillator();
                const gain = ctx.createGain();
                osc1.type = 'sine';
                osc1.frequency.setValueAtTime(880, now);
                osc2.type = 'triangle';
                osc2.frequency.setValueAtTime(1760, now);
                gain.gain.setValueAtTime(0.6, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.9);
                osc1.connect(gain);
                osc2.connect(gain);
                gain.connect(masterGain);
                osc1.start(now);
                osc2.start(now);
                osc1.stop(now + 0.95);
                osc2.stop(now + 0.95);
            } else if (tone === 'alarm') {
                // Urgent alert pulse (3 quick double-beeps)
                for (let i = 0; i < 3; i++) {
                    const t = now + (i * 0.22);
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'square';
                    osc.frequency.setValueAtTime(950, t);
                    gain.gain.setValueAtTime(0.3, t);
                    gain.gain.exponentialRampToValueAtTime(0.001, t + 0.12);
                    osc.connect(gain);
                    gain.connect(masterGain);
                    osc.start(t);
                    osc.stop(t + 0.13);
                }
            } else {
                // Subtle clean beep
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(800, now);
                gain.gain.setValueAtTime(0.4, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
                osc.connect(gain);
                gain.connect(masterGain);
                osc.start(now);
                osc.stop(now + 0.26);
            }
        },

        showLocalNotification(title, options = {}) {
            // Notifications are quietly recorded and delivered to the navbar badge and Notification Center.
            // On-screen notification popups are disabled per user preference.
            this.playSound();
        },

        showInPageToast(title, message, targetUrl) {
            // On-screen notification popups removed per user preference.
            const toastContainer = document.getElementById('edusyncToastContainer');
            if (toastContainer) {
                toastContainer.remove();
            }
        },

        startPolling() {
            // Immediate check once
            this.pollForUpdates();

            // Periodic poll every 20 seconds
            if (this.pollingInterval) clearInterval(this.pollingInterval);
            this.pollingInterval = setInterval(() => {
                // If tab is in background, can still poll normally
                this.pollForUpdates();
            }, 20000);
        },

        async pollForUpdates() {
            try {
                const res = await fetch(`/edu/api/notifications/poll.php?last_id=${this.lastNotificationId}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!data.success) return;

                const result = data.data;

                // Update unread badges
                this.updateUnreadBadge(result.unread_count || 0);

                // Update sync preferences if provided
                if (result.preferences) {
                    // Update sound preference from server if user hasn't explicitly overridden
                }

                // If new notifications arrived
                if (result.new_notifications && result.new_notifications.length > 0) {
                    result.new_notifications.forEach(item => {
                        if (item.id > this.lastNotificationId) {
                            this.lastNotificationId = item.id;
                            // Trigger notification + audio
                            this.showLocalNotification(item.title, {
                                body: item.message,
                                target_url: item.target_url,
                                priority: item.priority
                            });
                        }
                    });

                    // If user is currently on the notifications page, refresh the list dynamically
                    if (window.EduNotificationsPage && typeof window.EduNotificationsPage.reloadList === 'function') {
                        window.EduNotificationsPage.reloadList();
                    }
                }
            } catch (err) {
                // Silent network failure tolerance
            }
        },

        updateUnreadBadge(count) {
            const badge = document.getElementById('navbarNotificationBadge');
            const sidebarBadge = document.getElementById('sidebarNotificationBadge');

            [badge, sidebarBadge].forEach(el => {
                if (!el) return;
                if (count > 0) {
                    el.textContent = count > 99 ? '99+' : count;
                    el.classList.remove('d-none');
                } else {
                    el.textContent = '0';
                    el.classList.add('d-none');
                }
            });
        },

        // Service Worker & Web Push Registration
        async registerServiceWorker() {
            if (!('serviceWorker' in navigator)) return;
            try {
                const reg = await navigator.serviceWorker.register('/edu/sw.js', { scope: '/edu/' });
                this.swRegistration = reg;
            } catch (err) {
                console.log("Service Worker registration skipped:", err);
            }
        },

        async subscribePush() {
            if (!this.swRegistration) {
                await this.registerServiceWorker();
            }
            if (!this.swRegistration || !('pushManager' in this.swRegistration)) {
                throw new Error("Web Push is not supported in this browser.");
            }

            // Standard VAPID public key
            const applicationServerKey = 'BEl62iUYgUivxIkv69yViEuiBIa-Ib9-SkvMeAtA3LFgDzkrxZJjSgSnfckjBJuBkr3qBUYIHBQFLXYp5Nksh8U';

            const subscription = await this.swRegistration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: this.urlB64ToUint8Array(applicationServerKey)
            });

            // Send subscription to server
            const res = await fetch('/edu/api/notifications/subscribe.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(subscription)
            });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || "Failed to save push subscription.");
            return subscription;
        },

        async unsubscribePush() {
            if (!this.swRegistration) return;
            const sub = await this.swRegistration.pushManager.getSubscription();
            if (sub) {
                await fetch('/edu/api/notifications/unsubscribe.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ endpoint: sub.endpoint })
                });
                await sub.unsubscribe();
            }
        },

        urlB64ToUint8Array(base64String) {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
            const rawData = window.atob(base64);
            const outputArray = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) {
                outputArray[i] = rawData.charCodeAt(i);
            }
            return outputArray;
        },

        attachGlobalEventListeners() {
            // First user interaction initializes Web Audio Context
            const unlockAudio = () => {
                this.getAudioContext();
                document.removeEventListener('click', unlockAudio);
                document.removeEventListener('keydown', unlockAudio);
            };
            document.addEventListener('click', unlockAudio);
            document.addEventListener('keydown', unlockAudio);
        },

        escapeHtml(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
    };

    // Export to global scope
    window.EduNotifications = EduNotifications;

    // Auto-initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => EduNotifications.init());
    } else {
        EduNotifications.init();
    }
})();
