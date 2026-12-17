/**
 * Pro Fullscreen Media Modal (Ảnh & Video) + Filter Gallery + Share / Copy Link.
 * Tính năng Modal:
 *  - Ảnh: Phóng to/thu nhỏ (+ / - / con lăn chuột / double-click), Xoay 90°, Trình chiếu tự động, Tải xuống, Toàn màn hình.
 *  - Video: Phát trực tiếp có tua, chọn tốc độ phát (0.5x–2x), Picture-in-Picture, Tải xuống, Toàn màn hình.
 *  - Chung: Nút Đóng (✕) rõ ràng + bấm nền ngoài + phím Esc + vuốt xuống để đóng trên mobile,
 *           vuốt trái/phải đổi ảnh/video, thanh thumbnail xem trước bên dưới.
 */

function showToast(message) {
    let toast = document.getElementById('ourdaysToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'ourdaysToast';
        toast.className = 'ourdays-toast';
        document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    window.clearTimeout(toast._timer);
    toast._timer = window.setTimeout(() => {
        toast.classList.remove('is-visible');
    }, 2400);
}

function initMediaLightbox() {
    let modal = document.getElementById('ourdaysLightbox');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'ourdaysLightbox';
        modal.className = 'lb-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', 'Trình xem ảnh và video');
        modal.innerHTML = `
            <div class="lb-topbar">
                <div class="lb-info">
                    <span class="lb-type-pill" id="lbTypePill">Ảnh</span>
                    <span class="lb-counter" id="lbCounter">1 / 1</span>
                    <span class="lb-title" id="lbCaption"></span>
                </div>
                <div class="lb-top-actions">
                    <!-- Điều khiển riêng cho Ảnh -->
                    <div class="lb-img-tools" id="lbImgTools">
                        <button type="button" class="lb-icon-btn" id="lbZoomOut" title="Thu nhỏ (−)">−</button>
                        <span class="lb-zoom-label" id="lbZoomLabel">100%</span>
                        <button type="button" class="lb-icon-btn" id="lbZoomIn" title="Phóng to (+)">+</button>
                        <button type="button" class="lb-icon-btn" id="lbRotate" title="Xoay 90°">↻</button>
                        <button type="button" class="lb-btn" id="lbSlideshow" title="Trình chiếu tự động">▶ Trình chiếu</button>
                    </div>
                    <!-- Điều khiển riêng cho Video -->
                    <div class="lb-vid-tools" id="lbVidTools" style="display:none;">
                        <select class="lb-select" id="lbSpeed" aria-label="Tốc độ phát video" title="Tốc độ phát">
                            <option value="0.5">0.5x</option>
                            <option value="0.75">0.75x</option>
                            <option value="1" selected>1x</option>
                            <option value="1.25">1.25x</option>
                            <option value="1.5">1.5x</option>
                            <option value="2">2x</option>
                        </select>
                        <button type="button" class="lb-btn" id="lbPip" title="Hình trong hình (PiP)">⧉ PiP</button>
                    </div>
                    <!-- Điều khiển chung -->
                    <button type="button" class="lb-icon-btn" id="lbFullscreen" title="Toàn màn hình">⛶</button>
                    <a class="lb-btn" id="lbDownload" href="#" download title="Tải về">⬇ Tải về</a>
                    <button type="button" class="lb-btn lb-close" id="lbClose" aria-label="Đóng (Esc)" title="Đóng (Esc)">✕ Đóng</button>
                </div>
            </div>

            <div class="lb-stage" id="lbStage">
                <button type="button" class="lb-nav lb-prev" id="lbPrev" aria-label="Trước">‹</button>
                <div class="lb-media-wrap" id="lbMediaWrap"></div>
                <button type="button" class="lb-nav lb-next" id="lbNext" aria-label="Tiếp">›</button>
            </div>

            <div class="lb-bottom">
                <div class="lb-thumbs" id="lbThumbs"></div>
            </div>
        `;
        document.body.appendChild(modal);
    }

    const typePillEl = modal.querySelector('#lbTypePill');
    const counterEl = modal.querySelector('#lbCounter');
    const captionEl = modal.querySelector('#lbCaption');
    const imgToolsEl = modal.querySelector('#lbImgTools');
    const vidToolsEl = modal.querySelector('#lbVidTools');
    const zoomOutBtn = modal.querySelector('#lbZoomOut');
    const zoomInBtn = modal.querySelector('#lbZoomIn');
    const zoomLabelEl = modal.querySelector('#lbZoomLabel');
    const rotateBtn = modal.querySelector('#lbRotate');
    const slideshowBtn = modal.querySelector('#lbSlideshow');
    const speedSelect = modal.querySelector('#lbSpeed');
    const pipBtn = modal.querySelector('#lbPip');
    const fsBtn = modal.querySelector('#lbFullscreen');
    const downloadEl = modal.querySelector('#lbDownload');
    const closeBtn = modal.querySelector('#lbClose');
    const prevBtn = modal.querySelector('#lbPrev');
    const nextBtn = modal.querySelector('#lbNext');
    const stageEl = modal.querySelector('#lbStage');
    const wrapEl = modal.querySelector('#lbMediaWrap');
    const thumbsEl = modal.querySelector('#lbThumbs');

    let activeItems = [];
    let currentIndex = 0;
    let zoom = 1;
    let rotation = 0;
    let slideshowTimer = null;
    let touchStartX = 0;
    let touchStartY = 0;

    function stopSlideshow() {
        if (slideshowTimer !== null) {
            window.clearInterval(slideshowTimer);
            slideshowTimer = null;
            slideshowBtn.textContent = '▶ Trình chiếu';
            slideshowBtn.classList.remove('is-active');
        }
    }

    function stopCurrentVideo() {
        const vid = wrapEl.querySelector('video');
        if (vid) {
            vid.pause();
            vid.removeAttribute('src');
            vid.load();
        }
    }

    function applyImageTransform() {
        const img = wrapEl.querySelector('img');
        if (!img) return;
        img.style.transform = `scale(${zoom}) rotate(${rotation}deg)`;
        img.style.cursor = zoom > 1 ? 'zoom-out' : 'zoom-in';
        zoomLabelEl.textContent = `${Math.round(zoom * 100)}%`;
    }

    function renderThumbs() {
        thumbsEl.innerHTML = '';
        if (activeItems.length <= 1) {
            thumbsEl.style.display = 'none';
            return;
        }
        thumbsEl.style.display = 'flex';
        activeItems.forEach((item, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'lb-thumb' + (idx === currentIndex ? ' is-active' : '');
            btn.setAttribute('aria-label', `Mục ${idx + 1}`);
            if (item.type === 'video') {
                btn.innerHTML = '<span class="lb-thumb-vid">▶</span>';
            } else {
                const tImg = document.createElement('img');
                tImg.src = item.thumb || item.src;
                tImg.alt = '';
                tImg.loading = 'lazy';
                btn.appendChild(tImg);
            }
            btn.addEventListener('click', () => {
                stopSlideshow();
                currentIndex = idx;
                renderSlide();
            });
            thumbsEl.appendChild(btn);
        });

        const activeThumb = thumbsEl.querySelector('.lb-thumb.is-active');
        if (activeThumb) {
            activeThumb.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
    }

    function renderSlide() {
        stopCurrentVideo();
        zoom = 1;
        rotation = 0;

        const item = activeItems[currentIndex];
        if (!item) return;

        const isVideo = item.type === 'video';
        typePillEl.textContent = isVideo ? '▶ Video' : '🖼 Ảnh';
        counterEl.textContent = `${currentIndex + 1} / ${activeItems.length}`;
        captionEl.textContent = item.caption || '';
        downloadEl.href = item.src;
        downloadEl.setAttribute('download', item.caption || (isVideo ? 'video.mp4' : 'image.jpg'));

        imgToolsEl.style.display = isVideo ? 'none' : 'inline-flex';
        vidToolsEl.style.display = isVideo ? 'inline-flex' : 'none';
        prevBtn.style.display = activeItems.length > 1 ? '' : 'none';
        nextBtn.style.display = activeItems.length > 1 ? '' : 'none';
        zoomLabelEl.textContent = '100%';

        wrapEl.innerHTML = '';
        if (isVideo) {
            stopSlideshow();
            speedSelect.value = '1';
            const video = document.createElement('video');
            video.className = 'lb-video';
            video.controls = true;
            video.autoplay = true;
            video.playsInline = true;
            video.preload = 'auto';
            const source = document.createElement('source');
            source.src = item.src;
            source.type = item.mime || 'video/mp4';
            video.appendChild(source);
            wrapEl.appendChild(video);
        } else {
            const img = document.createElement('img');
            img.className = 'lb-img';
            img.src = item.src;
            img.alt = item.caption || '';
            img.addEventListener('dblclick', () => {
                zoom = zoom > 1 ? 1 : 2;
                applyImageTransform();
            });
            wrapEl.appendChild(img);
            applyImageTransform();
        }

        renderThumbs();
    }

    function openAt(groupName, index) {
        const selector = groupName
            ? `[data-lightbox-group="${CSS.escape(groupName)}"]:not(.is-hidden)`
            : '[data-lightbox-src]:not(.is-hidden)';
        const nodes = Array.from(document.querySelectorAll(selector));
        if (nodes.length === 0) return;

        activeItems = nodes.map((el) => ({
            src: el.getAttribute('data-lightbox-src') || '',
            thumb: el.getAttribute('data-lightbox-thumb') || el.getAttribute('data-lightbox-src') || '',
            type: el.getAttribute('data-lightbox-type') || 'image',
            mime: el.getAttribute('data-lightbox-mime') || '',
            caption: el.getAttribute('data-lightbox-caption') || '',
        }));
        currentIndex = Math.max(0, Math.min(index, activeItems.length - 1));
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        renderSlide();
    }

    function closeModal() {
        stopSlideshow();
        stopCurrentVideo();
        if (document.fullscreenElement === modal) {
            document.exitFullscreen().catch(() => {});
        }
        modal.classList.remove('is-open');
        document.body.style.overflow = '';
    }

    function step(delta) {
        if (activeItems.length <= 1) return;
        currentIndex = (currentIndex + delta + activeItems.length) % activeItems.length;
        renderSlide();
    }

    // Event delegation: không bao giờ bị mất sự kiện click kể cả load trễ
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-lightbox-src]');
        if (trigger) {
            e.preventDefault();
            const group = trigger.getAttribute('data-lightbox-group') || '';
            const selector = group
                ? `[data-lightbox-group="${CSS.escape(group)}"]:not(.is-hidden)`
                : '[data-lightbox-src]:not(.is-hidden)';
            const list = Array.from(document.querySelectorAll(selector));
            const idx = list.indexOf(trigger);
            openAt(group, idx >= 0 ? idx : 0);
            return;
        }

        const openAll = e.target.closest('[data-open-gallery]');
        if (openAll) {
            e.preventDefault();
            openAt(openAll.getAttribute('data-open-gallery') || '', 0);
        }
    });

    closeBtn.addEventListener('click', closeModal);
    prevBtn.addEventListener('click', () => { stopSlideshow(); step(-1); });
    nextBtn.addEventListener('click', () => { stopSlideshow(); step(1); });

    stageEl.addEventListener('click', (e) => {
        if (e.target === stageEl || e.target === wrapEl) closeModal();
    });

    // Điều khiển Ảnh
    zoomInBtn.addEventListener('click', () => {
        zoom = Math.min(4, +(zoom + 0.25).toFixed(2));
        applyImageTransform();
    });
    zoomOutBtn.addEventListener('click', () => {
        zoom = Math.max(0.5, +(zoom - 0.25).toFixed(2));
        applyImageTransform();
    });
    rotateBtn.addEventListener('click', () => {
        rotation = (rotation + 90) % 360;
        applyImageTransform();
    });
    slideshowBtn.addEventListener('click', () => {
        if (slideshowTimer !== null) {
            stopSlideshow();
            return;
        }
        slideshowBtn.textContent = '⏸ Dừng';
        slideshowBtn.classList.add('is-active');
        slideshowTimer = window.setInterval(() => step(1), 3500);
    });

    // Zoom bằng con lăn chuột trên ảnh
    stageEl.addEventListener('wheel', (e) => {
        if (!modal.classList.contains('is-open')) return;
        const item = activeItems[currentIndex];
        if (!item || item.type === 'video') return;
        e.preventDefault();
        zoom = Math.max(0.5, Math.min(4, +(zoom + (e.deltaY < 0 ? 0.15 : -0.15)).toFixed(2)));
        applyImageTransform();
    }, { passive: false });

    // Điều khiển Video
    speedSelect.addEventListener('change', () => {
        const vid = wrapEl.querySelector('video');
        if (vid) {
            vid.playbackRate = parseFloat(speedSelect.value) || 1;
            showToast(`Tốc độ phát: ${speedSelect.value}x`);
        }
    });
    pipBtn.addEventListener('click', async () => {
        const vid = wrapEl.querySelector('video');
        if (!vid || !document.pictureInPictureEnabled) {
            showToast('Trình duyệt không hỗ trợ Hình trong hình (PiP).');
            return;
        }
        try {
            if (document.pictureInPictureElement) {
                await document.exitPictureInPicture();
            } else {
                await vid.requestPictureInPicture();
            }
        } catch {
            showToast('Không thể bật PiP lúc này.');
        }
    });

    // Toàn màn hình
    fsBtn.addEventListener('click', () => {
        if (document.fullscreenElement === modal) {
            document.exitFullscreen().catch(() => {});
        } else if (modal.requestFullscreen) {
            modal.requestFullscreen().catch(() => {});
        }
    });

    // Phím tắt
    document.addEventListener('keydown', (e) => {
        if (!modal.classList.contains('is-open')) return;
        if (e.key === 'Escape') closeModal();
        if (e.key === 'ArrowLeft') { stopSlideshow(); step(-1); }
        if (e.key === 'ArrowRight') { stopSlideshow(); step(1); }
        if (e.key === '+' || e.key === '=') { zoom = Math.min(4, +(zoom + 0.25).toFixed(2)); applyImageTransform(); }
        if (e.key === '-') { zoom = Math.max(0.5, +(zoom - 0.25).toFixed(2)); applyImageTransform(); }
    });

    // Vuốt trái/phải đổi ảnh, vuốt xuống để đóng trên mobile
    stageEl.addEventListener('touchstart', (e) => {
        if (e.touches.length === 1) {
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        }
    }, { passive: true });
    stageEl.addEventListener('touchend', (e) => {
        if (!touchStartX || e.changedTouches.length !== 1) return;
        const dx = e.changedTouches[0].clientX - touchStartX;
        const dy = e.changedTouches[0].clientY - touchStartY;
        touchStartX = 0;
        touchStartY = 0;
        if (zoom <= 1 && Math.abs(dy) > 90 && Math.abs(dy) > Math.abs(dx) && dy > 0) {
            closeModal();
            return;
        }
        if (zoom <= 1 && Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) {
            stopSlideshow();
            step(dx < 0 ? 1 : -1);
        }
    }, { passive: true });
}

