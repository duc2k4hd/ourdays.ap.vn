# TÀI LIỆU YÊU CẦU SẢN PHẨM (PRODUCT REQUIREMENTS DOCUMENT)

- **Dự án**: Nền tảng Quản lý Đời sống Cá nhân và Không gian Chia sẻ (`APP_NAME` cấu hình động)
- **Tên miền triển khai**: Cấu hình qua biến môi trường (`APP_URL`, ví dụ: `ourdays.ap.vn`)
- **Ngôn ngữ mặc định**: Tiếng Việt (`vi`), kiến trúc hỗ trợ đa ngôn ngữ (i18n)
- **Múi giờ mặc định**: `Asia/Ho_Chi_Minh` (lưu trữ thời điểm dạng UTC, sự kiện ngày dùng kiểu `DATE`)
- **Trạng thái**: Phase 0 — Hoàn tất phân tích nghiệp vụ

---

## 1. Tầm nhìn và Nguyên tắc Cốt lõi

Hệ thống là nền tảng quản lý đời sống cá nhân và không gian chia sẻ riêng tư dành cho cá nhân, cặp đôi, gia đình và nhóm bạn thân.

### Nguyên tắc bắt buộc
1. **Riêng tư mặc định (Private by Default)**: Hệ thống **không** phải mạng xã hội công khai. Mọi tài nguyên mới tạo mặc định chỉ hiển thị với chủ sở hữu hoặc thành viên được cấp quyền tường minh trong không gian làm việc (Workspace).
2. **Chia sẻ có kiểm soát**: Hỗ trợ vừa chia sẻ cấp không gian làm việc (Workspace), vừa chia sẻ chi tiết từng tài nguyên đơn lẻ (Resource-level Sharing) mà không làm lộ các tài nguyên khác.
3. **Thực dụng và tốc độ cao**: Giao diện sạch, phẳng, tối ưu thao tác nhanh trên cả máy tính và điện thoại; hiệu năng cốt lõi đến từ truy vấn CSDL tối ưu và mã nguồn gọn gàng.
4. **Bảo mật từ thiết kế (Security by Design)**: Xác thực bằng Google OAuth 2.0 + OpenID Connect, phân quyền phía máy chủ theo nguyên tắc mặc định từ chối (Deny by Default).

---

## 2. Phân tích Các Module Nghiệp vụ

### 2.1. Xác thực và Tài khoản (Auth & User)
- Đăng nhập duy nhất qua Google OAuth 2.0 + OpenID Connect (`openid`, `email`, `profile`), sử dụng Authorization Code Flow + PKCE.
- Định danh bất biến bằng Google `sub` (không dùng email làm khóa định danh).
- Phân tách dữ liệu đồng bộ từ Google và dữ liệu tùy chỉnh bởi người dùng (tên hiển thị, ảnh đại diện riêng) để không ghi đè khi đăng nhập lại.
- Quản lý phiên đăng nhập đa thiết bị, thu hồi phiên, xuất dữ liệu cá nhân, yêu cầu xóa tài khoản (kèm chính sách xử lý không gian chung khi chủ sở hữu rời/xóa tài khoản).

### 2.2. Không gian làm việc (Workspace) và Chia sẻ
- **Không gian cá nhân (Personal Workspace)**: Tạo tự động trong transaction khi người dùng đăng nhập lần đầu; chỉ chủ sở hữu có quyền truy cập trừ khi chia sẻ riêng từng tài nguyên.
- **Không gian chung (Shared Workspace)**: Cho phép tạo nhiều không gian (gia đình, bạn thân, du lịch, cặp đôi...), có tên, mô tả, biểu tượng, màu nhận diện, thành viên, vai trò và nhật ký hoạt động.
- **Chuyển đổi nhanh**: Workspace Switcher trên thanh bên và chế độ xem tổng hợp mọi không gian được cấp quyền.
- **Chia sẻ cấp tài nguyên**: Chia sẻ riêng một địa điểm, bộ sưu tập, lịch trình, sinh nhật, sự kiện, ghi chú, album, công việc, kỷ niệm hoặc danh sách mong muốn với quyền chi tiết (chỉ xem, chỉnh sửa, xóa, tùy chỉnh).
- **Lời mời (Invitations)**: Mời qua email hoặc người đã kết nối; token ngẫu nhiên một lần lưu dạng hash, có thời hạn; chỉ tài khoản đúng email đã xác minh mới được chấp nhận.

