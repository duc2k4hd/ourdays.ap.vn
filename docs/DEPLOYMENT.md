# HƯỚNG DẪN TRIỂN KHAI VÀ VẬN HÀNH (DEPLOYMENT & OPERATIONS)

## 1. Yêu cầu Môi trường Production

- **PHP**: 8.3+ hoặc 8.4+ (PHP-FPM) cùng các extension: `pdo_mysql`, `mbstring`, `intl`, `openssl`, `curl`, `fileinfo`, `gd`, `bcmath`, `json`, `zip`, `opcache`.
- **Cơ sở dữ liệu**: MySQL 8.0+ hoặc MariaDB 10.6+ (bộ mã `utf8mb4_unicode_ci`).
- **Web Server**: Nginx (khuyến nghị) hoặc Apache 2.4+ với HTTPS (TLS 1.2/1.3).
- **Cache (Tùy chọn)**: Redis 7+ cùng extension `php-redis` (nếu không có, hệ thống tự động dùng `FileCache` tại `storage/cache/`).
- **Trình lập lịch**: Linux Cron cho `bin/scheduler.php` và `bin/worker.php`.

---

## 2. Cấu hình Nginx Tham khảo

Chỉ thư mục `public/` được phơi bày làm `root`. Mọi tệp cấu hình, mã nguồn, kho lưu trữ riêng tư nằm ngoài `public/` và bị chặn truy cập trực tiếp.

```nginx
server {
    listen 443 ssl http2;
    server_name ourdays.ap.vn;

    root /var/www/ourdays.ap.vn/public;
    index index.php;

    client_max_body_size 15M;
    server_tokens off;

    # Chặn tệp ẩn (.env, .git, .htaccess...)
    location ~ /\.(?!well-known).* {
        deny all;
        access_log off;
        log_not_found off;
    }

    # Static assets có fingerprinting: cache dài hạn
    location /assets/ {
        expires 30d;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }

    # Front controller
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }
}
```

---

## 3. Cấu hình Biến Môi trường (`.env`)

- Không commit `.env` vào Git. Tạo `.env` từ `.env.example` trên máy chủ với quyền `chmod 600 .env`.
- Các nhóm biến bắt buộc:
  - `APP_NAME`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://ourdays.ap.vn`, `APP_KEY` (khóa mã hóa ngẫu nhiên 32 bytes base64), `APP_TIMEZONE=Asia/Ho_Chi_Minh`.
  - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` (quyền tối thiểu), `DB_PASSWORD`.
  - `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`.
  - `CACHE_DRIVER=redis|file`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`.
  - `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`.
  - `TRUSTED_PROXIES` (chỉ liệt kê IP proxy/load balancer tin cậy).

---

## 4. Quyền Thư mục, Cron Job và Log Rotation

- **Quyền tệp**:
  - Mã nguồn: chỉ đọc với user `www-data` (`755` cho thư mục, `644` cho tệp).
  - Thư mục `storage/private`, `storage/cache`, `storage/logs`, `storage/temp`: thuộc `www-data` với quyền `750`.
- **Cron Job** (chạy dưới user `www-data`):
  ```cron
  * * * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/scheduler.php >> /var/www/ourdays.ap.vn/storage/logs/scheduler.log 2>&1
  * * * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/worker.php --max-time=50 >> /var/www/ourdays.ap.vn/storage/logs/worker.log 2>&1
  ```
- **Log Rotation**: Cấu hình `logrotate` xoay vòng `storage/logs/*.log` hằng ngày, nén gzip, giữ tối đa 30 ngày.

---

## 5. Chiến lược Backup, Restore và Rollback

- **Dữ liệu sao lưu**:
  1. Database dump (`mysqldump --single-transaction --routines --triggers`) hằng ngày.
  2. Thư mục `storage/private/` (đồng bộ tăng dần bằng `rsync` / object storage mã hóa).
- **Bảo mật Backup**: Mã hóa trước khi lưu ra ngoài máy chủ (off-site storage), không bao giờ đặt file backup trong `public/`, giữ chính sách lưu giữ 7 ngày gần nhất + 4 tuần + 6 tháng.
- **Kiểm thử Restore**: Diễn tập khôi phục trên môi trường staging định kỳ hàng tháng.
- **Migration & Rollback**:
  - Luôn backup CSDL trước khi chạy `php bin/migrate.php`.
  - Không chạy migration phá hủy dữ liệu (xóa cột/bảng) trực tiếp mà chưa qua bước chuyển tiếp và phê duyệt.
  - Endpoint Health Check: `GET /health` (chỉ trả trạng thái `ok` tối thiểu, không lộ thông tin cấu hình hay phiên bản phần mềm).

---

## 6. Checklist Trước khi Lên Production

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `display_errors=Off` trong `php.ini`.
- [ ] HTTPS hoạt động, HSTS đã kiểm chứng, Cookie có `Secure`, `HttpOnly`, `SameSite`.
- [ ] Tài khoản DB runtime không có quyền `DROP`/`ALTER`/`GRANT`.
- [ ] `composer audit` không có lỗ hổng nghiêm trọng chưa xử lý.
- [ ] Toàn bộ bộ test (đặc biệt `tests/Security/`) vượt qua 100%.
- [ ] Backup tự động đã chạy và kiểm thử restore thành công.
