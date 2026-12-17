# KIẾN TRÚC HỆ THỐNG (SYSTEM ARCHITECTURE)

## 1. Tổng quan Kiến trúc

Hệ thống được thiết kế theo mô hình **Modular Monolith** trên nền **PHP 8.4+ MVC thuần**, không sử dụng framework nặng (như Laravel/Symfony full-stack), nhằm đảm bảo:
- **Tốc độ thực thi tối đa**: Vòng đời request gọn nhẹ, ít lớp trung gian dư thừa, tối ưu truy vấn SQL trực tiếp bằng PDO Prepared Statements.
- **Ranh giới nghiệp vụ rõ ràng**: Mỗi miền nghiệp vụ (Domain) được đóng gói trong `app/Modules/<Module>/`.
- **Bảo mật tập trung**: Xác thực, phân quyền, kiểm tra dữ liệu, CSRF, rate limiting và xử lý ngoại lệ được thực thi thống nhất ở tầng lõi.
- **Dễ bảo trì và kiểm thử**: Tách biệt rõ Controller, Service, Repository/Model, Policy, Validator và View.

---

## 2. Luồng Xử lý Request

```text
HTTP Request
  └── public/index.php (Front Controller)
        └── Bootstrap (Autoload, Env, Timezone, Error Handler, DI Container)
              └── Middleware Pipeline (Global)
                    ├── RequestIdMiddleware (gắn X-Request-Id cho log & lỗi)
                    ├── SecurityHeadersMiddleware (CSP, HSTS, X-Frame-Options...)
                    ├── SessionMiddleware (Server-side session an toàn)
                    └── CsrfMiddleware (bảo vệ POST/PATCH/PUT/DELETE)
                          └── Router (khớp route tĩnh trước dynamic route)
                                └── Route Middleware (Auth, AdminAuth, RateLimit, WorkspaceContext)
                                      └── Controller (điều phối mỏng)
                                            ├── Validator / Request DTO (chống Mass Assignment)
                                            ├── AuthorizationService / Policy (Deny by Default)
                                            └── Service Layer (nghiệp vụ + Transaction)
                                                  └── Repository / PDO (Prepared Statements)
                                                        └── Response (SSR HTML View hoặc JSON /api/v1)
```

---

## 3. Cấu trúc Thư mục Dự án

