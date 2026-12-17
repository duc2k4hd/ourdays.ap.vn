# LỘ TRÌNH TRIỂN KHAI DỰ ÁN (IMPLEMENTATION ROADMAP)

Mỗi giai đoạn (Phase) phải đạt trạng thái **chạy được thực tế**, có migration, có kiểm thử tự động và cập nhật tài liệu trước khi chuyển sang giai đoạn tiếp theo.

---

## Phase 0 — Phân tích & Thiết kế Nền tảng — `[ĐÃ HOÀN THÀNH]`
- [x] Khảo sát mã nguồn hiện tại và môi trường (PHP 8.4.4, Composer 2.8.6, các extension lõi).
- [x] Hoàn thiện 13 tài liệu phân tích & thiết kế trong `docs/`.

## Phase 1 — Foundation (Lõi PHP MVC, Bảo mật, Google Auth & App Shell) — `[ĐÃ HOÀN THÀNH]`
- [x] Cấu trúc dự án PHP MVC Modular Monolith, PSR-4 autoloading, `.env.example`, `composer.json` (0 lỗ hổng `composer audit`).
- [x] Core: `Application`, `Container`, `Router`, `Request`, `Response`, `Database` (PDO), `Session` (DB-backed), `View` (auto-escape), `ExceptionHandler` (kèm `request_id`), `FileCache`/`ArrayCache`.
- [x] Middleware: `RequestId`, `SecurityHeaders` (CSP nonce), `Session`, `Csrf`, `RateLimit`, `Auth`.
- [x] Migration `001_create_identity_tables.php` và trình chạy `bin/migrate.php` (hỗ trợ `up` và `rollback`).
- [x] Google OAuth 2.0 + OIDC + PKCE (`/login`, `/auth/google`, `/auth/google/callback`, `/logout`).
- [x] Quản lý hồ sơ, phiên đăng nhập và giao diện (`/settings/profile`, `/settings/security`, `/settings/appearance`, `/api/v1/me*`).
- [x] Design System CSS Tokens (Light/Dark) + App Shell Desktop & Mobile theo wireframe.
- [x] Bộ Unit, Feature & Security Tests (12/12 tests, 86 assertions pass).

## Phase 2 — Workspace & Authorization (Cốt lõi Phân quyền) — `[ĐÃ HOÀN THÀNH]`
- [x] Migration `002_create_workspace_and_permission_tables.php` (`permissions`, `workspaces`, `workspace_roles`, `workspace_role_permissions`, `workspace_members`, `resources`, `resource_permissions`, `workspace_invitations`, `audit_logs`, `security_logs`) kèm seed 14 quyền chuẩn & 5 vai trò hệ thống.
- [x] Tự động tạo Personal Workspace trong Transaction khi đăng ký lần đầu (`AuthService` + `WorkspaceService`).
- [x] CRUD Shared Workspace, Workspace Switcher (chuyển nhanh + chế độ Tổng hợp `all`), quản lý thành viên & cài đặt.
- [x] `AuthorizationService` tập trung (Deny by Default, RBAC + Resource-level + Anti-Privilege Escalation + `permission_version` invalidation).
- [x] `InvitationService` (token 32 bytes lưu SHA-256, dùng 1 lần, hạn dùng, xác minh email OIDC) & `ResourceSharingService`.
- [x] `AuditLogger` ghi nhật ký kiểm toán & sự kiện bảo mật (lọc sạch secret/token).
- [x] Bộ Authorization & Security Tests Phase 2 (19/19 tests, 197 assertions pass).

