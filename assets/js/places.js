// Module JS cho trang Địa điểm: lọc tự động, toggle yêu thích AJAX, chuyển Danh sách/Bản đồ & bản đồ OSM tương tác thật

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

// Chuyển đổi Danh sách / Bản đồ trên Mobile
const splitView = document.getElementById('placesSplitView');
let renderOsmMap = () => {};

document.querySelectorAll('[data-places-mode]').forEach((tabBtn) => {
    tabBtn.addEventListener('click', () => {
        const mode = tabBtn.getAttribute('data-places-mode') || 'list';
        document.querySelectorAll('[data-places-mode]').forEach((b) => {
            const active = b === tabBtn;
            b.classList.toggle('is-active', active);
            b.setAttribute('aria-selected', String(active));
        });
        if (splitView) {
            splitView.setAttribute('data-mode', mode);
            if (mode === 'map') {
                requestAnimationFrame(() => renderOsmMap());
            }
        }
    });
});

// Bản đồ Slippy Map OpenStreetMap thuần Vanilla JS (0 dependency, tuân thủ CSP tuyệt đối)
const mapWrap = document.getElementById('placesMapPanel');
const tileLayer = document.getElementById('osmTileLayer');
const markerLayer = document.getElementById('osmMarkerLayer');
const popupCard = document.getElementById('osmPopupCard');

