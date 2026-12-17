/**
 * Trình soạn thảo văn bản chuyên nghiệp (WYSIWYG Rich Text Editor) cho Ghi chú.
 * - Định dạng trực quan: H2/H3, Đậm/Nghiêng/Gạch chân/Gạch ngang, Màu chữ, Tô sáng, Danh sách, Căn lề, Trích dẫn, Liên kết.
 * - Chèn ảnh trực tiếp vào bài viết (nút Chèn ảnh, kéo thả ảnh, hoặc dán ảnh Ctrl+V) qua /notes/upload-image.
 * - 100% tương thích CSP, không dùng thư viện ngoài nặng nề.
 */

function initRichEditors() {
    const editors = Array.from(document.querySelectorAll('[data-rich-editor]'));
    if (editors.length === 0) return;

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    editors.forEach((shell) => {
        const textarea = shell.querySelector('textarea[data-rich-input]');
        const notePubId = shell.getAttribute('data-note-id') || '';
        if (!textarea) return;

        textarea.hidden = true;

        const toolbar = document.createElement('div');
        toolbar.className = 'rte-toolbar';
        toolbar.setAttribute('role', 'toolbar');
        toolbar.innerHTML = `
            <select class="rte-select" data-rte-block aria-label="Kiểu chữ">
                <option value="P">Đoạn văn</option>
                <option value="H2">Tiêu đề lớn</option>
                <option value="H3">Tiêu đề nhỏ</option>
                <option value="BLOCKQUOTE">Trích dẫn</option>
            </select>
            <span class="rte-sep"></span>
            <button type="button" class="rte-btn" data-rte-cmd="bold" title="In đậm (Ctrl+B)"><b>B</b></button>
            <button type="button" class="rte-btn" data-rte-cmd="italic" title="In nghiêng (Ctrl+I)"><i>I</i></button>
            <button type="button" class="rte-btn" data-rte-cmd="underline" title="Gạch chân (Ctrl+U)"><u>U</u></button>
            <button type="button" class="rte-btn" data-rte-cmd="strikeThrough" title="Gạch ngang"><s>S</s></button>
            <button type="button" class="rte-btn" data-rte-highlight title="Tô sáng vàng">🖍</button>
            <span class="rte-sep"></span>
            <button type="button" class="rte-btn" data-rte-cmd="insertUnorderedList" title="Danh sách gạch đầu dòng">• List</button>
            <button type="button" class="rte-btn" data-rte-cmd="insertOrderedList" title="Danh sách đánh số">1. List</button>
            <button type="button" class="rte-btn" data-rte-cmd="justifyLeft" title="Căn trái">≡</button>
            <button type="button" class="rte-btn" data-rte-cmd="justifyCenter" title="Căn giữa">≣</button>
            <button type="button" class="rte-btn" data-rte-cmd="insertHorizontalRule" title="Đường kẻ ngang">―</button>
            <span class="rte-sep"></span>
            <button type="button" class="rte-btn" data-rte-link title="Chèn liên kết">🔗</button>
            <button type="button" class="rte-btn rte-btn-img" data-rte-image title="Chèn ảnh vào ghi chú">🖼 Chèn ảnh</button>
            <span class="rte-sep"></span>
            <button type="button" class="rte-btn" data-rte-cmd="undo" title="Hoàn tác">↶</button>
            <button type="button" class="rte-btn" data-rte-cmd="redo" title="Làm lại">↷</button>
            <button type="button" class="rte-btn" data-rte-cmd="removeFormat" title="Xóa định dạng">Tx</button>
        `;

        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/jpeg,image/png,image/webp';
        fileInput.multiple = true;
        fileInput.hidden = true;

        const editable = document.createElement('div');
        editable.className = 'rte-body';
        editable.contentEditable = 'true';
        editable.setAttribute('data-placeholder', textarea.getAttribute('placeholder') || 'Viết ghi chú của bạn tại đây... (hỗ trợ dán ảnh Ctrl+V hoặc bấm Chèn ảnh)');
        editable.innerHTML = textarea.value || '';

        const statusBar = document.createElement('div');
        statusBar.className = 'rte-status';
        statusBar.textContent = 'Mẹo: Có thể dán ảnh chụp màn hình trực tiếp (Ctrl+V) hoặc bấm "Chèn ảnh".';

        shell.insertBefore(toolbar, textarea);
        shell.insertBefore(editable, textarea);
        shell.insertBefore(statusBar, textarea);
        shell.appendChild(fileInput);

        let savedRange = null;

        function saveSelection() {
            const sel = window.getSelection();
            if (sel && sel.rangeCount > 0 && editable.contains(sel.anchorNode)) {
                savedRange = sel.getRangeAt(0).cloneRange();
            }
        }

        function restoreSelection() {
            editable.focus();
            if (!savedRange) return;
            const sel = window.getSelection();
            if (sel) {
                sel.removeAllRanges();
                sel.addRange(savedRange);
            }
        }

        function syncToTextarea() {
            textarea.value = editable.innerHTML;
        }

        editable.addEventListener('input', syncToTextarea);
        editable.addEventListener('keyup', saveSelection);
        editable.addEventListener('mouseup', saveSelection);
        editable.addEventListener('blur', () => {
            saveSelection();
            syncToTextarea();
        });

        const form = shell.closest('form');
        if (form) {
            form.addEventListener('submit', syncToTextarea);
        }

        // Lệnh định dạng chuẩn
        toolbar.querySelectorAll('[data-rte-cmd]').forEach((btn) => {
            btn.addEventListener('mousedown', (e) => e.preventDefault());
            btn.addEventListener('click', () => {
                restoreSelection();
                document.execCommand(btn.getAttribute('data-rte-cmd'), false, null);
                syncToTextarea();
            });
        });

        // Đổi kiểu khối (P / H2 / H3 / Blockquote)
        const blockSelect = toolbar.querySelector('[data-rte-block]');
        blockSelect.addEventListener('change', () => {
            restoreSelection();
            document.execCommand('formatBlock', false, blockSelect.value);
            syncToTextarea();
        });

        // Tô sáng vàng
        const hlBtn = toolbar.querySelector('[data-rte-highlight]');
        hlBtn.addEventListener('mousedown', (e) => e.preventDefault());
        hlBtn.addEventListener('click', () => {
            restoreSelection();
            document.execCommand('hiliteColor', false, '#fef08a');
            syncToTextarea();
        });

        // Chèn liên kết
        const linkBtn = toolbar.querySelector('[data-rte-link]');
        linkBtn.addEventListener('mousedown', (e) => e.preventDefault());
        linkBtn.addEventListener('click', () => {
            saveSelection();
            const url = window.prompt('Nhập đường dẫn liên kết (https://...):', 'https://');
            if (!url || !/^https?:\/\//i.test(url.trim())) return;
            restoreSelection();
            document.execCommand('createLink', false, url.trim());
            syncToTextarea();
        });

        // Tải ảnh lên server và chèn ngay vào vị trí con trỏ
        async function uploadAndInsertImages(fileList) {
            const files = Array.from(fileList || []).filter((f) => f && f.type && f.type.startsWith('image/'));
            if (files.length === 0) return;

            statusBar.textContent = `⏳ Đang tải lên ${files.length} ảnh...`;
            for (const file of files) {
                const fd = new FormData();
                fd.append('image', file);
                if (notePubId) fd.append('note_public_id', notePubId);

                try {
                    const res = await fetch('/notes/upload-image', {
                        method: 'POST',
                        headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json' },
                        body: fd,
                    });
                    const json = await res.json();
                    if (res.ok && json.success && json.data && json.data.url) {
                        restoreSelection();
                        const imgHtml = `<p><img src="${json.data.url}" alt="${(file.name || 'Ảnh').replace(/"/g, '')}" class="note-inline-img" loading="lazy"></p><p><br></p>`;
                        document.execCommand('insertHTML', false, imgHtml);
                        syncToTextarea();
                        statusBar.textContent = '✓ Đã chèn ảnh vào ghi chú.';
                    } else {
                        statusBar.textContent = '⚠ ' + (json.message || 'Tải ảnh thất bại.');
                    }
                } catch {
                    statusBar.textContent = '⚠ Không thể tải ảnh lên lúc này.';
                }
            }
        }

        const imgBtn = toolbar.querySelector('[data-rte-image]');
        imgBtn.addEventListener('mousedown', (e) => e.preventDefault());
        imgBtn.addEventListener('click', () => {
            saveSelection();
            fileInput.value = '';
            fileInput.click();
        });

        fileInput.addEventListener('change', () => {
            uploadAndInsertImages(fileInput.files);
        });

        // Hỗ trợ dán ảnh trực tiếp Ctrl+V
        editable.addEventListener('paste', (e) => {
            const items = e.clipboardData && e.clipboardData.items ? Array.from(e.clipboardData.items) : [];
            const imageFiles = items
                .filter((it) => it.type && it.type.startsWith('image/'))
                .map((it) => it.getAsFile())
                .filter(Boolean);
            if (imageFiles.length > 0) {
                e.preventDefault();
                saveSelection();
                uploadAndInsertImages(imageFiles);
            }
        });

        // Hỗ trợ kéo thả ảnh vào vùng soạn thảo
        editable.addEventListener('dragover', (e) => {
            e.preventDefault();
            editable.classList.add('is-dragover');
        });
        editable.addEventListener('dragleave', () => editable.classList.remove('is-dragover'));
        editable.addEventListener('drop', (e) => {
            editable.classList.remove('is-dragover');
            const files = e.dataTransfer && e.dataTransfer.files ? e.dataTransfer.files : [];
            if (files.length > 0) {
                e.preventDefault();
                saveSelection();
                uploadAndInsertImages(files);
            }
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initRichEditors);
} else {
    initRichEditors();
}
