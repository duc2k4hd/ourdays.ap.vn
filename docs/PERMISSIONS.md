# MA TRẬN PHÂN QUYỀN VÀ KIỂM SOÁT TRUY CẬP (PERMISSIONS MATRIX)

## 1. Mô hình Phân quyền Tổng thể

Hệ thống kết hợp **3 tầng kiểm soát truy cập độc lập**, tuân thủ nghiêm ngặt nguyên tắc **Mặc định từ chối (Deny by Default)** và **Đặc quyền tối thiểu (Least Privilege)**:

1. **Workspace RBAC**: Quyền dựa trên vai trò của thành viên trong một Workspace (`owner`, `manager`, `editor`, `contributor`, `viewer` hoặc vai trò tùy chỉnh).
2. **Resource-level Access Control**: Quyền cấp chi tiết trên từng tài nguyên cụ thể (qua bảng `resources` + `resource_permissions`), cho phép chia sẻ lẻ một tài nguyên từ Personal Workspace hoặc giới hạn quyền riêng tư (nhật ký riêng, ý tưởng quà tặng) ngay trong Shared Workspace.
3. **Admin RBAC (`/admin`)**: Tách biệt hoàn toàn khỏi quyền Workspace; người dùng không thể dùng quyền Admin để xem nội dung riêng tư nếu không có quyền đặc biệt, lý do truy cập, xác thực tăng cường (MFA) và audit log.

---

## 2. Ma trận Vai trò Mặc định trong Workspace

| Quyền (`permission.code`) | Owner (Lv 100) | Manager (Lv 80) | Editor (Lv 60) | Contributor (Lv 40) | Viewer (Lv 20) |
|---|:---:|:---:|:---:|:---:|:---:|
| `view` — Xem dữ liệu được cấp quyền | Có | Có | Có | Có | Có |
| `create` — Tạo dữ liệu mới | Có | Có | Có | Có | Không |
| `update` — Sửa dữ liệu | Có | Có | Có | Chỉ dữ liệu của mình | Không |
| `delete` — Xóa mềm vào thùng rác | Có | Có | Có | Không (hoặc tự hủy nháp) | Không |
| `restore` — Khôi phục từ thùng rác | Có | Có | Giới hạn | Không | Không |
| `force_delete` — Xóa vĩnh viễn | Có | Không | Không | Không | Không |
| `comment` — Bình luận | Có | Có | Có | Có | Tùy chỉnh |
| `share` — Chia sẻ tài nguyên | Có | Có | Không | Không | Không |
| `export` — Xuất dữ liệu workspace | Có | Có | Không | Không | Không |
| `manage_members` — Mời / xóa thành viên | Có | Giới hạn (< Lv 80) | Không | Không | Không |
| `manage_roles` — Phân quyền thành viên | Có | Giới hạn (< Lv 80) | Không | Không | Không |
| `manage_settings` — Cấu hình workspace | Có | Giới hạn | Không | Không | Không |
| `delete_workspace` — Xóa workspace | Có | Không | Không | Không | Không |
| `transfer_ownership` — Chuyển quyền sở hữu | Có | Không | Không | Không | Không |

### Quy tắc Chống Nâng quyền (Anti-Privilege Escalation)
- Mọi hành động cấp vai trò hoặc tùy chỉnh quyền phải kiểm tra: `actor.priority_level > target_role.priority_level` và tập quyền được cấp phải là **tập con** của tập quyền mà `actor` đang sở hữu.
- Không ai có thể tự sửa vai trò/quyền của chính mình.
- Trong Personal Workspace, không cho phép gán thành viên cấp Workspace; chỉ hỗ trợ chia sẻ cấp từng tài nguyên (`resource_permissions`).

---

## 3. Thứ tự Đánh giá Quyền cho Một Tài nguyên (`AuthorizationService::can`)

Khi người dùng `U` thực hiện hành động `A` trên tài nguyên `R` thuộc workspace `W`:

1. **Kiểm tra trạng thái tài khoản**: Nếu `U.status != 'active'` → **TỪ CHỐI**.
2. **Kiểm tra xóa mềm**: Nếu `R.deleted_at IS NOT NULL` và hành động `A` không phải `restore` / `force_delete` / `view_trash` → **TỪ CHỐI**.
3. **Kiểm tra chế độ ẩn đặc biệt** (ví dụ: `gift_ideas.hidden_from_user_id == U.id`) → **TỪ CHỐI** (trừ khi `U` chính là `R.owner_id`).
4. **Kiểm tra chủ sở hữu tài nguyên**: Nếu `R.owner_id == U.id` và `U` vẫn có quyền truy cập vào `W` (hoặc `W` là Personal Workspace của `U`) → **CHO PHÉP** (trừ các hành động bị giới hạn bởi chính sách xóa vĩnh viễn nếu thuộc workspace chung không còn quyền).
5. **Kiểm tra tầm nhìn tài nguyên (`R.visibility`)**:
   - Nếu `R.visibility == 'private'`: chỉ `R.owner_id` và người có bản ghi `resource_permissions` hợp lệ (`revoked_at IS NULL` và chưa hết hạn) mới được đánh giá. Thành viên khác trong workspace `W` **không** tự động có quyền.
   - Nếu `R.visibility == 'workspace'`: kiểm tra tư cách thành viên `workspace_members` đang `active` trong `W` và quyền tương ứng với `A` (lưu ý `contributor` chỉ được `update` khi `R.owner_id == U.id`).
6. **Kiểm tra quyền chia sẻ trực tiếp (`resource_permissions`)**: Nếu có bản ghi chia sẻ trực tiếp cho `U` với `R` còn hiệu lực và bao gồm hành động `A` → **CHO PHÉP**.
7. **Mặc định**: **TỪ CHỐI**.

### Kế thừa Quyền cho Dữ liệu Con
- Hình ảnh (`media_files`), bình luận (`comments`), lịch sử ghé thăm (`place_visits`), phiên bản ghi chú (`note_versions`), kết quả tìm kiếm, autocomplete, file tải xuống và thông báo đều phải xác minh quyền trên **tài nguyên cha (`resource_id`)**.
- Với **Bộ sưu tập (`collections`)**: quyền xem bộ sưu tập chỉ cho phép thấy danh sách các mục con mà người dùng cũng có quyền `view` trên từng mục con đó; bộ đếm số mục hiển thị đúng số mục người dùng có quyền xem.

---

## 4. Quy trình Mời và Thu hồi Quyền

### Mời người dùng
1. Kiểm tra người mời có quyền `manage_members` (với workspace) hoặc `share` (với tài nguyên).
2. Sinh token ngẫu nhiên tối thiểu 32 bytes (`random_bytes(32)`), chỉ lưu `SHA-256(token)` vào `workspace_invitations.token_hash`.
3. Thiết lập thời hạn (mặc định 7 ngày).
4. Khi người nhận mở link và đăng nhập Google:
   - Xác minh `email_verified = true` từ Google OIDC.
   - So khớp email đã xác minh với `invitee_email` (so sánh chuẩn hóa chữ thường) **hoặc** khớp `invitee_user_id` nếu mời người đã kết nối.
   - Chạy trong Transaction: đánh dấu lời mời `accepted` (chỉ dùng 1 lần, kiểm tra điều kiện `status = 'pending' AND expires_at > NOW()`), tạo `workspace_members` hoặc `resource_permissions`, ghi `audit_logs`.

### Thu hồi quyền ngay lập tức
- Khi xóa thành viên hoặc thu hồi `resource_permissions`:
  - Cập nhật `status = 'removed'` hoặc `revoked_at = NOW()`.
  - Tăng `users.permission_version` để vô hiệu hóa mọi cache quyền tức thời.
  - Hủy các `reminders` và `notification_jobs` đang chờ của người dùng đó liên quan tới tài nguyên bị thu hồi.

---

## 5. Ma trận Vai trò Quản trị (`/admin`)

| Vai trò Admin | Thống kê & Hệ thống | Quản lý User (Khóa/Session) | Metadata dữ liệu | Cấu hình hệ thống | Nhật ký & Bảo mật | Xem nội dung riêng tư |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| **Super Admin** | Đầy đủ | Đầy đủ | Đầy đủ | Đầy đủ (cần tái xác thực) | Đầy đủ | Chỉ qua quy trình cấp quyền tạm + lý do + MFA + Audit |
| **System Admin** | Đầy đủ | Xem/Thu hồi session | Xem | Cấu hình kỹ thuật | Xem | Không |
| **Support Admin** | Cơ bản | Hỗ trợ tài khoản | Metadata | Không | Không | Không |
| **Content Admin** | Cơ bản | Không | Danh mục, Khu vực hệ thống | Không | Không | Không |
| **Security Admin** | Bảo mật | Khóa tài khoản bất thường | Không | Rate limit, Security | Đầy đủ | Không |
| **Read-only Auditor** | Chỉ xem | Chỉ xem | Chỉ xem | Chỉ xem | Chỉ xem | Không |
