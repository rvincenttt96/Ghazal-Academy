const CACHE_NAME = 'educational-panel-sup-v9';
const BASE_PATH = '/dashboard/supervisor/';
const urlsToCache = [
    BASE_PATH,
    '/assets/css/bootstrap.rtl.min.css',
    '/assets/js/bootstrap.min.js'
];

self.addEventListener('install', event => {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(urlsToCache))
            .catch(() => {})
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(names => Promise.all(
            names.filter(n => n !== CACHE_NAME).map(n => caches.delete(n))
        )).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET' || event.request.url.includes('.php')) return;
    event.respondWith(
        caches.match(event.request).then(resp => {
            if (resp) return resp;
            if (!navigator.onLine) {
                return caches.match(BASE_PATH) || new Response('آفلاین هستید.', { status: 503 });
            }
            return fetch(event.request).catch(() => new Response('', { status: 503 }));
        })
    );
});

self.addEventListener('push', event => {
    let data = {};
    if (event.data) {
        try { data = event.data.json(); } catch (e) { data = { body: event.data.text() }; }
    }
    const title = data.title || 'پیام جدید — پنل غزال';
    const options = {
        body: data.body || 'یک پیام یا اعلان جدید در پنل غزال دارید.',
        icon: data.icon || '/assets/icons/pwa-icon-192.png',
        badge: data.badge || '/assets/icons/favicon-32x32.png',
        dir: 'rtl',
        lang: 'fa',
        tag: data.tag || 'ghazal-msg',
        renotify: true,
        silent: false,
        requireInteraction: !!data.requireInteraction,
        vibrate: [160, 80, 160],
        timestamp: Date.now(),
        data: { url: data.url || (BASE_PATH + 'messages.php') }
    };
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(list => {
            list.forEach(c => {
                c.postMessage({ type: 'gzm_push_received', tag: options.tag });
            });
            try {
                if (self.navigator && typeof self.navigator.setAppBadge === 'function' && options.tag !== 'gzm-test') {
                    const p = self.navigator.setAppBadge();
                    if (p && typeof p.catch === 'function') p.catch(() => {});
                }
            } catch (e) {}
            // Always showNotification to satisfy strict iOS WebKit & Android Chrome userVisibleOnly enforcement
            return self.registration.showNotification(title, options);
        })
    );
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || (BASE_PATH + 'messages.php');
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(list => {
            for (const client of list) {
                if (client.url.includes(BASE_PATH) && 'focus' in client) {
                    client.focus();
                    if ('navigate' in client) return client.navigate(targetUrl);
                    return client;
                }
            }
            if (self.clients.openWindow) return self.clients.openWindow(targetUrl);
        })
    );
});
