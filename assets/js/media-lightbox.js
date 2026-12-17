/**
 * Fullscreen Media Lightbox (Ảnh & Video), Filter Gallery, Copy Link & Native Web Share.
 * Hoàn toàn tương thích CSP (không dùng inline script/event handler).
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
    const triggers = Array.from(document.querySelectorAll('[data-lightbox-src]'));
    if (triggers.length === 0) return;

    let modal = document.getElementById('ourdaysLightbox');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'ourdaysLightbox';
        modal.className = 'lb-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', 'Xem ảnh và video toàn màn hình');
        modal.innerHTML = `
            <div class="lb-topbar">
                <span class="lb-counter" id="lbCounter">1 / 1</span>
                <div class="lb-top-actions">
                    <a class="lb-btn" id="lbDownload" href="#" target="_blank" rel="noopener">Mở gốc</a>
                    <button type="button" class="lb-btn lb-close" id="lbClose" aria-label="Đóng">✕</button>
                </div>
            </div>
            <div class="lb-stage" id="lbStage">
                <button type="button" class="lb-nav lb-prev" id="lbPrev" aria-label="Trước">‹</button>
                <div class="lb-media-wrap" id="lbMediaWrap"></div>
                <button type="button" class="lb-nav lb-next" id="lbNext" aria-label="Tiếp">›</button>
            </div>
            <div class="lb-caption" id="lbCaption"></div>
        `;
        document.body.appendChild(modal);
    }

    const counterEl = modal.querySelector('#lbCounter');
    const downloadEl = modal.querySelector('#lbDownload');
    const closeBtn = modal.querySelector('#lbClose');
    const prevBtn = modal.querySelector('#lbPrev');
    const nextBtn = modal.querySelector('#lbNext');
    const wrapEl = modal.querySelector('#lbMediaWrap');
    const captionEl = modal.querySelector('#lbCaption');
    const stageEl = modal.querySelector('#lbStage');

    let activeItems = [];
    let currentIndex = 0;
    let touchStartX = 0;

    function stopCurrentVideo() {
        const vid = wrapEl.querySelector('video');
        if (vid) {
            vid.pause();
            vid.removeAttribute('src');
            vid.load();
        }
    }

    function renderSlide() {
        stopCurrentVideo();
        const item = activeItems[currentIndex];
        if (!item) return;

        counterEl.textContent = `${currentIndex + 1} / ${activeItems.length}`;
        downloadEl.href = item.src;
        captionEl.textContent = item.caption || '';
        prevBtn.style.display = activeItems.length > 1 ? '' : 'none';
        nextBtn.style.display = activeItems.length > 1 ? '' : 'none';

        wrapEl.innerHTML = '';
        if (item.type === 'video') {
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
            wrapEl.appendChild(img);
        }
    }

    function openAt(groupName, index) {
        const groupNodes = Array.from(document.querySelectorAll(`[data-lightbox-group="${CSS.escape(groupName)}"]:not(.is-hidden)`));
        const list = groupNodes.length > 0 ? groupNodes : triggers;
        activeItems = list.map((el) => ({
            src: el.getAttribute('data-lightbox-src') || '',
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
        stopCurrentVideo();
        modal.classList.remove('is-open');
        document.body.style.overflow = '';
    }

    function step(delta) {
        if (activeItems.length <= 1) return;
        currentIndex = (currentIndex + delta + activeItems.length) % activeItems.length;
        renderSlide();
    }

    triggers.forEach((el) => {
        el.addEventListener('click', (e) => {
            e.preventDefault();
            const group = el.getAttribute('data-lightbox-group') || 'default';
            const visibleInGroup = Array.from(document.querySelectorAll(`[data-lightbox-group="${CSS.escape(group)}"]:not(.is-hidden)`));
            const idx = visibleInGroup.indexOf(el);
            openAt(group, idx >= 0 ? idx : 0);
        });
    });

    // Nút "Xem tất cả ảnh & video" trên Hero
    document.querySelectorAll('[data-open-gallery]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const group = btn.getAttribute('data-open-gallery') || 'default';
            openAt(group, 0);
        });
    });

    closeBtn.addEventListener('click', closeModal);
    prevBtn.addEventListener('click', () => step(-1));
    nextBtn.addEventListener('click', () => step(1));
    stageEl.addEventListener('click', (e) => {
        if (e.target === stageEl || e.target === wrapEl) closeModal();
    });

    document.addEventListener('keydown', (e) => {
        if (!modal.classList.contains('is-open')) return;
        if (e.key === 'Escape') closeModal();
        if (e.key === 'ArrowLeft') step(-1);
        if (e.key === 'ArrowRight') step(1);
    });

    stageEl.addEventListener('touchstart', (e) => {
        if (e.touches.length === 1) touchStartX = e.touches[0].clientX;
    }, { passive: true });
    stageEl.addEventListener('touchend', (e) => {
        if (!touchStartX || e.changedTouches.length !== 1) return;
        const dx = e.changedTouches[0].clientX - touchStartX;
        touchStartX = 0;
        if (Math.abs(dx) > 45) {
            step(dx < 0 ? 1 : -1);
        }
    }, { passive: true });
}

function initGalleryFilters() {
    document.querySelectorAll('[data-media-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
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
    });
}

function initShareButtons() {
    document.querySelectorAll('[data-copy-url]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.getAttribute('data-copy-url') || window.location.href;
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
        });
    });

    document.querySelectorAll('[data-native-share]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const title = btn.getAttribute('data-share-title') || document.title;
            const url = btn.getAttribute('data-share-url') || window.location.href;
            if (navigator.share) {
                try {
                    await navigator.share({ title, url });
                    return;
                } catch {
                    // User cancelled
                    return;
                }
            }
            try {
                await navigator.clipboard.writeText(url);
                showToast('Đã sao chép liên kết để chia sẻ!');
            } catch {
                showToast('Hãy sao chép đường dẫn trên thanh địa chỉ.');
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initMediaLightbox();
    initGalleryFilters();
    initShareButtons();
});
