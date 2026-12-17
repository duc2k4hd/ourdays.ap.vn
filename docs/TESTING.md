# CHIẾN LƯỢC KIỂM THỬ VÀ TIÊU CHÍ NGHIỆM THU (TESTING & QA)

## 1. Các Tầng Kiểm thử Tự động (PHPUnit)

Mọi kiểm thử tự động chạy trên môi trường tách biệt (SQLite in-memory cho Unit/Integration nhanh và MySQL/MariaDB test database cho Feature/Migration/Index test).

1. **Unit Tests (`tests/Unit/`)**:
   - Logic lõi: `Router`, `Validator`, `Str` (chuẩn hóa tiếng Việt không dấu), `Money` (chia tiền không sai số làm tròn), `Date`/`LunarCalendar` (chuyển đổi âm lịch Việt Nam, tháng nhuận, sinh nhật 29/02), tính cột mốc kỷ niệm (`0-based` vs `1-based`), `RRULE` recurrence & exceptions.
2. **Integration Tests (`tests/Integration/`)**:
   - Tương tác PDO Repository, Transaction rollback khi lỗi, khóa ngoại tổng hợp `(resource_id, workspace_id)`, Optimistic Locking (`409 Conflict`), Queue idempotency key & exponential backoff.
3. **Feature Tests (`tests/Feature/`)**:
   - Luồng HTTP đầy đủ qua `Application`: đăng nhập OAuth mock, tạo/chuyển workspace, mời thành viên, CRUD địa điểm, lọc & phân trang, lịch sử ghé thăm, tạo kế hoạch & chi phí, tìm kiếm toàn cục, thùng rác & khôi phục.
4. **Security & Authorization Tests (`tests/Security/`) — BẮT BUỘC**:
   - Người chưa đăng nhập truy cập mọi route bảo vệ → `302 /login` hoặc `401`.
   - IDOR: Người dùng A không thể xem/sửa/xóa tài nguyên riêng tư của người dùng B.
   - RBAC: Viewer không thể tạo/sửa/xóa; Contributor không thể sửa tài nguyên của người khác; Editor không thể tự nâng quyền lên Manager/Owner.
   - Thu hồi quyền: Thành viên bị xóa hoặc bị thu hồi `resource_permissions` mất quyền truy cập **ngay lập tức** ở request tiếp theo.
   - Lời mời: Token hết hạn, token đã dùng, hoặc tài khoản có email không khớp đều bị từ chối.
   - File riêng tư: Không thể tải `/media/{id}` khi không có quyền trên tài nguyên cha.
   - Search / Autocomplete / Collection / Export / Bulk Update: Không bao giờ rò rỉ tài nguyên ngoài phạm vi quyền.
   - Resource con (ảnh, bình luận, lịch sử ghé thăm) không vượt quyền tài nguyên cha.
   - Admin: Admin thường không thể tự nâng thành Super Admin; truy cập `/admin` không đủ quyền bị chặn.
   - Session bị thu hồi không thể tiếp tục gọi API/Web.
   - CSRF token thiếu/sai bị từ chối `403`.
   - XSS payload trong tên địa điểm, ghi chú Markdown, bình luận được escape/strip an toàn.
   - Upload file PHP giả mạo ảnh, SVG chứa script, path traversal bị từ chối.
   - Cache & Notification: Không trả dữ liệu người khác và không gửi thông báo sau khi quyền bị thu hồi.

---

## 2. Kiểm thử Giao diện, Responsive & Accessibility

### Ma trận Kích thước Màn hình
Kiểm tra thực tế giao diện trên các độ rộng:
- **Mobile**: `320px`, `360px`, `375px`, `390px`, `414px`
- **Tablet**: `768px`, `1024px`
- **Desktop**: `1280px`, `1440px`, `1920px`, `2560px`

### Kiểm tra Trình duyệt & A11y
- Trình duyệt: Chrome, Firefox, Edge, Safari và trình duyệt di động.
- Accessibility (WCAG 2.2 AA): kiểm tra điều hướng bàn phím, Focus Trap modal, độ tương phản màu, ARIA attributes, screen reader cơ bản.

---

## 3. Kiểm thử Hiệu năng (Performance Benchmarks)

- Phân tích `EXPLAIN` cho mọi truy vấn lọc Địa điểm, Lịch, Tìm kiếm toàn cục và Dashboard để xác nhận dùng đúng chỉ mục (không full table scan khi có dữ liệu lớn).
- Đo kiểm Core Web Vitals thực tế ở phân vị 75 (P75):
  - **LCP** ≤ 2,5 giây
  - **INP** ≤ 200ms
  - **CLS** ≤ 0,1

---

## 4. Tiêu chí Nghiệm thu Chung

Một Phase chỉ được đánh dấu hoàn thành khi:
- Không có nút bấm vô tác dụng, không có đường dẫn chết, không có số liệu hardcode giả.
- Không có lỗi PHP Warning/Notice/Fatal hiển thị ra giao diện và không có lỗi JS Console chưa xử lý.
- Toàn bộ bài kiểm thử tự động của Phase đó đã chạy thực tế và báo cáo rõ số lượng pass/fail.
- Mọi tiêu chí chưa có điều kiện đo kiểm thực tế (ví dụ Safari iOS thật hoặc tải thực tế production) phải được ghi rõ là **chưa xác minh**.
