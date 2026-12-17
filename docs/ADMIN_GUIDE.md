# HƯỚNG DẪN QUẢN TRỊ VIÊN & CẤU HÌNH SMTP (ADMIN & SMTP GUIDE)

## 1. Cấp quyền Super Admin đầu tiên
Chạy duy nhất qua CLI trên máy chủ (sau khi tài khoản đã đăng nhập Google ít nhất 1 lần):
```bash
php bin/promote-admin.php nguyenminhduc552004@gmail.com super_admin
```

## 2. Cấu hình SMTP tại `/admin/settings/email`
1. Nhập **SMTP Host** (ví dụ `smtp.gmail.com`), **Port** (`587` TLS hoặc `465` SSL), **Username**, **App Password** (được mã hóa AES-256-GCM ngay khi lưu).
2. Kiểm tra **Email nhận thông báo mặc định** (mặc định ban đầu: `nguyenminhduc552004@gmail.com`) và **Email cảnh báo hệ thống**.
3. Bấm **Kiểm tra kết nối SMTP** và **Send Test Email** để xác nhận.
4. Bật **Kích hoạt hệ thống gửi email tự động** và lưu cấu hình.

## 3. Cấu hình Cron Production
```cron
* * * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/console scheduler:run >> /var/www/ourdays.ap.vn/storage/logs/cron.log 2>&1
* * * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/console email:work >> /var/www/ourdays.ap.vn/storage/logs/email.log 2>&1
* * * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/console notifications:process >> /var/www/ourdays.ap.vn/storage/logs/notif.log 2>&1
0 0 * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/console digests:generate >> /var/www/ourdays.ap.vn/storage/logs/digest.log 2>&1
*/10 * * * * /usr/bin/php /var/www/ourdays.ap.vn/bin/console queue:recover >> /var/www/ourdays.ap.vn/storage/logs/recover.log 2>&1
```
