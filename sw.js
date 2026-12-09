/**
 * EduSync Service Worker
 * Handles background push notifications, notification clicks, and offline app shell caching.
 */
const CACHE_NAME = 'edusync-v1';
const PRECACHE_URLS = [
    '/edu/',
    '/edu/manifest.json'
];

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => {
            return cache.addAll(PRECACHE_URLS).catch(() => {});
        }).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(self.clients.claim());
});

// Handle Background Web Push Notifications
self.addEventListener('push', event => {
    let payload = {
        title: 'EduSync Notification',
        body: 'You have a new academic update.',
        icon: '/edu/assets/images/logo.png',
        badge: '/edu/assets/images/logo.png',
        data: { url: '/edu/' }
    };

    if (event.data) {
        try {
            const json = event.data.json();
            payload = Object.assign(payload, json);
        } catch (e) {
            payload.body = event.data.text();
        }
    }

    const options = {
        body: payload.body,
        icon: payload.icon || '/edu/assets/images/logo.png',
        badge: payload.badge || '/edu/assets/images/logo.png',
        vibrate: [200, 100, 200],
        data: payload.data || { url: '/edu/' },
        actions: [
            { action: 'open', title: 'View Details' },
            { action: 'close', title: 'Dismiss' }
        ]
    };

    event.waitUntil(
        self.registration.showNotification(payload.title, options)
    );
});

// Handle Notification Click
self.addEventListener('notificationclick', event => {
    event.notification.close();

    if (event.action === 'close') return;

    const targetUrl = (event.notification.data && event.notification.data.url) 
        ? event.notification.data.url 
        : '/edu/';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(windowClients => {
            for (let client of windowClients) {
                if (client.url.includes('/edu/') && 'focus' in client) {
                    client.navigate(targetUrl);
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
