# MÔ HÌNH HÓA MỐI ĐE DỌA (THREAT MODEL — STRIDE)

Tài liệu này phân tích các mối đe dọa bảo mật chính đối với hệ thống quản lý đời sống cá nhân và không gian chia sẻ, giúp định hướng thiết kế mã nguồn và xây dựng bộ kiểm thử bảo mật tự động (`tests/Security/`).

---

## 1. Tài sản Cần Bảo vệ (Critical Assets)

1. **Dữ liệu riêng tư cá nhân**: Nhật ký, kỷ niệm, ảnh cá nhân, danh bạ, địa chỉ nhà/nơi làm việc (khu vực cá nhân), sinh nhật, ý tưởng quà tặng bí mật.
2. **Biên giới phân quyền (Workspace & Resource Isolation)**: Ranh giới giữa các không gian làm việc và từng tài nguyên được chia sẻ chọn lọc.
3. **Danh tính & Phiên đăng nhập**: Session ID, tài khoản Google OIDC liên kết, phiên quản trị `/admin`.
4. **Tính toàn vẹn dữ liệu tài chính/kế hoạch**: Chi phí chung, tỷ lệ chia tiền, lịch trình chung.
5. **Bí mật hệ thống**: Google Client Secret, App Encryption Key, thông tin kết nối CSDL, khóa SMTP.

---

## 2. Phân tích Mối đe dọa theo STRIDE

| Mã | Nhóm STRIDE | Kịch bản Tấn công Cụ thể | Mức độ | Biện pháp Giảm thiểu trong Thiết kế |
|---|---|---|---|---|
| **TM-01** | Spoofing | Giả mạo tài khoản qua Google OAuth (CSRF callback, thay đổi `email`, phát lại ID Token) | Cao | Bắt buộc `state`, `nonce`, PKCE `S256`; xác thực chữ ký RS256 JWKS; định danh theo `sub`; kiểm tra `email_verified = true`. |
| **TM-02** | Spoofing | Chiếm đoạt lời mời chia sẻ workspace/tài nguyên của người khác bằng cách gửi email giả từ frontend | Cao | Token lời mời ngẫu nhiên lưu hash, dùng 1 lần, có hạn; chỉ xác nhận khi email đã xác minh từ Google OIDC của session hiện tại khớp `invitee_email`. |
| **TM-03** | Elevation of Privilege | Thành viên Editor/Contributor sửa request body để tự nâng lên Manager/Owner hoặc gán `is_admin=1` | Nghiêm trọng | Chặn Mass Assignment bằng DTO; kiểm tra `actor.priority_level > target.priority_level`; quyền Admin lưu ở bảng tách biệt hoàn toàn. |
| **TM-04** | Information Disclosure | **IDOR/BOLA**: Người dùng A đoán/lấy `id` hoặc `public_id` địa điểm, ghi chú, ảnh riêng tư của người dùng B | Nghiêm trọng | Mọi truy vấn và endpoint đều đi qua `AuthorizationService` phía máy chủ; khóa ngoại tổng hợp `(resource_id, workspace_id)`; kiểm thử tự động IDOR cho từng module. |
| **TM-05** | Information Disclosure | Rò rỉ tài nguyên riêng tư qua **Global Search**, Autocomplete, Bộ sưu tập chung, Lịch chung hoặc Kế hoạch có nhúng địa điểm | Cao | Truy vấn tìm kiếm/lịch luôn lọc theo phạm vi quyền thực tế; địa điểm đưa vào lịch trình dùng snapshot giới hạn (không kéo theo ghi chú riêng tư); bộ sưu tập chỉ đếm & hiển thị mục người dùng có quyền xem. |
| **TM-06** | Information Disclosure | Truy cập trực tiếp file ảnh riêng tư qua URL tĩnh hoặc tải lại ảnh sau khi đã bị thu hồi quyền | Cao | Lưu file tại `storage/private/` ngoài `public/`; tải qua controller kiểm tra quyền tài nguyên cha từng request; không dùng URL công khai cố định. |
| **TM-07** | Information Disclosure | Lộ vị trí nhà riêng/sinh hoạt thông qua EXIF GPS trong ảnh kỷ niệm tải lên | Trung bình | Tái mã hóa ảnh bằng GD khi upload để loại bỏ 100% metadata EXIF/GPS. |
| **TM-08** | Information Disclosure | Lộ dữ liệu người dùng trước trên máy tính dùng chung qua trình duyệt / Service Worker / Shared Cache | Cao | Không cache trang cá nhân và API xác thực trong Service Worker; xóa cache liên quan khi logout; cache server phân vùng theo `user_id` + `permission_version`. |
| **TM-09** | Tampering | Ghi đè mất dữ liệu khi 2 thành viên cùng sửa một Ghi chú hoặc Kế hoạch trong Workspace chung | Trung bình | Áp dụng Optimistic Locking (`version` column) và lưu `note_versions`; trả HTTP `409 Conflict` để người dùng đối chiếu thay vì ghi đè âm thầm. |
| **TM-10** | Tampering | Stored XSS qua tên địa điểm, ghi chú Markdown, bình luận, tên file hoặc file ICS import | Cao | Escape output theo ngữ cảnh; strip HTML thô trong Markdown; kiểm tra scheme URL; bật CSP có nonce; sanitize dữ liệu import ICS. |
| **TM-11** | Tampering | Upload webshell PHP hoặc ảnh độc hại (polyglot / decompression bomb) | Nghiêm trọng | Allowlist extension + kiểm tra MIME thực tế + giới hạn pixel + đổi tên ngẫu nhiên + tái mã hóa ảnh + lưu ngoài `public/` + tắt PHP execution trong thư mục upload. |
| **TM-12** | Denial of Service | Spam tạo lời mời, spam tìm kiếm nặng, hoặc cron job thông báo chạy chồng lấn gây gửi lặp vô hạn | Trung bình | Rate limiting theo tài khoản/endpoint; khóa chống chạy đồng thời cho Cron; `idempotency_key` duy nhất cho từng job nhắc nhở; exponential backoff + giới hạn retry. |
| **TM-13** | Repudiation | Admin lạm dụng quyền xem dữ liệu riêng tư hoặc sửa cấu hình mà không để lại dấu vết | Cao | Tách vai trò Admin; bắt buộc MFA + lý do truy cập cho thao tác đặc biệt; ghi `audit_logs` không cho phép sửa/xóa từ giao diện ứng dụng. |

---

## 3. Liên kết Kiểm chứng

Mỗi mối đe dọa từ `TM-01` đến `TM-13` phải được ánh xạ trực tiếp thành ít nhất một test case trong `tests/Security/` ở các phase tương ứng (chi tiết trong `docs/TESTING.md`).
