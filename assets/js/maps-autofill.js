/**
 * Tự động trích xuất Vĩ độ (Latitude) & Kinh độ (Longitude) khi dán link Google Maps.
 * - Link đầy đủ (google.com/maps/...): trích xuất tức thì 0ms (ưu tiên tọa độ ghim !3d...!4d...).
 * - Link rút gọn trên điện thoại (maps.app.goo.gl / goo.gl/maps / g.co): gọi API nội bộ giải mã tự động.
 */

function parseMapsUrlLocally(rawUrl) {
    let decoded = rawUrl;
    try {
        decoded = decodeURIComponent(rawUrl);
    } catch {
        // Giữ nguyên nếu URL chứa % không hợp lệ
    }

    const patterns = [
        /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/,
        /[?&](?:q|query|ll|center|daddr)=(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/i,
        /\/maps\/(?:search|place)\/(-?\d{1,2}\.\d+),\s*\+?(-?\d{1,3}\.\d+)/i,
        /@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/,
    ];

    for (const rx of patterns) {
        const m = decoded.match(rx);
        if (m) {
            const lat = parseFloat(m[1]);
            const lng = parseFloat(m[2]);
            if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                return { latitude: +lat.toFixed(7), longitude: +lng.toFixed(7) };
            }
        }
    }
    return null;
}

function initMapsAutofill() {
    const inputs = Array.from(document.querySelectorAll('[data-maps-autofill]'));
    if (inputs.length === 0) return;

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    inputs.forEach((urlInput) => {
        const latSel = urlInput.getAttribute('data-lat-target');
        const lngSel = urlInput.getAttribute('data-lng-target');
        const statusSel = urlInput.getAttribute('data-status-target');
        const latInput = latSel ? document.querySelector(latSel) : null;
        const lngInput = lngSel ? document.querySelector(lngSel) : null;
        const statusEl = statusSel ? document.querySelector(statusSel) : null;

        let debounceTimer = null;

        async function resolveNow() {
            const url = (urlInput.value || '').trim();
            if (!url || (!url.startsWith('http://') && !url.startsWith('https://'))) {
                if (statusEl) statusEl.textContent = '';
                return;
            }

            // 1. Thử parse tức thì ở trình duyệt
            const local = parseMapsUrlLocally(url);
            if (local && latInput && lngInput) {
                latInput.value = String(local.latitude);
                lngInput.value = String(local.longitude);
                if (statusEl) {
                    statusEl.textContent = `✓ Đã tự động lấy tọa độ chính xác: ${local.latitude}, ${local.longitude}`;
                    statusEl.style.color = '#15803d';
                }
                return;
            }

            // 2. Nếu là link rút gọn (maps.app.goo.gl / goo.gl / g.co) -> nhờ server giải mã redirect
            if (!/(?:maps\.app\.goo\.gl|goo\.gl|g\.co|google\.com)/i.test(url)) {
                return;
            }

            if (statusEl) {
                statusEl.textContent = '⏳ Đang giải mã link Google Maps để lấy tọa độ...';
                statusEl.style.color = '#475569';
            }

            try {
                const res = await fetch('/api/v1/places/parse-maps-url', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify({ url }),
                });
                const json = await res.json();
                if (res.ok && json.success && json.data && typeof json.data.latitude === 'number') {
                    if (latInput) latInput.value = String(json.data.latitude);
                    if (lngInput) lngInput.value = String(json.data.longitude);
                    if (statusEl) {
                        statusEl.textContent = `✓ Đã tự động lấy tọa độ chính xác: ${json.data.latitude}, ${json.data.longitude}`;
                        statusEl.style.color = '#15803d';
                    }
                } else if (statusEl) {
                    statusEl.textContent = 'Không tìm thấy tọa độ trong link này (bạn vẫn có thể lưu bình thường).';
                    statusEl.style.color = '#b45309';
                }
            } catch {
                if (statusEl) {
                    statusEl.textContent = 'Không thể giải mã link lúc này (hệ thống sẽ thử lại khi bấm Lưu).';
                    statusEl.style.color = '#b45309';
                }
            }
        }

        urlInput.addEventListener('paste', () => {
            window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(resolveNow, 60);
        });
        urlInput.addEventListener('change', resolveNow);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMapsAutofill);
} else {
    initMapsAutofill();
}