```text
ourdays.ap.vn/
├── app/
│   ├── Core/                       # Lõi ứng dụng MVC
│   │   ├── Application.php
│   │   ├── Config.php
│   │   ├── Container.php           # Lightweight PSR-11-style DI Container
│   │   ├── Database.php            # PDO wrapper + Transaction + Query logger
│   │   ├── ExceptionHandler.php    # Xử lý lỗi tập trung + Request ID
│   │   ├── Request.php             # Immutable-like HTTP Request abstraction
│   │   ├── Response.php            # HTML, JSON, Redirect, Streamed File Response
│   │   ├── Router.php              # Static-first + parameterized routing
│   │   ├── Session.php             # Server-side DB/Redis session handler
│   │   └── View.php                # Template engine tối giản có auto-escape
│   ├── Contracts/                  # Các interface mở rộng
│   │   ├── CacheInterface.php
│   │   ├── MapProviderInterface.php
│   │   ├── MailerInterface.php
│   │   └── StorageInterface.php
│   ├── Http/
│   │   ├── Controllers/            # Controller dùng chung (Home, Health, Legal)
│   │   ├── Middleware/             # Auth, Admin, CSRF, RateLimit, SecurityHeaders, Workspace
│   │   └── Requests/               # Base FormRequest / Validator
│   ├── Modules/                    # Các module nghiệp vụ độc lập
│   │   ├── Auth/                   # Google OAuth 2.0 + OIDC + PKCE
│   │   ├── User/                   # Hồ sơ, cài đặt, phiên đăng nhập, xuất/xóa dữ liệu
│   │   ├── Workspace/              # Personal/Shared workspace, thành viên, lời mời
│   │   ├── Permission/             # RBAC + Resource-level AuthorizationService + Policies
│   │   ├── Place/                  # Địa điểm, danh mục, khu vực, lịch sử ghé thăm, bản đồ
│   │   ├── Contact/                # Danh bạ & mối quan hệ
│   │   ├── Birthday/               # Sinh nhật dương lịch & âm lịch Việt Nam
│   │   ├── Anniversary/            # Ngày kỷ niệm & cột mốc
│   │   ├── Calendar/               # Lịch trung tâm, RRULE, ICS
│   │   ├── Plan/                   # Kế hoạch, lịch trình, bình chọn, checklist
│   │   ├── Expense/                # Chi phí, chia tiền chính xác, hoàn trả
│   │   ├── Task/                   # Công việc, checklist, Kanban
│   │   ├── Memory/                 # Kỷ niệm, nhật ký, album, On This Day
│   │   ├── Note/                   # Ghi chú Markdown an toàn, versioning, optimistic lock
│   │   ├── Wishlist/               # Bucket list & Wishlist
│   │   ├── Gift/                   # Ý tưởng quà tặng (ẩn với người nhận)
│   │   ├── Collection/             # Bộ sưu tập đa tài nguyên
│   │   ├── Media/                  # Upload an toàn, re-encode, strip EXIF, private delivery
│   │   ├── Notification/           # In-app, Email, Web Push, Queue & Scheduler
│   │   ├── Search/                 # Global Search & Command Palette (có/không dấu)
│   │   ├── Trash/                  # Soft delete, khôi phục, xóa vĩnh viễn
│   │   └── Admin/                  # Khu vực quản trị /admin riêng biệt
│   ├── Policies/                   # Base Policy & chính sách dùng chung
│   ├── Jobs/                       # Background jobs (Notification, Cleanup, Export)
│   ├── Events/                     # Domain events
│   ├── Listeners/                  # Audit log listener, cache invalidation listener
│   └── Support/                    # Helpers: Str (bỏ dấu TV), Date, Money, Arr, Ulid, Crypto
├── bin/                            # CLI scripts (migrate, seed, scheduler, worker, cleanup)
├── bootstrap/                      # Khởi tạo ứng dụng (app.php, env.php)
├── config/                         # Tệp cấu hình đọc từ $_ENV (app, database, auth, cache, mail, security)
├── database/
│   ├── migrations/                 # Migration SQL/PHP đánh số tuần tự có up/down
│   ├── seeders/                    # Seeder danh mục mặc định, vai trò hệ thống, dữ liệu giả lập
│   └── factories/                  # Factory phục vụ kiểm thử tự động
├── docs/                           # Tài liệu kỹ thuật (Phase 0 và cập nhật theo từng Phase)
├── public/                         # Document Root duy nhất của Web Server
│   ├── index.php
│   ├── manifest.webmanifest        # PWA manifest (Phase 7)
│   └── assets/                     # CSS, JS ES Modules, icons (có fingerprinting)
├── resources/
│   ├── views/                      # Layouts, partials, components, pages theo module
│   ├── css/                        # Design tokens, base, components, layout, responsive
│   ├── js/                         # ES Modules theo tính năng (không dùng bundler khổng lồ)
│   └── lang/                       # Tệp ngôn ngữ (vi/, en/)
├── routes/
│   ├── web.php                     # Routes giao diện SSR
│   ├── api.php                     # Routes API /api/v1
│   └── admin.php                   # Routes quản trị /admin
├── storage/                        # NGOÀI public root (cấm truy cập trực tiếp từ web)
│   ├── private/                    # Ảnh & file riêng tư của người dùng
│   ├── cache/                      # File cache fallback & rate limit
│   ├── logs/                       # Nhật ký hệ thống theo ngày
│   └── temp/                       # Tệp tạm upload/export (tự dọn định kỳ)
├── tests/
│   ├── Unit/
│   ├── Integration/
│   ├── Feature/
│   └── Security/                   # Kiểm thử phân quyền, IDOR, CSRF, XSS, Upload
├── .env.example
├── .gitignore
├── composer.json
└── README.md
```

---

## 4. Thiết kế Các Thành phần Cốt lõi

### 4.1. Database Layer (`app/Core/Database.php`)
- Kết nối PDO với cấu hình bắt buộc:
  - `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
  - `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
  - `PDO::ATTR_EMULATE_PREPARES => false` (sử dụng native prepared statements)
  - Charset `utf8mb4` và `SET time_zone = '+00:00'` ngay khi khởi tạo kết nối.
- Hỗ trợ nested transaction (savepoints) để các Service lồng nhau vẫn đảm bảo toàn vẹn dữ liệu.
- Tách bạch rõ truy vấn đọc và ghi, không dùng `SELECT *`, mọi truy vấn danh sách đều có phân trang phía máy chủ (`LIMIT/OFFSET` hoặc cursor pagination cho bảng lớn).

### 4.2. Caching Strategy (`CacheInterface`)
Tuân thủ phương châm: **Tốc độ đến từ mã nguồn và chỉ mục CSDL tối ưu; Cache chỉ dùng để tránh tải lặp lại CSDL cho dữ liệu ít thay đổi**.
- **Drivers**: `RedisCache` (ưu tiên trên production nếu có extension `redis`), `FileCache` (fallback mặc định trên môi trường chưa có Redis), `ArrayCache` (trong unit test).
- **Quy tắc an toàn cache**:
  - Chỉ cache dữ liệu công cộng/dùng chung (danh mục hệ thống, cấu hình hệ thống, vùng địa lý) hoặc cache phân vùng theo `user_id` + `workspace_id` + `permission_version`.
  - Khi thay đổi quyền thành viên hoặc chia sẻ tài nguyên, tăng `permission_version` để vô hiệu hóa cache quyền ngay lập tức.
  - Tuyệt đối không cache trang cá nhân trên CDN hay Service Worker.

