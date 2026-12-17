# NHẬT KÝ THAY ĐỔI (CHANGELOG)

Định dạng theo chuẩn [Keep a Changelog](https://keepachangelog.com/vi/1.1.0/).

---

## [1.1.0] - 2026-12-17 — Hoàn tất Giai đoạn Mở rộng A & B (Email Automation, Smart Reminders, English Routes & Business Expansion)

### Đã thêm
- **Hệ thống Email Trung tâm**: PHPMailer v7.5.0, `SmtpEmailProvider` (chống SSRF & CRLF Injection), `Crypto` (AES-256-GCM), `EmailTemplateService` (8 mẫu seed, allowlist biến, chống XSS), `EmailQueueService` (atomic claiming, suppression list, kiểm tra lại quyền trước khi gửi), `AutomationService` (Transactional Outbox + điều kiện AND/OR an toàn + chống đệ quy), `DigestService`, `SmartReminderService`, `bin/console` (10 lệnh hợp nhất + `routes:audit`).
- **Mở rộng Nghiệp vụ Đời sống**: Migration `009_create_expansion_modules_tables.php`, `ExpansionService`, `ExpansionController` và giao diện `/inbox` (+ convert sang Place/Task/Note/Plan), `/today`, `/upcoming`, `/reminders`, `/automations`, `/habits`, `/goals`, `/milestones`, `/important-dates`, `/saved-links`, `/ideas`, `/timeline`, `/insights`, `/settings/notifications`, `/settings/modules`.
- **Tài liệu bổ sung**: `EMAIL_SYSTEM.md`, `AUTOMATION_ENGINE.md`, `ROUTING_CONVENTIONS.md`, `FEATURE_INVENTORY.md`, `SECURITY_CHECKLIST.md`, `ADMIN_GUIDE.md`.
- **Kiểm thử**: `EmailAutomationEdgeCasesTest` và `ExpansionModulesTest` (49/49 tests pass, 100% English routes audit pass).

## [1.0.0] - 2026-12-17 — Hoàn tất Phase 8 (Admin Panel) & Phase 9 (Production Readiness)

### Đã thêm
- Migration `007_create_admin_and_system_tables.php` với 6 vai trò quản trị tách biệt hoàn toàn khỏi quyền Workspace.
- `AdminAuthorizationService`, `AdminMiddleware`, `AdminService`, `AdminController`, `routes/admin.php` và layout riêng `layouts/admin.php`.
- Admin Dashboard số liệu thực tế 100%, quản lý người dùng (khóa/mở khóa + thu hồi toàn bộ phiên tức thời), Audit Logs, Security Logs, Jobs, System Settings (không lộ secret plaintext).
- CLI `bin/promote-admin.php` và cấu hình triển khai `deploy/nginx.conf.example`.
- Bộ kiểm thử bảo mật quản trị `tests/Security/Phase8AdminSecurityTest.php`.

## [0.8.0] - 2026-12-17 — Hoàn tất Phase 7 (Dashboard thật, Global Search, Command Palette, Trash & PWA)

### Đã thêm
- Nâng cấp Dashboard (`HomeController::dashboard`, `pages/dashboard.php`) hiển thị 100% dữ liệu thật từ các module theo đúng wireframe.
- `SearchService`, `/search`, `/api/v1/search` và Command Palette (`Ctrl+K` / `Cmd+K`) hỗ trợ tiếng Việt có/không dấu, tuân thủ phạm vi quyền truy cập.
- `TrashService` và `/trash` với phân tách độc lập quyền `restore` và `force_delete`.
- `DataExportService` và `/settings/data` xuất dữ liệu cá nhân JSON có ghi audit log.
- PWA an toàn (`public/manifest.webmanifest`, `public/sw.js` chỉ cache `/assets/*`, xóa cache khi đăng xuất).
- Bộ kiểm thử `Phase7ExperienceTest` và `Phase7SecurityTest`.

## [0.7.0] - 2026-12-17 — Hoàn tất Phase 6 (Nội dung Cá nhân, Bộ sưu tập & Quà tặng)

### Đã thêm
- Migration `006_create_content_and_collections_tables.php`.
- `App\Support\SafeMarkdown` render Markdown an toàn chống XSS.
- `ContentService`, `ContentController` và 5 trang giao diện `/memories` (kèm On This Day), `/notes` (versioning + Optimistic Locking), `/wishlists` (chuyển thành Kế hoạch), `/gifts` (ẩn khỏi người nhận `hidden_from_user_id`), `/collections` (kiểm tra quyền từng tài nguyên con).
- Bộ kiểm thử `SafeMarkdownTest`, `Phase6ContentTest`, `Phase6ContentSecurityTest`.

## [0.6.0] - 2026-12-17 — Hoàn tất Phase 5 (Kế hoạch đi chơi, Công việc & Chi phí chung)

### Đã thêm
- Migration `005_create_plans_tasks_and_expenses_tables.php`.
- `App\Support\Money` xử lý chia tiền chính xác theo minor units + `bcmath` + Largest Remainder Method (không dùng float).
- `PlanService`, `TaskService`, `ExpenseService`, `PlanningController` và các trang `/plans`, `/plans/{id}`, `/tasks`, `/expenses`.
- Cơ chế snapshot địa điểm giới hạn khi đưa vào lịch trình chung nhằm bảo vệ tuyệt đối ghi chú và quyền riêng tư của địa điểm gốc.
- Bộ kiểm thử `MoneySplitTest`, `Phase5PlanningTest` và `Phase5SecurityTest`.

## [0.5.0] - 2026-12-17 — Hoàn tất Phase 4 (Danh bạ, Sinh nhật, Kỷ niệm, Lịch & Notification Scheduler)

### Đã thêm
- Migration `004_create_contacts_events_and_notifications_tables.php`.
- `App\Support\LunarCalendar` (chuyển đổi Âm lịch Việt Nam GMT+7 chuẩn xác, hỗ trợ tháng nhuận) và `App\Support\DateMath` (chính sách sinh nhật 29/02, đếm ngày kỷ niệm `zero_based`/`one_based`, cột mốc).
- `LifeService`, `CalendarService` (tổng hợp đa nguồn tuân thủ quyền + xuất `.ics`), `NotificationScheduler` (idempotency key, exponential backoff, kiểm tra lại quyền trước khi phát thông báo) cùng CLI `bin/scheduler.php` và `bin/worker.php` có khóa chống chạy chồng lấn.
- Giao diện `/contacts`, `/birthdays`, `/anniversaries`, `/calendar`, `/notifications` và cập nhật Sidebar + Mobile Bottom Nav.
- Bộ kiểm thử `LunarAndDateMathTest`, `Phase4LifeModulesTest` và `Phase4LifeSecurityTest`.

## [0.4.0] - 2026-12-17 — Hoàn tất Phase 3 (Module Địa điểm & Media Upload an toàn)

### Đã thêm
- Migration `003_create_places_and_media_tables.php` kèm seed danh mục cây đa cấp và khu vực địa lý (Việt Nam, Hải Phòng và các quận/huyện/khu vực quen dùng).
- `MediaService` và `MediaController`: xác minh extension/MIME/pixel, tái mã hóa GD xóa 100% EXIF/GPS, tạo thumbnail, lưu ngoài `public/` tại `storage/private/`, chỉ phục vụ sau khi xác thực quyền tài nguyên cha tại `/media/{id}`.
- `MapProviderInterface` và `LeafletMapProvider`.
- `PlaceRepository`, `PlaceService`, `PlaceController`, `ApiPlaceController`: CRUD địa điểm, tìm kiếm tiếng Việt có/không dấu, bộ lọc đa tiêu chí, Optimistic Locking (`409 Conflict`), phát hiện trùng lặp, lịch sử ghé thăm tự cập nhật thống kê, bulk update kiểm tra quyền từng mục.
- Giao diện Địa điểm Desktop 2 cột (List + Map) và Mobile Filter Chips chuẩn wireframe, cùng `public/assets/js/places.js`.
- Bộ kiểm thử `tests/Feature/PlaceModuleTest.php` và `tests/Security/Phase3PlaceSecurityTest.php`.

## [0.3.0] - 2026-12-17 — Hoàn tất Phase 2 (Workspace & Authorization)

### Đã thêm
- Migration `002_create_workspace_and_permission_tables.php` với khóa ngoại tổng hợp `(id, workspace_id)` trên bảng `resources`, seed 14 quyền chuẩn và 5 vai trò mặc định (`owner`, `manager`, `editor`, `contributor`, `viewer`).
- `AuditLogger` và `AuthorizationService` tập trung (Deny by Default, phân quyền 2 tầng Workspace RBAC + Resource-level, chống nâng quyền, vô hiệu hóa `permission_version` tức thời).
- Tự động tạo Personal Workspace trong Transaction khi đăng nhập lần đầu.
- `WorkspaceService`, `InvitationService` (token hash 1 lần, hạn 7 ngày, xác minh email OIDC), `ResourceSharingService`, `WorkspaceContextMiddleware`.
- Giao diện & API quản lý Không gian, Thành viên, Cài đặt không gian, Lời mời, Được chia sẻ với tôi và Workspace Switcher (không dùng inline JS, tuân thủ CSP).
- Bộ kiểm thử bảo mật phân quyền (`tests/Security/Phase2AuthorizationTest.php`) và kiểm thử chức năng (`tests/Feature/WorkspaceAndSharingTest.php`).

## [0.2.0] - 2026-12-17 — Hoàn tất Phase 1 (Foundation)

### Đã thêm
- Lõi PHP MVC Modular Monolith (`app/Core/`, `app/Support/`, `app/Contracts/`, `config/`, `bootstrap/`, `public/index.php`).
- Chuỗi Middleware bảo mật: `RequestIdMiddleware`, `SecurityHeadersMiddleware` (CSP nonce, `X-Frame-Options`, `X-Content-Type-Options`), `SessionMiddleware`, `CsrfMiddleware`, `RateLimitMiddleware`, `AuthMiddleware`.
- Hệ thống Migration (`app/Core/Migrator.php`, `bin/migrate.php`) và migration `001_create_identity_tables.php`.
- Module xác thực Google OAuth 2.0 + OpenID Connect (PKCE S256, `state`, `nonce`, xác thực JWKS RS256 qua `firebase/php-jwt` v7.3.1).
- Module quản lý Hồ sơ, Phiên đăng nhập và Giao diện (`/settings/profile`, `/settings/security`, `/settings/appearance`, `/api/v1/me*`).
- Design System phẳng (Light/Dark mode) và App Shell riêng biệt cho Desktop & Mobile theo wireframe.
- Bộ kiểm thử tự động PHPUnit (`tests/Unit`, `tests/Feature`, `tests/Security`).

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
