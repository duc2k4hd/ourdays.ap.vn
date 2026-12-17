# HỆ THỐNG EMAIL TRUNG TÂM & SMTP (EMAIL SYSTEM)

## 1. Kiến trúc
- Toàn bộ module gửi email thông qua dịch vụ trung tâm (`EmailQueueService` → `EmailTemplateService` → `EmailProviderInterface`).
- Nhà cung cấp SMTP mặc định (`SmtpEmailProvider`) dùng thư viện **PHPMailer** (`phpmailer/phpmailer` v7.5.0) qua Composer, không dùng PHP `mail()`.
- Email nhận thông báo quản trị mặc định ban đầu (`nguyenminhduc552004@gmail.com`) lưu trong bảng `email_settings`, có thể đổi trực tiếp tại `/admin/settings/email` và tuyệt đối không hardcode trong business logic.

## 2. Bảo mật Email
- **Mã hóa bí mật**: `smtp_password_enc` mã hóa bằng `App\Support\Crypto` (AES-256-GCM với `APP_KEY` độc lập CSDL); không bao giờ trả plaintext ra giao diện, log hay API.
- **Chống SSRF**: `SmtpEmailProvider::assertSafeSmtpHost()` chặn `localhost`, `127.0.0.1`, `::1`, `169.254.169.254` và dải IP nội bộ.
- **Chống CRLF / Header Injection**: lọc ký tự `\r`, `\n` trên mọi trường địa chỉ & tiêu đề.
- **Chống Template Injection & XSS**: `EmailTemplateService` chỉ nội suy biến trong `allowed_variables_json`, thoát mã HTML/URL, loại bỏ `<script>`/`<iframe>`/`javascript:`, không dùng `eval()`.
- **Kiểm tra lại quyền trước khi gửi**: ngay trước khi gọi SMTP, worker kiểm tra lại tài khoản `active`, `AuthorizationService::canResource()`, `email_suppressions`, và `email_preferences`.
- **Trạng thái rõ ràng**: chỉ đánh dấu `accepted` khi SMTP chấp nhận (không đánh dấu `delivered` khi chưa có xác nhận phát thành công).
- **Gợi ý DNS Production**: cấu hình SPF, DKIM và DMARC cho tên miền gửi email (`ourdays.ap.vn`).