## Phase 3 — Module Địa điểm (Places — Trọng tâm) — `[ĐÃ HOÀN THÀNH]`
- [x] Migration `003_create_places_and_media_tables.php` (`media_files`, `media_attachments`, `place_categories` dạng cây + seed, `regions` có nguồn/phiên bản + seed Hải Phòng/VN, `places` với khóa ngoại tổng hợp `(resource_id, workspace_id)`, `place_favorites`, `place_visits`, `saved_filters`).
- [x] Upload ảnh an toàn (`MediaService`: kiểm tra extension/MIME/pixel, tái mã hóa GD xóa 100% EXIF/GPS, tạo thumbnail, lưu `storage/private/`, phục vụ qua `/media/{id}` kiểm tra quyền tài nguyên cha).
- [x] `MapProviderInterface` + `LeafletMapProvider`.
- [x] CRUD Địa điểm, Optimistic Locking (`409 Conflict`), phát hiện trùng lặp, lọc đa tiêu chí (có/không dấu tiếng Việt, bounding box, sort allowlist, chống N+1), lịch sử ghé thăm tự cập nhật `visit_count`/`last_visited_at`, bulk update kiểm tra quyền từng mục.
- [x] Giao diện Địa điểm Desktop 2 cột (List + Map) và Mobile Filter Chips + danh sách gọn chuẩn wireframe.
- [x] Bộ Feature & Security Tests Phase 3 (23/23 tests pass).

## Phase 4 — Quan hệ, Ngày quan trọng, Lịch & Nhắc nhở — `[ĐÃ HOÀN THÀNH]`
- [x] Migration `004_create_contacts_events_and_notifications_tables.php` (`contacts`, `birthdays`, `birthday_wishes_log`, `anniversaries`, `calendar_events`, `recurrence_exceptions`, `reminders`, `notifications`, `notification_jobs`, `failed_jobs`).
- [x] `LunarCalendar` (chuyển đổi Âm lịch ↔ Dương lịch Việt Nam GMT+7, hỗ trợ tháng nhuận) và `DateMath` (chính sách 29/02, không biết năm sinh không hiển thị tuổi, đếm ngày kỷ niệm `zero_based`/`one_based`, mốc 30/100/365/500/1000 ngày).
- [x] `LifeService`, `CalendarService` (tổng hợp đa nguồn theo quyền + xuất `.ics` chuẩn RFC 5545), `NotificationScheduler` (idempotency key, exponential backoff, dead-letter `failed_jobs`, kiểm tra lại quyền trước khi gửi) và CLI `bin/scheduler.php`, `bin/worker.php` (có `flock`).
- [x] Giao diện Danh bạ, Sinh nhật, Kỷ niệm, Lịch, Thông báo và cập nhật Mobile Bottom Nav đúng wireframe.
- [x] Bộ Unit, Feature & Security Tests Phase 4 (30/30 tests pass).

## Phase 5 — Kế hoạch Đi chơi, Công việc & Chi phí Chung — `[ĐÃ HOÀN THÀNH]`
- [x] Migration `005_create_plans_tasks_and_expenses_tables.php` (`plans`, `plan_members`, `plan_itinerary_items`, `plan_checklists`, `polls`, `poll_options`, `poll_votes`, `tasks`, `expenses`, `expense_splits`, `expense_settlements`).
- [x] `App\Support\Money` (minor units số nguyên + `bcmath` + Largest Remainder Method đảm bảo tổng phần chia luôn khớp tuyệt đối 100%, không dùng float).
- [x] `PlanService` (lịch trình dùng snapshot địa điểm giới hạn không lộ ghi chú riêng tư, RSVP, bình chọn, checklist), `TaskService` (đánh dấu hoàn thành 1-click), `ExpenseService` (chia đều/chính xác/tỷ lệ/số phần & tổng hợp số dư ròng).
- [x] Giao diện `/plans`, `/plans/{id}`, `/tasks`, `/expenses` và cập nhật Sidebar.
- [x] Bộ Unit, Feature & Security Tests Phase 5 (35/35 tests pass).