function initGalleryFilters() {
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-media-filter]');
        if (!btn) return;
        const filter = btn.getAttribute('data-media-filter') || 'all';
        const bar = btn.closest('[data-filter-bar]');
        if (bar) {
            bar.querySelectorAll('[data-media-filter]').forEach((b) => b.classList.remove('is-active'));
        }
        btn.classList.add('is-active');

        document.querySelectorAll('[data-media-kind]').forEach((card) => {
            const kind = card.getAttribute('data-media-kind');
            const show = filter === 'all' || kind === filter;
            card.classList.toggle('is-hidden', !show);
        });
    });
}

function initShareButtons() {
    document.addEventListener('click', async (e) => {
        const copyBtn = e.target.closest('[data-copy-url]');
        if (copyBtn) {
            const url = copyBtn.getAttribute('data-copy-url') || window.location.href;
            try {
                await navigator.clipboard.writeText(url);
                showToast('Đã sao chép liên kết!');
            } catch {
                const tmp = document.createElement('input');
                tmp.value = url;
                document.body.appendChild(tmp);
                tmp.select();
                document.execCommand('copy');
                document.body.removeChild(tmp);
                showToast('Đã sao chép liên kết!');
            }
            return;
        }

        const shareBtn = e.target.closest('[data-native-share]');
        if (shareBtn) {
            const title = shareBtn.getAttribute('data-share-title') || document.title;
            const url = shareBtn.getAttribute('data-share-url') || window.location.href;
            if (navigator.share) {
                try {
                    await navigator.share({ title, url });
                    return;
                } catch {
                    return;
                }
            }
            try {
                await navigator.clipboard.writeText(url);
                showToast('Đã sao chép liên kết để chia sẻ!');
            } catch {
                showToast('Hãy sao chép đường dẫn trên thanh địa chỉ.');
            }
        }
    });
}

function boot() {
    initMediaLightbox();
    initGalleryFilters();
    initShareButtons();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
