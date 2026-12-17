// Tự động gỡ bỏ Service Worker cũ và dọn sạch cache để tránh lỗi hủy tải CSS/JS trên trình duyệt.
self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.map((k) => caches.delete(k))))
            .then(() => self.registration.unregister())
    );
});