### 4.3. View Engine & Frontend Architecture
- **Server-Side Rendering (SSR)** bằng PHP template nhẹ trong `app/Core/View.php`:
  - Cung cấp helper escape theo ngữ cảnh: `e()` (HTML text), `ea()` (HTML attribute), `eu()` (URL), `ej()` (JSON an toàn cho script).
  - Hỗ trợ Layout, Section và Reusable UI Components (`resources/views/components/`).
- **Frontend JS ES Modules**:
  - Viết bằng Vanilla JavaScript ES Modules chuẩn, không cần bước build phức tạp hoặc thư viện nặng.
  - Tải động (lazy import) các module nặng (ví dụ: bản đồ Leaflet, lịch, trình soạn thảo Markdown) chỉ trên trang cần dùng.
  - Giao tiếp AJAX qua `/api/v1` với CSRF header `X-CSRF-Token`.

### 4.4. Map Provider Interface (`MapProviderInterface`)
- Tách biệt logic hiển thị và tìm kiếm bản đồ khỏi nhà cung cấp cụ thể.
- Cài đặt mặc định: `LeafletOsmProvider` (Leaflet + nguồn tile tuân thủ điều khoản sử dụng).
- Sẵn sàng mở rộng `GoogleMapsProvider` khi cấu hình API key.

### 4.5. Storage & Media Pipeline (`StorageInterface`)
- Mọi tệp tải lên lưu tại `storage/private/{year}/{month}/{ulid}.{ext}` (tên ngẫu nhiên, ngoài `public/`).
- Ảnh tải lên đi qua pipeline kiểm tra: allowlist extension → xác minh MIME bằng `finfo` → kiểm tra kích thước & số pixel chống decompression bomb → giải mã & tái mã hóa bằng GD/Imagick (loại bỏ toàn bộ EXIF/GPS và payload ẩn) → tạo thumbnail WebP/JPEG.
- Phục vụ ảnh/file riêng tư qua endpoint `/media/{ulid}` đã xác thực session + kiểm tra quyền tài nguyên cha, trả header `X-Content-Type-Options: nosniff` và `Cache-Control: private, max-age=3600` (hoặc `no-store` với tài liệu nhạy cảm).

### 4.6. Queue & Scheduler
- Chạy qua Cron Job mỗi phút (`php bin/scheduler.php`) và Queue Worker (`php bin/worker.php`).
- Dùng cơ chế khóa (advisory lock CSDL hoặc file lock) chống chạy chồng lấn.
- Mỗi job có `idempotency_key`, `attempts`, `max_attempts`, `available_at` (exponential backoff) và bảng `failed_jobs`.

---

## 5. Danh sách Thư viện Composer Đề xuất (Cần phê duyệt trước khi cài)

Theo quy tắc không tự ý cài phụ thuộc mới và ưu tiên thư viện đã được kiểm chứng cho bảo mật, dưới đây là danh sách tối giản các gói đề xuất cho dự án:

| Gói Composer | Mục đích | Giai đoạn |
|---|---|---|
| `vlucas/phpdotenv` | Đọc biến môi trường từ `.env` an toàn | Phase 1 |
| `firebase/php-jwt` | Xác thực chữ ký RS256/JWKS cho Google OpenID Connect ID Token | Phase 1 |
| `monolog/monolog` | Ghi log có cấu trúc kèm Request ID và lọc thông tin nhạy cảm | Phase 1 |
| `ezyang/htmlpurifier` hoặc `league/commonmark` (chế độ `html_input => strip`) | Render Markdown an toàn chống XSS cho Ghi chú/Mô tả | Phase 6 |
| `rlanvin/php-rrule` | Xử lý quy tắc lặp lịch chuẩn RFC 5545 (RRULE) | Phase 4 |
| `phpmailer/phpmailer` hoặc `symfony/mailer` | Gửi email thông báo, lời mời qua SMTP/TLS | Phase 2 |
| `phpunit/phpunit` (dev) | Kiểm thử tự động Unit, Integration, Feature, Security | Phase 1 |

*(Lưu ý: Với chuyển đổi Âm lịch Việt Nam ở Phase 4, sẽ đánh giá thư viện PHP chuẩn hoặc thuật toán Hồ Ngọc Đức đã được kiểm chứng kỹ với bộ test đối chiếu lịch Việt Nam nhiều thập kỷ bao gồm tháng nhuận.)*
