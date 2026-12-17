/**
 * Trình cắt ảnh đại diện tỷ lệ 1:1 (Square Cropper) thuần Vanilla JS + Canvas.
 * - Tự động mở modal cắt khi ảnh tải lên không phải tỷ lệ 1:1.
 * - Hỗ trợ kéo vị trí bằng chuột & cảm ứng (mobile), thanh trượt phóng to/thu nhỏ (1x–3x).
 * - Xuất ảnh vuông 512x512 JPEG và gán lại trực tiếp vào <input type="file"> qua DataTransfer.
 */

function initSquareCropper() {
    const inputs = Array.from(document.querySelectorAll('input[type="file"][data-crop-square]'));
    if (inputs.length === 0) return;

    let modal = document.getElementById('squareCropModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'squareCropModal';
        modal.className = 'crop-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', 'Cắt ảnh tỷ lệ 1:1');
        modal.innerHTML = `
            <div class="crop-panel">
                <div class="crop-header">
                    <div>
                        <div class="crop-title">Cắt ảnh tỷ lệ 1:1</div>
                        <div class="crop-sub">Kéo để căn chỉnh vùng ảnh mong muốn, trượt để phóng to / thu nhỏ</div>
                    </div>
                    <button type="button" class="crop-close" id="cropCancelTop" aria-label="Đóng">✕</button>
                </div>
                <div class="crop-canvas-wrap">
                    <canvas id="cropCanvas" width="640" height="640"></canvas>
                    <div class="crop-grid" aria-hidden="true"></div>
                </div>
                <div class="crop-controls">
                    <label class="crop-zoom-row">
                        <span>Thu nhỏ</span>
                        <input type="range" id="cropZoomRange" min="1" max="3" step="0.02" value="1">
                        <span>Phóng to</span>
                    </label>
                </div>
                <div class="crop-footer">
                    <button type="button" class="btn" id="cropCancelBtn">Hủy</button>
                    <button type="button" class="btn btn-primary" id="cropApplyBtn">✓ Cắt &amp; Chọn ảnh 1:1</button>
                </div>
            </div>
        `;
        document.body.appendChild(modal);
    }

    const canvas = modal.querySelector('#cropCanvas');
    const ctx = canvas.getContext('2d');
    const zoomRange = modal.querySelector('#cropZoomRange');
    const cancelBtn = modal.querySelector('#cropCancelBtn');
    const cancelTop = modal.querySelector('#cropCancelTop');
    const applyBtn = modal.querySelector('#cropApplyBtn');

    let currentInput = null;
    let currentPreviewImg = null;
    let currentRecropBtn = null;
    let loadedImg = null;
    let origFileName = 'avatar.jpg';

    let scale = 1;
    let baseScale = 1;
    let offsetX = 0;
    let offsetY = 0;
    let dragging = false;
    let startX = 0;
    let startY = 0;

    function clampOffsets() {
        if (!loadedImg) return;
        const drawW = loadedImg.width * baseScale * scale;
        const drawH = loadedImg.height * baseScale * scale;
        const maxX = Math.max(0, (drawW - canvas.width) / 2);
        const maxY = Math.max(0, (drawH - canvas.height) / 2);
        offsetX = Math.max(-maxX, Math.min(maxX, offsetX));
        offsetY = Math.max(-maxY, Math.min(maxY, offsetY));
    }

    function draw() {
        if (!loadedImg || !ctx) return;
        clampOffsets();
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = '#0f172a';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        const drawW = loadedImg.width * baseScale * scale;
        const drawH = loadedImg.height * baseScale * scale;
        const x = (canvas.width - drawW) / 2 + offsetX;
        const y = (canvas.height - drawH) / 2 + offsetY;
        ctx.drawImage(loadedImg, x, y, drawW, drawH);
    }

    function openCropper(img, input, previewImg, recropBtn, fileName) {
        loadedImg = img;
        currentInput = input;
        currentPreviewImg = previewImg;
        currentRecropBtn = recropBtn;
        origFileName = fileName || 'avatar.jpg';

        // Ảnh vừa khít khung vuông (cover) ở mức zoom 1x
        baseScale = Math.max(canvas.width / img.width, canvas.height / img.height);
        scale = 1;
        offsetX = 0;
        offsetY = 0;
        zoomRange.value = '1';

        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        draw();
    }

    function closeCropper() {
        modal.classList.remove('is-open');
        document.body.style.overflow = '';
    }

    function pointerPos(e) {
        const rect = canvas.getBoundingClientRect();
        const ratio = canvas.width / rect.width;
        return {
            x: (e.clientX - rect.left) * ratio,
            y: (e.clientY - rect.top) * ratio,
        };
    }

    canvas.addEventListener('pointerdown', (e) => {
        dragging = true;
        const pt = pointerPos(e);
        startX = pt.x - offsetX;
        startY = pt.y - offsetY;
        canvas.setPointerCapture(e.pointerId);
    });

    canvas.addEventListener('pointermove', (e) => {
        if (!dragging) return;
        const pt = pointerPos(e);
        offsetX = pt.x - startX;
        offsetY = pt.y - startY;
        draw();
    });

    canvas.addEventListener('pointerup', () => { dragging = false; });
    canvas.addEventListener('pointercancel', () => { dragging = false; });

    canvas.addEventListener('wheel', (e) => {
        e.preventDefault();
        scale = Math.max(1, Math.min(3, +(scale + (e.deltaY < 0 ? 0.1 : -0.1)).toFixed(2)));
        zoomRange.value = String(scale);
        draw();
    }, { passive: false });

    zoomRange.addEventListener('input', () => {
        scale = parseFloat(zoomRange.value) || 1;
        draw();
    });

    cancelBtn.addEventListener('click', closeCropper);
    cancelTop.addEventListener('click', closeCropper);

    applyBtn.addEventListener('click', () => {
        if (!loadedImg || !currentInput) return;

        // Xuất ảnh vuông 512x512 sắc nét
        const out = document.createElement('canvas');
        out.width = 512;
        out.height = 512;
        const outCtx = out.getContext('2d');
        outCtx.drawImage(canvas, 0, 0, out.width, out.height);

        out.toBlob((blob) => {
            if (!blob) return;
            const safeBase = origFileName.replace(/\.[^.]+$/, '') || 'avatar';
            const croppedFile = new File([blob], `${safeBase}_1x1.jpg`, { type: 'image/jpeg' });
            const dt = new DataTransfer();
            dt.items.add(croppedFile);
            currentInput.files = dt.files;

            if (currentPreviewImg) {
                currentPreviewImg.src = URL.createObjectURL(blob);
                currentPreviewImg.hidden = false;
            }
            if (currentRecropBtn) {
                currentRecropBtn.hidden = false;
            }
            closeCropper();
        }, 'image/jpeg', 0.9);
    });

    inputs.forEach((input) => {
        const previewSel = input.getAttribute('data-preview-target');
        const recropSel = input.getAttribute('data-recrop-target');
        const previewImg = previewSel ? document.querySelector(previewSel) : null;
        const recropBtn = recropSel ? document.querySelector(recropSel) : null;
        let lastOriginalImg = null;
        let lastFileName = 'avatar.jpg';

        input.addEventListener('change', () => {
            const file = input.files && input.files[0];
            if (!file) return;
            lastFileName = file.name || 'avatar.jpg';

            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => {
                URL.revokeObjectURL(url);
                lastOriginalImg = img;
                const isSquare = Math.abs(img.width - img.height) <= 2;
                if (isSquare) {
                    if (previewImg) {
                        previewImg.src = URL.createObjectURL(file);
                        previewImg.hidden = false;
                    }
                    if (recropBtn) {
                        recropBtn.hidden = false;
                    }
                } else {
                    // Ảnh không phải 1:1 -> tự động mở modal cho người dùng cắt theo ý mình
                    openCropper(img, input, previewImg, recropBtn, lastFileName);
                }
            };
            img.src = url;
        });

        if (recropBtn) {
            recropBtn.addEventListener('click', () => {
                if (lastOriginalImg) {
                    openCropper(lastOriginalImg, input, previewImg, recropBtn, lastFileName);
                }
            });
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSquareCropper);
} else {
    initSquareCropper();
}