### 2.3. Quản lý Địa điểm (Places — Module Trọng tâm)
- Lưu trữ đầy đủ thông tin địa điểm (chỉ bắt buộc tên khi tạo mới, các trường khác bổ sung sau): danh mục cây đa cấp (hệ thống + tùy chỉnh theo workspace), khu vực địa lý phân cấp (tách đơn vị hành chính chính thức có phiên bản và khu vực quen dùng/cá nhân), tọa độ, link Google Maps, giờ mở cửa, khoảng giá, chi phí dự kiến, album ảnh, tags, đánh giá cá nhân.
- **Tách biệt trạng thái**: Trạng thái ghé thăm (`want_to_go`, `planned`, `visited`, `want_to_revisit`, `undecided`), trạng thái hoạt động (`open`, `temporarily_closed`, `permanently_closed`, `archived`) và cờ yêu thích (`is_favorite`) độc lập nhau.
- **Bộ lọc mạnh mẽ & lưu bộ lọc**: Kết hợp nhiều tiêu chí, đồng bộ URL query (không chứa bí mật), lưu bộ lọc yêu thích.
- **Đa chế độ hiển thị**: List View (mặc định), Compact List, Table View, Gallery View, Map View (qua `MapProviderInterface`), Grouped View (theo khu vực, danh mục, trạng thái).
- **Lịch sử ghé thăm (Visits)**: Ghi nhận nhiều lần ghé, người đi cùng, chi phí, đánh giá, ảnh; tự động cập nhật số lần ghé và ngày ghé gần nhất.
- **Phát hiện trùng lặp**: Cảnh báo khả năng trùng theo tên, địa chỉ, tọa độ hoặc mã địa điểm; không tự động gộp nếu người dùng chưa xác nhận.

### 2.4. Danh bạ và Mối quan hệ (Contacts)
- Danh bạ cá nhân riêng tư (không tự động đồng bộ danh bạ Google, không tự động liên kết tài khoản theo email/tên).
- Lưu họ tên, tên thường gọi, nhóm quan hệ (gia đình, bạn bè, người yêu, đồng nghiệp, tùy chỉnh), ngày/năm sinh, sở thích, ý tưởng quà tặng, các dịp quan trọng, lịch sử hoạt động chung.
- Cho phép liên kết với tài khoản hệ thống chỉ khi người đó đồng ý.

### 2.5. Sinh nhật (Birthdays)
- Hỗ trợ cả **Dương lịch** và **Âm lịch Việt Nam** (sử dụng thư viện chuyển đổi chuẩn có xử lý tháng nhuận).
- Cho phép chỉ nhập ngày/tháng nếu không biết năm sinh (không hiển thị tuổi giả).
- Chính sách xử lý ngày 29/02 trong năm không nhuận (cấu hình hiển thị vào 28/02 hoặc 01/03).
- Sự kiện cả ngày lưu bằng kiểu `DATE`, không bị lệch ngày do chuyển đổi múi giờ.
- Hỗ trợ nhiều mốc nhắc nhở (30, 14, 7, 3, 1 ngày trước, đúng ngày, tùy chỉnh), chống gửi trùng lặp, tự hủy/cập nhật khi sửa hoặc xóa.

### 2.6. Ngày kỷ niệm và Ngày quan trọng (Anniversaries)
- Lưu các cột mốc cá nhân và chung (quen nhau, ngày cưới, tốt nghiệp, công việc...).
- Hỗ trợ đếm số ngày đã qua, số ngày còn lại, hiển thị năm-tháng-ngày, tự động tính các cột mốc (30, 100, 365, 500, 1.000 ngày và mốc tùy chỉnh).
- Cho phép cấu hình ngày bắt đầu là ngày thứ 0 hoặc ngày thứ 1.
- Tính toán thuần theo quy tắc lịch và múi giờ (không chia mili giây cho 86.400.000).

### 2.7. Lịch Cá nhân và Lịch Chung (Calendar)
- Tổng hợp sự kiện từ nhiều nguồn (sinh nhật, kỷ niệm, kế hoạch, công việc, hạn chót, sự kiện tùy chỉnh) mà người dùng có quyền xem.
- Chế độ xem: Tháng, Tuần, Ngày, Agenda, Sắp tới.
- Hỗ trợ sự kiện cả ngày, nhiều ngày, lặp lại theo quy tắc chuẩn (RRULE) + ngoại lệ (exceptions) mà **không** nhân bản vô hạn bản ghi trong CSDL; cho phép sửa chỉ lần này, lần này và về sau, hoặc toàn chuỗi.
- Xuất ICS và nhập ICS có kiểm tra an toàn.

