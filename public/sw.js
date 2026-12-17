// Service Worker an toàn — CHỈ cache tài nguyên tĩnh (/assets/*).
// TUYỆT ĐỐI KHÔNG cache trang HTML xác thực, /api/*, /media/*, /admin/* hoặc dữ liệu cá nhân.

const STATIC_CACHE = 'ourdays-static-v1';
const SAFE_STATIC_PREFIX = '/assets/';

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((k) => k !== STATIC_CACHE).map((k) => caches.delete(k)))
        )
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin || !url.pathname.startsWith(SAFE_STATIC_PREFIX)) {
        return; // Luôn đi thẳng network cho mọi dữ liệu động và riêng tư
    }

    event.respondWith(
        caches.open(STATIC_CACHE).then(async (cache) => {
            const cached = await cache.match(req);
            if (cached) return cached;
            const networkRes = await fetch(req);
            if (networkRes.ok) {
                cache.put(req, networkRes.clone());
            }
            return networkRes;
        })
    );
});

// Xóa sạch cache khi nhận thông điệp đăng xuất từ ứng dụng
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'CLEAR_CACHES') {
        event.waitUntil(caches.keys().then((keys) => Promise.all(keys.map((k) => caches.delete(k)))));
    }
});
