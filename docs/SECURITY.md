# KIẾN TRÚC BẢO MẬT (SECURITY ARCHITECTURE)

- **Tiêu chuẩn mục tiêu**: OWASP ASVS Level 2 (bổ sung kiểm soát nghiêm ngặt hơn cho `/admin` và dữ liệu cá nhân nhạy cảm).
- **Tuyên bố trung thực**: Không có hệ thống nào an toàn tuyệt đối; mọi kiểm soát bảo mật trong tài liệu này đều phải được kiểm chứng bằng bộ kiểm thử tự động trong `tests/Security/` và rà soát thực tế trước khi triển khai production.

---

## 1. Xác thực Google OAuth 2.0 & OpenID Connect

- **Luồng**: Authorization Code Flow phía máy chủ kết hợp **PKCE (`S256`)**, `state` (chống CSRF OAuth) và `nonce` (chống replay ID Token).
- **Scopes tối thiểu**: Chỉ yêu cầu `openid email profile`. Không yêu cầu quyền Gmail, Drive, Photos hay Contacts.
- **Xác thực ID Token**:
  - Xác minh chữ ký RS256 bằng khóa công khai JWKS mới nhất của Google thông qua thư viện chuẩn (`firebase/php-jwt`).
  - Xác minh `iss` (`https://accounts.google.com` hoặc `accounts.google.com`), `aud` (trùng `GOOGLE_CLIENT_ID`), `exp`, `iat`, `nonce` (trùng giá trị lưu trong session).
  - Kiểm tra `sub` tồn tại và không rỗng; dùng `(provider = 'google', provider_subject = sub)` làm khóa định danh bất biến.
  - Không tự động gộp tài khoản theo email nếu `email_verified !== true`.
- **Quản lý Token**: Không lưu Google Access Token / Refresh Token sau khi đăng nhập xong vì ứng dụng không gọi Google API hậu kỳ.

---

## 2. Bảo mật Phiên đăng nhập (Session Security)

- Lưu phiên phía máy chủ (bảng `user_sessions` hoặc Redis), trình duyệt chỉ giữ Session ID có entropy cao (tối thiểu 128-bit).
- Cờ Cookie bắt buộc: `HttpOnly = true`, `Secure = true` (trên HTTPS), `SameSite = Lax` (phù hợp redirect OAuth callback), prefix `__Host-` khi triển khai HTTPS.
- `session_regenerate_id(true)` ngay sau đăng nhập, sau xác thực lại MFA, và sau khi thay đổi quyền.
- Thời hạn phiên:
  - Người dùng thường: Inactivity timeout 24 giờ, Absolute timeout 30 ngày (có thể cấu hình).
  - Quản trị viên (`/admin`): Inactivity timeout 30 phút, Absolute timeout 8 giờ.
- Thu hồi phiên thực sự phía máy chủ khi logout, khi người dùng thu hồi thiết bị khác, hoặc khi tài khoản bị khóa.

---

## 3. Chống các Nhóm Lỗ hổng Trọng yếu

### 3.1. Broken Access Control & IDOR/BOLA
- Lấy `actor_id` duy nhất từ session đã xác thực phía máy chủ; bỏ qua hoàn toàn `user_id`, `owner_id`, `role`, `is_admin` từ client.
- Mọi thao tác đọc/ghi/xóa/tìm kiếm/xuất dữ liệu/tải file/xử lý hàng loạt (bulk actions) đều đi qua `AuthorizationService`.
- Khi người dùng truy cập tài nguyên không có quyền, trả về `403` hoặc `404` nhất quán để tránh rò rỉ thông tin tồn tại của tài nguyên riêng tư.

### 3.2. SQL Injection
- 100% truy vấn dùng PDO Prepared Statements với `ATTR_EMULATE_PREPARES => false`.
- Danh sách cột sắp xếp (`ORDER BY`), hướng sắp xếp (`ASC`/`DESC`) và tên trường lọc động đều kiểm tra qua **Allowlist cố định**.
- Tài khoản CSDL của ứng dụng chỉ có quyền `SELECT, INSERT, UPDATE, DELETE` (tách riêng tài khoản chạy migration trên production).

