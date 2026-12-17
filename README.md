# Nền tảng Quản lý Đời sống Cá nhân & Không gian Chia sẻ

Hệ thống web quản lý địa điểm, kế hoạch, sinh nhật, ngày kỷ niệm, lịch, công việc, ghi chú và kỷ niệm với mô hình **Personal Workspace** và **Shared Workspace** riêng tư theo mặc định.

## Công nghệ cốt lõi
- **Backend**: PHP 8.4+ MVC Modular Monolith, PDO Prepared Statements.
- **Database**: MySQL 8.0+ / MariaDB 10.6+ (`utf8mb4`), hỗ trợ SQLite in-memory cho kiểm thử tự động.
- **Xác thực**: Google OAuth 2.0 + OpenID Connect (Authorization Code + PKCE).
- **Frontend**: Server-Side Rendering (HTML5), CSS3 Design Tokens, Vanilla JavaScript ES Modules.

## Cài đặt nhanh
1. Sao chép `.env.example` thành `.env` và điền thông tin CSDL + Google OAuth.
2. Cài đặt thư viện: `composer install`
3. Chạy migration: `php bin/migrate.php up`
4. Chạy kiểm thử tự động: `vendor/bin/phpunit`

Xem tài liệu đầy đủ tại thư mục [docs/](docs/).