### 2.8. Kế hoạch Đi chơi và Du lịch (Plans & Itineraries)
- Quản lý toàn bộ vòng đời kế hoạch (`idea`, `planning`, `pending_confirmation`, `confirmed`, `in_progress`, `completed`, `postponed`, `cancelled`).
- Lịch trình chi tiết theo từng ngày và khung giờ (itinerary), hỗ trợ kéo thả trên máy tính và nút lên/xuống trên điện thoại.
- Tái sử dụng địa điểm đã lưu bằng tham chiếu có kiểm soát hoặc bản chụp giới hạn (snapshot) để **không** làm lộ thông tin riêng tư của địa điểm gốc.
- Người tham gia (trạng thái phản hồi) và bình chọn (Polls) cho ngày đi, địa điểm, hoạt động.
- Checklist phân công thành viên.

### 2.9. Chi phí và Ngân sách Chung (Expenses)
- Ghi chép chi phí phát sinh trong kế hoạch (chỉ ghi chép, không tự động giao dịch tài chính).
- Lưu tiền tệ bằng kiểu `DECIMAL(15,2)` hoặc đơn vị nhỏ nhất dạng số nguyên (tuyệt đối không dùng `FLOAT`/`DOUBLE`).
- Hỗ trợ chia đều, theo số tiền, theo tỷ lệ, theo số phần, loại trừ thành viên; thuật toán phân bổ phần dư làm tròn đảm bảo tổng các phần chia luôn bằng chính xác tổng khoản chi.
- Theo dõi hoàn trả (settlements) và đối chiếu ngân sách dự kiến với thực tế.

### 2.10. Kỷ niệm, Nhật ký, Album (Memories & Albums)
- Lưu giữ khoảnh khắc theo dòng thời gian (Timeline), theo năm/tháng/người/địa điểm, Gallery và tính năng "Ngày này năm xưa" (On This Day).
- Xóa dữ liệu vị trí GPS trong EXIF của ảnh khi tải lên.
- Nhật ký riêng tư tuyệt đối không xuất hiện trong thông báo hay dòng hoạt động của workspace chung.

### 2.11. Bucket List / Wishlist và Quà tặng (Gifts)
- Quản lý mục tiêu/mong muốn với tiến độ, mức ưu tiên, chi phí dự kiến; hỗ trợ chuyển đổi trực tiếp thành kế hoạch thực tế.
- Module Quà tặng có cơ chế ẩn khỏi người nhận trong không gian chung (quyền riêng tư độc lập).

### 2.12. Công việc (Tasks), Ghi chú (Notes), Bộ sưu tập (Collections)
- **Công việc**: Todo cá nhân/nhóm, lặp lại, công việc con, checklist, Kanban, hoàn thành trực tiếp trên danh sách.
- **Ghi chú**: Markdown an toàn (chặn HTML/JS nguy hiểm), tự động lưu nháp, lịch sử phiên bản, xử lý xung đột sửa đồng thời bằng Optimistic Locking (cột `version`).
- **Bộ sưu tập**: Gom nhóm đa tài nguyên không sao chép dữ liệu; quyền truy cập bộ sưu tập không vượt qua quyền từng tài nguyên bên trong.

### 2.13. Thông báo, Tìm kiếm Toàn cục, Thùng rác và Quản trị
- **Thông báo**: In-app, Email, Web Push (chỉ hỏi khi người dùng chủ động bật); hàng đợi Job có idempotency key, exponential backoff, khóa chống chạy song song, kiểm tra lại quyền trước khi gửi và khi mở.
- **Tìm kiếm & Command Palette (`Ctrl+K` / `Cmd+K`)**: Hỗ trợ tiếng Việt có dấu và không dấu; mọi kết quả và gợi ý tuân thủ nghiêm ngặt phạm vi quyền truy cập.
- **Thùng rác (Soft Delete)**: Khôi phục, xóa vĩnh viễn (quyền độc lập với quyền xóa thường), tự động dọn dẹp theo chính sách lưu giữ, hỗ trợ Undo nhanh.
- **Bảng điều khiển (Dashboard)**: Tiện ích thực tế (sự kiện hôm nay, sinh nhật sắp tới, kế hoạch gần nhất, việc cần làm, On This Day, lời mời), tùy chỉnh ẩn/hiện và sắp xếp, không dùng card thống kê vô nghĩa.
- **Admin Panel (`/admin`)**: Khu vực tách biệt hoàn toàn với hệ thống phân quyền riêng (Super Admin, System Admin, Support Admin, Content Admin, Security Admin, Read-only Auditor), yêu cầu xác thực tăng cường (MFA/WebAuthn), ghi nhật ký kiểm toán bắt buộc cho mọi truy cập đặc biệt.

