# CHECKLIST BẢO MẬT (SECURITY CHECKLIST — OWASP ASVS L2)

- [x] **Xác thực**: Google OAuth 2.0 + OIDC Authorization Code + PKCE S256, `state`, `nonce`, RS256 JWKS (`firebase/php-jwt v7.3.1`), định danh theo `sub`.
- [x] **Session**: Server-side DB session, `HttpOnly`, `Secure`, `SameSite=Lax`, `regenerate()` sau đăng nhập, thu hồi phiên tức thời.
- [x] **Phân quyền (IDOR/BOLA)**: Deny by Default qua `AuthorizationService`, khóa ngoại tổng hợp `(resource_id, workspace_id)`, chống leo thang quyền Workspace & Admin.
- [x] **SQL Injection**: 100% PDO Prepared Statements (`ATTR_EMULATE_PREPARES => false`), allowlist cho `ORDER BY` và tên bảng động.
- [x] **XSS & CSP**: Auto-escape theo ngữ cảnh (`e`, `ea`, `eu`, `ej`), `SafeMarkdown`, `EmailTemplateService` allowlist + strip HTML nguy hiểm, CSP với `nonce` (không inline JS).
- [x] **CSRF**: Bảo vệ mọi request `POST`/`PATCH`/`PUT`/`DELETE` bao gồm `/logout`.
- [x] **Upload riêng tư**: Allowlist extension + MIME từ buffer + giới hạn 10MB/25MP + tái mã hóa GD xóa 100% EXIF/GPS + lưu `storage/private/` + phục vụ qua `/media/{id}` kiểm tra quyền tài nguyên cha.
- [x] **Email & Automation**: SMTP password mã hóa AES-256-GCM (`App\Support\Crypto`), chống SSRF cho SMTP Host, chống CRLF/Header Injection, Transactional Outbox, kiểm tra lại quyền trước khi gửi, chống automation recursion.
- [x] **Dependencies**: `composer audit` sạch 0 lỗ hổng (`firebase/php-jwt v7.3.1`, `phpmailer/phpmailer v7.5.0`, `monolog/monolog`, `vlucas/phpdotenv`).
- [x] **Routing**: `php bin/console routes:audit` xác nhận 100% URL tiếng Anh lowercase kebab-case, không trùng lặp.
