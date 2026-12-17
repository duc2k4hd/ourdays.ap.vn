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
    if (e.key === 'Escape') {
        closeAllSheets();
    }
});