### 3.3. Cross-Site Scripting (XSS)
- Mọi dữ liệu đầu ra trên template đều được escape theo ngữ cảnh (`e()`, `ea()`, `eu()`, `ej()`).
- Ghi chú Markdown được render ở chế độ loại bỏ HTML thô (`strip`) và lọc URL scheme (chỉ cho phép `http:`, `https:`, `mailto:`).
- Frontend JS tuyệt đối không dùng `innerHTML` với dữ liệu chưa làm sạch, không dùng `eval()`, `new Function()`.
- Bật **Content-Security-Policy (CSP)** với `nonce` cho script nội bộ, `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`.

### 3.4. Cross-Site Request Forgery (CSRF)
- Mọi request thay đổi trạng thái (`POST`, `PATCH`, `PUT`, `DELETE`, bao gồm `/logout`) phải mang CSRF token hợp lệ (form field `_csrf` hoặc header `X-CSRF-Token`), so sánh bằng `hash_equals()`.
- Kiểm tra thêm `Origin` / `Referer` cho các thao tác nhạy cảm.

### 3.5. Bảo mật Upload Tệp (File Upload Security)
- Allowlist chặt chẽ phần mở rộng (`jpg`, `jpeg`, `png`, `webp`) và xác minh MIME thực tế bằng `finfo_file()` + `getimagesize()`.
- Chặn tuyệt đối tệp thực thi (`.php`, `.phtml`, `.phar`...), `.svg` chưa xử lý, và đường dẫn chứa `../` (path traversal).
- Giới hạn dung lượng tối đa (mặc định 10MB/ảnh) và giới hạn tổng số pixel (ví dụ tối đa 25MP) chống tấn công decompression bomb.
- Đổi tên tệp thành ULID ngẫu nhiên, lưu tại `storage/private/` ngoài thư mục `public/`.
- Tái mã hóa ảnh bằng GD để loại bỏ toàn bộ EXIF (bao gồm tọa độ GPS) và mã nhúng trong metadata.
- Phục vụ file qua controller có xác thực + kiểm tra quyền tài nguyên cha.

### 3.6. Chống SSRF cho URL Bên ngoài
- Không tự động fetch URL người dùng nhập (link Google Maps, website địa điểm, link sản phẩm quà tặng) trừ khi tính năng yêu cầu tường minh.
- Chỉ chấp nhận scheme `https://` hoặc `http://`; nếu có nhu cầu fetch ở tương lai, phải phân giải DNS trước, chặn mọi dải IP nội bộ (`10.0.0.0/8`, `127.0.0.0/8`, `169.254.0.0/16`, `172.16.0.0/12`, `192.168.0.0/16`, `::1`, `fc00::/7`), giới hạn redirect, timeout ngắn và kích thước response tối đa.

### 3.7. Mass Assignment
- Mọi đầu vào đều đi qua Request Validator / DTO chỉ trích xuất đúng các trường cho phép cập nhật.

### 3.8. Rate Limiting
- Giới hạn tốc độ nguyên tử (Redis `INCR/EXPIRE` hoặc File/DB lock fallback) theo kết hợp `user_id` / `endpoint` / `IP` để chống brute-force, spam lời mời và khai thác tìm kiếm mà không khóa oan người dùng dùng chung NAT/Wi-Fi.
- Trả mã `429 Too Many Requests` kèm header `Retry-After`.

### 3.9. HTTP Security Headers
- `Content-Security-Policy`
- `X-Content-Type-Options: nosniff`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: camera=(), microphone=(), geolocation=(self)`
- `Strict-Transport-Security: max-age=31536000; includeSubDomains` (chỉ bật sau khi HTTPS ổn định)
- `Cache-Control: no-store` cho dữ liệu nhạy cảm và `/admin`.

---

## 4. Quản lý Bí mật, Xử lý Lỗi và Nhật ký Kiểm toán

- **Secrets**: Lưu ngoài Git (`.env`), `.env.example` chỉ chứa giá trị mẫu trống. Không hiển thị secret trong Admin Panel hay log.
- **Error Handling**: Production đặt `APP_DEBUG=false`, `display_errors=Off`. Trả trang lỗi thân thiện kèm `request_id` để kỹ thuật viên tra cứu trong `storage/logs/`.
- **Audit Logs**: Ghi nhận đăng nhập, thay đổi quyền, mời/thu hồi thành viên, xóa/khôi phục, xuất dữ liệu, thao tác admin và sự kiện bảo mật. Tuyệt đối không ghi mật khẩu, session ID, OAuth code hay toàn bộ request body chứa dữ liệu riêng tư.