---

## 3. Sơ đồ Trang (Sitemap)

### Khu vực Công khai (Public)
- `/` — Trang giới thiệu ngắn gọn / Điều hướng về `/dashboard` nếu đã đăng nhập
- `/login` — Trang đăng nhập Google
- `/auth/google` — Khởi tạo Google OAuth 2.0 + PKCE
- `/auth/google/callback` — Xử lý callback OAuth & xác thực ID Token
- `/privacy` — Chính sách quyền riêng tư
- `/terms` — Điều khoản sử dụng

### Khu vực Người dùng Đã xác thực (Authenticated App Shell)
- `/dashboard` — Bảng điều khiển tổng quan
- `/places`, `/places/create`, `/places/{id}`, `/places/{id}/edit`, `/places/map` — Quản lý địa điểm & bản đồ
- `/collections`, `/collections/{id}` — Bộ sưu tập
- `/contacts`, `/contacts/{id}` — Danh bạ & mối quan hệ
- `/birthdays` — Sinh nhật (Dương lịch & Âm lịch)
- `/anniversaries` — Ngày kỷ niệm & đếm ngày
- `/calendar` — Lịch trung tâm
- `/plans`, `/plans/{id}` — Kế hoạch đi chơi & lịch trình
- `/expenses` — Chi phí & ngân sách chung
- `/tasks` — Công việc & checklist
- `/memories`, `/albums` — Kỷ niệm, nhật ký & album ảnh
- `/notes` — Ghi chú
- `/wishlists` — Danh sách mong muốn & mục tiêu
- `/gifts` — Ý tưởng quà tặng
- `/workspaces`, `/workspaces/{id}/members`, `/workspaces/{id}/settings` — Quản lý không gian làm việc
- `/shared-with-me` — Tài nguyên được chia sẻ với tôi
- `/invitations` — Lời mời chờ xử lý
- `/notifications` — Trung tâm thông báo
- `/search` — Tìm kiếm toàn cục
- `/trash` — Thùng rác & khôi phục
- `/settings/profile`, `/settings/security`, `/settings/notifications`, `/settings/privacy`, `/settings/appearance`, `/settings/data` — Cài đặt cá nhân

### Khu vực Quản trị (`/admin`)
- `/admin` — Tổng quan hệ thống thực tế
- `/admin/users` — Quản lý người dùng
- `/admin/workspaces` — Quản lý không gian làm việc
- `/admin/places`, `/admin/categories`, `/admin/regions`, `/admin/contacts`, `/admin/events`, `/admin/plans`, `/admin/tasks`, `/admin/memories`, `/admin/notes`, `/admin/media`, `/admin/notifications`, `/admin/invitations` — Quản trị dữ liệu hệ thống (mặc định metadata/thống kê)
- `/admin/permissions`, `/admin/roles` — Quản lý vai trò & quyền
- `/admin/audit-logs`, `/admin/security` — Nhật ký kiểm toán & bảo mật
- `/admin/jobs` — Quản lý hàng đợi & failed jobs
- `/admin/settings`, `/admin/system` — Cấu hình & tình trạng hệ thống

---

## 4. Giả định và Ràng buộc Kỹ thuật

1. **Môi trường phát triển hiện tại**: PHP 8.4.4, Composer 2.8.6, đầy đủ extension cốt lõi (`PDO`, `pdo_mysql`, `pdo_sqlite`, `gd`, `intl`, `mbstring`, `openssl`, `curl`, `fileinfo`, `bcmath`). Chưa cài extension `redis` cục bộ nên hệ thống Cache phải thiết kế qua `CacheInterface` với driver mặc định fallback (File/Database) và sẵn sàng bật Redis khi lên production.
2. **Không tự ý thay đổi nền tảng**: Giữ nguyên PHP MVC thuần theo kiến trúc Modular Monolith, PDO Prepared Statements, HTML5/CSS3/JS ES Modules.
3. **Không cài thư viện bên thứ ba khi chưa được phê duyệt**: Danh sách gói Composer đề xuất sẽ được nêu rõ trong `ARCHITECTURE.md` để người dùng xác nhận trước khi thực thi `composer require`.
