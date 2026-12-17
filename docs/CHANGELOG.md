# NHẬT KÝ THAY ĐỔI (CHANGELOG)

Định dạng theo chuẩn [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/).

---

## [0.1.0] - 2026-12-17 — Hoàn tất Phase 0 (Phân tích & Thiết kế)

### Đã thêm
- Khảo sát môi trường hệ thống (PHP 8.4.4, Composer 2.8.6, các extension PHP lõi).
- Tạo bộ 13 tài liệu nền tảng trong thư mục `docs/`:
  - `docs/PRODUCT_REQUIREMENTS.md` — Phân tích nghiệp vụ và Sitemap.
  - `docs/ARCHITECTURE.md` — Kiến trúc PHP MVC Modular Monolith và đề xuất thư viện Composer.
  - `docs/DATABASE.md` — Thiết kế bảng, khóa ngoại tổng hợp, chỉ mục và chiến lược hiệu năng.
  - `docs/ERD.md` — Sơ đồ thực thể quan hệ Mermaid cho toàn bộ miền nghiệp vụ.
  - `docs/PERMISSIONS.md` — Ma trận phân quyền Workspace RBAC, Resource-level và Admin RBAC.
  - `docs/SECURITY.md` — Kiến trúc bảo mật theo mục tiêu OWASP ASVS Level 2.
  - `docs/THREAT_MODEL.md` — Mô hình hóa mối đe dọa STRIDE (`TM-01` đến `TM-13`).
  - `docs/DESIGN_SYSTEM.md` — Hệ thống thiết kế UI/UX, Design Tokens, bố cục Desktop & Mobile.
  - `docs/API.md` — Quy ước và danh mục REST API nội bộ `/api/v1`.
  - `docs/DEPLOYMENT.md` — Hướng dẫn triển khai Nginx, PHP-FPM, Cron, Backup & Restore.
  - `docs/TESTING.md` — Chiến lược kiểm thử tự động và tiêu chí nghiệm thu.
  - `docs/ROADMAP.md` — Lộ trình triển khai theo từng Phase (0 → 9).
  - `docs/CHANGELOG.md` — Nhật ký thay đổi dự án.