## Phase 6 — Nội dung Cá nhân, Bộ sưu tập & Quà tặng — `[ĐÃ HOÀN THÀNH]`
- [x] Migration `006_create_content_and_collections_tables.php` (`memories`, `notes`, `note_versions`, `wishlist_items`, `gift_ideas`, `collections`, `collection_items`).
- [x] `App\Support\SafeMarkdown` (escape HTML thô, chặn `<script>` / `javascript:`, hỗ trợ heading/bold/italic/code/checklist).
- [x] `ContentService` & `ContentController`: Memories (mặc định riêng tư + On This Day), Notes (lịch sử phiên bản + Optimistic Locking), Wishlist (chuyển trực tiếp thành Kế hoạch), Gift Ideas (ẩn khỏi người nhận `hidden_from_user_id`), Collections (lọc quyền từng tài nguyên con).
- [x] Giao diện `/memories`, `/notes`, `/wishlists`, `/gifts`, `/collections` và cập nhật Sidebar.
- [x] Bộ Unit, Feature & Security Tests Phase 6 (38/38 tests pass).

## Phase 7 — Hoàn thiện Trải nghiệm & Hệ thống — `[ĐÃ HOÀN THÀNH]`
- [x] Dashboard thực dụng với 100% dữ liệu thật (Hôm nay, Thao tác nhanh 2×2, Sắp tới, On This Day, Địa điểm mới lưu) chuẩn wireframe.
- [x] `SearchService`, trang `/search`, API `/api/v1/search` & Command Palette (`Ctrl+K` / `Cmd+K`) hỗ trợ tiếng Việt có/không dấu, tuân thủ quyền tuyệt đối.
- [x] `TrashService` & trang `/trash` kiểm tra độc lập quyền `restore` và `force_delete` (chỉ Owner được xóa vĩnh viễn).
- [x] `DataExportService` & trang `/settings/data` xuất dữ liệu cá nhân JSON có `Cache-Control: no-store` và ghi `audit_logs`.
- [x] PWA an toàn (`manifest.webmanifest`, `sw.js` chỉ cache static `/assets/*`, tự xóa cache khi logout).
- [x] Bộ Feature & Security Tests Phase 7 (41/41 tests pass).

## Phase 8 — Admin Panel (`/admin`) — `[ĐÃ HOÀN THÀNH]`
- [x] Migration `007_create_admin_and_system_tables.php` (`admin_roles` 6 vai trò, `admin_role_permissions`, `admin_user_roles`, `system_settings`, `feature_flags`).
- [x] `AdminAuthorizationService`, `AdminMiddleware` (tách biệt hoàn toàn khỏi Workspace RBAC, ghi `security_logs` khi truy cập trái phép, chống tự nâng quyền Super Admin).
- [x] `AdminService`, `AdminController`, `routes/admin.php`, layout riêng `layouts/admin.php`: Admin Dashboard số liệu thực tế, Quản lý User (khóa/mở khóa + thu hồi session tức thời), Audit Logs, Security Logs, Failed Jobs, System Settings (che kín secrets không hiển thị plaintext), CLI `bin/promote-admin.php`.
- [x] Bộ Security Tests Phase 8 (44/44 tests pass).

## Phase 9 — Production Readiness — `[ĐÃ HOÀN THÀNH — CHỜ VERIFY MÔI TRƯỜNG THẬT]`
- [x] Rà soát cú pháp toàn bộ tệp PHP (`php -l`: 0 lỗi), kiểm toán phụ thuộc (`composer audit`: 0 lỗ hổng).
- [x] Toàn bộ 44 automated tests (Unit, Feature, Authorization, Security) vượt qua 100% với 0 warnings.
- [x] Chuẩn bị tệp cấu hình triển khai thực tế (`deploy/nginx.conf.example`, `bin/migrate.php`, `bin/scheduler.php`, `bin/worker.php`, `bin/promote-admin.php`, `.env.example`, `docs/DEPLOYMENT.md`).
- [ ] **Chưa xác minh trên môi trường thật** (cần thực hiện khi triển khai lên server production): chạy migration trực tiếp trên MySQL/MariaDB, kiểm thử đăng nhập Google OAuth thật, kiểm thử Responsive thực tế trên thiết bị iOS/Android/Safari, đo Core Web Vitals thực tế (P75), và diễn tập Backup & Restore.