if (mapWrap && tileLayer && markerLayer && popupCard) {
    let places = [];
    try {
        places = JSON.parse(mapWrap.getAttribute('data-places') || '[]');
    } catch {
        places = [];
    }

    const withCoords = places.filter((p) => typeof p.lat === 'number' && typeof p.lng === 'number');
    // Mặc định trung tâm Hải Phòng nếu chưa có địa điểm nào gắn tọa độ
    let centerLat = 20.8449;
    let centerLng = 106.6881;
    let zoom = 13;
    let activePlaceId = null;

    function fitBounds() {
        if (withCoords.length === 1) {
            centerLat = withCoords[0].lat;
            centerLng = withCoords[0].lng;
            zoom = 15;
        } else if (withCoords.length > 1) {
            const lats = withCoords.map((p) => p.lat);
            const lngs = withCoords.map((p) => p.lng);
            centerLat = (Math.min(...lats) + Math.max(...lats)) / 2;
            centerLng = (Math.min(...lngs) + Math.max(...lngs)) / 2;
            const span = Math.max(Math.max(...lats) - Math.min(...lats), Math.max(...lngs) - Math.min(...lngs));
            zoom = span > 0.5 ? 10 : span > 0.15 ? 12 : span > 0.04 ? 13 : 14;
        }
    }
    fitBounds();

    const TILE_SIZE = 256;
    const project = (lat, lng, z) => {
        const siny = Math.min(Math.max(Math.sin((lat * Math.PI) / 180), -0.9999), 0.9999);
        const scale = TILE_SIZE * Math.pow(2, z);
        return {
            x: scale * (0.5 + lng / 360),
            y: scale * (0.5 - Math.log((1 + siny) / (1 - siny)) / (4 * Math.PI)),
        };
    };

    const unproject = (px, py, z) => {
        const scale = TILE_SIZE * Math.pow(2, z);
        const lng = (px / scale - 0.5) * 360;
        const n = Math.PI - (2 * Math.PI * py) / scale;
        const lat = (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n)));
        return { lat, lng };
    };

    function openPopup(p) {
        activePlaceId = p.id;
        popupCard.textContent = '';
        popupCard.hidden = false;

        const inner = document.createElement('div');
        inner.className = 'osm-popup-inner';

        if (p.thumb) {
            const img = document.createElement('img');
            img.src = p.thumb;
            img.alt = p.name;
            img.className = 'osm-popup-thumb';
            inner.appendChild(img);
        }

        const body = document.createElement('div');
        body.className = 'osm-popup-body';

        const title = document.createElement('a');
        title.href = `/places/${encodeURIComponent(p.id)}`;
        title.className = 'osm-popup-title';
        title.textContent = p.name;

        const area = document.createElement('div');
        area.className = 'osm-popup-area';
        area.textContent = p.area || p.category || '';

        const actions = document.createElement('div');
        actions.className = 'osm-popup-actions';

        const viewLink = document.createElement('a');
        viewLink.href = `/places/${encodeURIComponent(p.id)}`;
        viewLink.textContent = 'Chi tiết';

        const dirLink = document.createElement('a');
        dirLink.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${p.lat},${p.lng}`)}`;
        dirLink.target = '_blank';
        dirLink.rel = 'noopener noreferrer';
        dirLink.textContent = 'Chỉ đường →';

        actions.append(viewLink, dirLink);
        body.append(title, area, actions);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'osm-popup-close';
        closeBtn.setAttribute('aria-label', 'Đóng');
        closeBtn.textContent = '×';
        closeBtn.addEventListener('click', () => {
            popupCard.hidden = true;
            activePlaceId = null;
            renderOsmMap();
        });

        inner.append(body, closeBtn);
        popupCard.appendChild(inner);
        renderOsmMap();
    }

    renderOsmMap = function render() {
        const w = mapWrap.clientWidth;
        const h = mapWrap.clientHeight;
        if (w <= 0 || h <= 0) return;

        const centerPx = project(centerLat, centerLng, zoom);
        const topLeftX = centerPx.x - w / 2;
        const topLeftY = centerPx.y - h / 2;
        const maxTile = Math.pow(2, zoom);

        const startCol = Math.floor(topLeftX / TILE_SIZE);
        const endCol = Math.floor((topLeftX + w) / TILE_SIZE);
        const startRow = Math.floor(topLeftY / TILE_SIZE);
        const endRow = Math.floor((topLeftY + h) / TILE_SIZE);

        tileLayer.textContent = '';
        for (let col = startCol; col <= endCol; col++) {
            for (let row = startRow; row <= endRow; row++) {
                if (row < 0 || row >= maxTile) continue;
                const wrappedCol = ((col % maxTile) + maxTile) % maxTile;
                const img = document.createElement('img');
                img.className = 'osm-tile';
                img.alt = '';
                img.draggable = false;
                img.referrerPolicy = 'strict-origin-when-cross-origin';
                img.onerror = () => {
                    if (!img.dataset.fallback) {
                        img.dataset.fallback = '1';
                        img.src = `https://a.basemaps.cartocdn.com/rastertiles/voyager/${zoom}/${wrappedCol}/${row}.png`;
                    }
                };
                img.src = `https://tile.openstreetmap.org/${zoom}/${wrappedCol}/${row}.png`;
                img.style.left = `${Math.round(col * TILE_SIZE - topLeftX)}px`;
                img.style.top = `${Math.round(row * TILE_SIZE - topLeftY)}px`;
                tileLayer.appendChild(img);
            }
        }

        markerLayer.textContent = '';
        withCoords.forEach((p) => {
            const pt = project(p.lat, p.lng, zoom);
            const sx = pt.x - topLeftX;
            const sy = pt.y - topLeftY;
            if (sx < -30 || sx > w + 30 || sy < -30 || sy > h + 30) return;

            const pin = document.createElement('button');
            pin.type = 'button';
            pin.className = `osm-pin${p.id === activePlaceId ? ' is-active' : ''}`;
            pin.style.left = `${Math.round(sx)}px`;
            pin.style.top = `${Math.round(sy)}px`;
            pin.title = p.name;
            pin.setAttribute('aria-label', p.name);
            pin.addEventListener('click', (e) => {
                e.stopPropagation();
                openPopup(p);
            });
            markerLayer.appendChild(pin);
        });
    };

    // Kéo bản đồ mượt (chuột + touch)
    let isDragging = false;
    let dragStartX = 0;
    let dragStartY = 0;
    let startCenterPx = null;

    mapWrap.addEventListener('pointerdown', (e) => {
        if (e.target.closest('button, a, .osm-popup-card')) return;
        isDragging = true;
        dragStartX = e.clientX;
        dragStartY = e.clientY;
        startCenterPx = project(centerLat, centerLng, zoom);
        mapWrap.setPointerCapture(e.pointerId);
    });

    mapWrap.addEventListener('pointermove', (e) => {
        if (!isDragging || !startCenterPx) return;
        const dx = e.clientX - dragStartX;
        const dy = e.clientY - dragStartY;
        const next = unproject(startCenterPx.x - dx, startCenterPx.y - dy, zoom);
        centerLat = Math.max(-80, Math.min(80, next.lat));
        centerLng = next.lng;
        renderOsmMap();
    });

    const stopDrag = () => {
        isDragging = false;
        startCenterPx = null;
    };
    mapWrap.addEventListener('pointerup', stopDrag);
    mapWrap.addEventListener('pointercancel', stopDrag);

    // Nút điều khiển Zoom & Căn giữa
    document.getElementById('osmZoomIn')?.addEventListener('click', () => {
        zoom = Math.min(18, zoom + 1);
        renderOsmMap();
    });
    document.getElementById('osmZoomOut')?.addEventListener('click', () => {
        zoom = Math.max(4, zoom - 1);
        renderOsmMap();
    });
    document.getElementById('osmFitAll')?.addEventListener('click', () => {
        fitBounds();
        renderOsmMap();
    });

    // Đồng bộ hover từ danh sách sang bản đồ
    document.querySelectorAll('.place-card-row[data-place-id]').forEach((row) => {
        row.addEventListener('mouseenter', () => {
            const id = row.getAttribute('data-place-id');
            const found = withCoords.find((p) => p.id === id);
            if (found) {
                centerLat = found.lat;
                centerLng = found.lng;
                openPopup(found);
            }
        });
    });

    window.addEventListener('resize', () => renderOsmMap());
    renderOsmMap();
}
