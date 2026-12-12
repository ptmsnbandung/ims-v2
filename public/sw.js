const SW_VERSION = 'ims-pwa-v2';

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

// Network passthrough required for Chrome PWA installability; never buffers SSE streams or mutations
self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;
    if (url.pathname.includes('/stream') || req.headers.get('accept') === 'text/event-stream') return;

    event.respondWith(
        fetch(req).catch(() => {
            if (req.mode === 'navigate') {
                return new Response(
                    '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline - IMS MSN</title><style>body{font-family:system-ui,sans-serif;background:#032b35;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center}.card{max-width:340px;background:#0b141a;border:1px solid #1e293b;border-radius:16px;padding:24px}button{margin-top:16px;background:#10b981;color:#fff;border:0;border-radius:10px;padding:10px 18px;font-weight:700;cursor:pointer}</style></head><body><div class="card"><h3>Koneksi Terputus</h3><p style="font-size:13px;color:#94a3b8">Periksa koneksi internet Anda lalu muat ulang IMS.</p><button onclick="location.reload()">Muat Ulang</button></div></body></html>',
                    { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
                );
            }
            return Response.error();
        })
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || '/admin/whatsapp-chat';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if (client.url.includes('/admin/whatsapp-chat') && 'focus' in client) {
                    return client.focus();
                }
            }
            for (const client of clients) {
                if ('focus' in client && 'navigate' in client) {
                    return client.navigate(targetUrl).then(() => client.focus());
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
        })
    );
});
