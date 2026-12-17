// Module JS cho trang Địa điểm: lọc tự động, toggle yêu thích AJAX, hiển thị tọa độ bản đồ

const csrfMeta = document.querySelector('meta[name="csrf-token"]');
const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

// Tự submit form khi đổi select bộ lọc
const filterForm = document.getElementById('placesFilterForm');
if (filterForm) {
    filterForm.querySelectorAll('select').forEach((sel) => {
        sel.addEventListener('change', () => filterForm.submit());
    });
}

// Toggle yêu thích nhanh không cần tải lại trang
document.querySelectorAll('[data-fav-place]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const placeId = btn.getAttribute('data-fav-place');
        if (!placeId || !csrfToken) return;
        btn.disabled = true;
        try {
            const res = await fetch(`/api/v1/places/${encodeURIComponent(placeId)}/favorite`, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': csrfToken,
                    'Accept': 'application/json',
                },
            });
            if (res.ok) {
                const json = await res.json();
                const isFav = Boolean(json.data && json.data.is_favorite);
                btn.classList.toggle('is-fav', isFav);
                btn.setAttribute('aria-pressed', String(isFav));
                btn.textContent = isFav ? '♥' : '♡';
            }
        } finally {
            btn.disabled = false;
        }
    });
});

// Hiển thị danh sách điểm có tọa độ trên khung bản đồ (sẵn sàng nâng cấp tile Leaflet)
const mapPanel = document.getElementById('placesMapPanel');
const markersBox = document.getElementById('placesMarkersList');
if (mapPanel && markersBox) {
    try {
        const places = JSON.parse(mapPanel.getAttribute('data-places') || '[]');
        const withCoords = places.filter((p) => p.lat !== null && p.lng !== null);
        if (withCoords.length > 0) {
            withCoords.forEach((p) => {
                const link = document.createElement('a');
                link.href = `/places/${encodeURIComponent(p.id)}`;
                link.className = 'map-pin-chip';
                link.textContent = `● ${p.name}`;
                markersBox.appendChild(link);
            });
        }
    } catch {
        // Bỏ qua nếu dữ liệu JSON trống
    }
}
