// Vanilla JS ES Module — Nhẹ, nhanh, không phụ thuộc thư viện nặng

const htmlEl = document.documentElement;
const csrfMeta = document.querySelector('meta[name="csrf-token"]');
const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

function applyTheme(theme) {
    if (theme === 'dark') {
        htmlEl.setAttribute('data-theme', 'dark');
    } else if (theme === 'light') {
        htmlEl.removeAttribute('data-theme');
    } else {
        const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (prefersDark) {
            htmlEl.setAttribute('data-theme', 'dark');
        } else {
            htmlEl.removeAttribute('data-theme');
        }
    }
}

// Áp dụng giao diện theo cấu hình tài khoản
applyTheme(htmlEl.getAttribute('data-theme-pref') || 'system');

function syncThemePill() {
    const isDark = htmlEl.getAttribute('data-theme') === 'dark';
    document.querySelectorAll('[data-theme-set]').forEach((btn) => {
        const mode = btn.getAttribute('data-theme-set');
        btn.classList.toggle('is-active', (mode === 'dark' && isDark) || (mode === 'light' && !isDark));
    });
}
syncThemePill();

document.querySelectorAll('[data-theme-set]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const mode = btn.getAttribute('data-theme-set') || 'light';
        applyTheme(mode);
        syncThemePill();
        if (csrfToken) {
            try {
                await fetch('/api/v1/me/settings', {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ theme: mode }),
                });
            } catch {
                // Giữ giao diện cục bộ nếu mất mạng
            }
        }
    });
});

// Thu gọn Sidebar trên Desktop và lưu cấu hình qua /api/v1/me/settings
const collapseBtn = document.getElementById('sidebarCollapseBtn');
const appShell = document.getElementById('appShell');
if (collapseBtn && appShell) {
    collapseBtn.addEventListener('click', async () => {
        const collapsed = appShell.classList.toggle('is-collapsed');
        collapseBtn.setAttribute('aria-expanded', String(!collapsed));
        if (csrfToken) {
            try {
                await fetch('/api/v1/me/settings', {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ sidebar_collapsed: collapsed }),
                });
            } catch {
                // Giữ trạng thái giao diện cục bộ nếu mất mạng tạm thời
            }
        }
    });
}

// Chuyển đổi Workspace nhanh (không dùng inline event handler để tuân thủ CSP)
const wsSelect = document.getElementById('workspaceSwitcherSelect');
if (wsSelect && wsSelect.form) {
    wsSelect.addEventListener('change', () => wsSelect.form.submit());
}

// Mobile Bottom Sheet (Tạo mới & Khác)
const backdrop = document.getElementById('mobileSheetBackdrop');
function openSheet(id) {
    closeAllSheets();
    const sheet = document.getElementById(id);
    if (sheet && backdrop) {
        backdrop.classList.add('is-open');
        sheet.classList.add('is-open');
    }
}
function closeAllSheets() {
    if (backdrop) backdrop.classList.remove('is-open');
    document.querySelectorAll('.mobile-sheet.is-open').forEach((el) => el.classList.remove('is-open'));
}

document.querySelectorAll('[data-open-sheet]').forEach((btn) => {
    btn.addEventListener('click', () => openSheet(btn.getAttribute('data-open-sheet')));
});
if (backdrop) {
    backdrop.addEventListener('click', closeAllSheets);
}
document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openCmdPalette();
    } else if (e.key === 'Escape') {
        closeAllSheets();
        closeCmdPalette();
    }
});

// Command Palette (Ctrl+K / Cmd+K) gọi /api/v1/search với debounce
const cmdModal = document.getElementById('cmdPaletteModal');
const cmdInput = document.getElementById('cmdPaletteInput');
const cmdResults = document.getElementById('cmdPaletteResults');
const cmdTrigger = document.getElementById('cmdPaletteTrigger');

function openCmdPalette() {
    if (!cmdModal || !cmdInput) return;
    cmdModal.classList.add('is-open');
    cmdInput.focus();
}
function closeCmdPalette() {
    if (!cmdModal) return;
    cmdModal.classList.remove('is-open');
}
if (cmdTrigger) cmdTrigger.addEventListener('click', openCmdPalette);
if (cmdModal) {
    cmdModal.addEventListener('click', (e) => {
        if (e.target === cmdModal) closeCmdPalette();
    });
}

let searchTimer = null;
if (cmdInput && cmdResults) {
    cmdInput.addEventListener('input', () => {
        const q = cmdInput.value.trim();
        clearTimeout(searchTimer);
        if (q.length < 1) return;
        searchTimer = setTimeout(async () => {
            try {
                const res = await fetch(`/api/v1/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const json = await res.json();
                const items = Array.isArray(json.data) ? json.data : [];
                cmdResults.textContent = '';
                if (items.length === 0) {
                    const li = document.createElement('li');
                    li.className = 'flat-list-item';
                    li.textContent = 'Không tìm thấy kết quả phù hợp.';
                    cmdResults.appendChild(li);
                    return;
                }
                items.forEach((item) => {
                    const li = document.createElement('li');
                    li.className = 'flat-list-item';
                    const a = document.createElement('a');
                    a.href = item.url;
                    a.textContent = item.title;
                    const meta = document.createElement('span');
                    meta.className = 'form-hint';
                    meta.textContent = `${item.type_label} · ${item.workspace_name}`;
                    li.appendChild(a);
                    li.appendChild(meta);
                    cmdResults.appendChild(li);
                });
            } catch {
                // Bỏ qua lỗi mạng tạm thời
            }
        }, 180);
    });
}

// Đăng ký Service Worker PWA an toàn (chỉ cache static assets) & xóa cache khi logout
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
    document.querySelectorAll('form[action="/logout"]').forEach((form) => {
        form.addEventListener('submit', () => {
            if (navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage({ type: 'CLEAR_CACHES' });
            }
        });
    });
}
