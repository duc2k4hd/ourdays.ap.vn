# THIẾT KẾ API NỘI BỘ (`/api/v1`)

Hệ thống ưu tiên **Server-Side Rendering (SSR)** cho tải trang ban đầu nhanh, kết hợp **REST API nội bộ (`/api/v1`)** cho các tương tác mượt mà (AJAX lọc/sắp xếp, inline editing, kéo thả, tìm kiếm toàn cục, Command Palette, upload ảnh, thông báo).

---

## 1. Quy ước Chung

- **Base Path**: `/api/v1`
- **Content-Type**: `application/json; charset=utf-8` (trừ upload dùng `multipart/form-data`).
- **Xác thực**: Dùng chung Server-side Session Cookie đã xác thực (`HttpOnly`, `Secure`, `SameSite=Lax`).
- **Bảo vệ CSRF**: Mọi request `POST`, `PATCH`, `PUT`, `DELETE` bắt buộc gửi header `X-CSRF-Token` khớp token trong session.
- **HTTP Methods**:
  - `GET`: Đọc dữ liệu (tuyệt đối không thay đổi trạng thái).
  - `POST`: Tạo mới hoặc thực thi hành động (ví dụ: `/api/v1/invitations/{id}/accept`).
  - `PATCH`: Cập nhật từng phần (có hỗ trợ `version` cho Optimistic Locking).
  - `DELETE`: Xóa mềm (hoặc xóa vĩnh viễn tại endpoint riêng có kiểm tra quyền `force_delete`).

---

## 2. Cấu trúc Response Thống nhất

### Thành công (200 / 201)
```json
{
  "success": true,
  "message": "Đã lưu địa điểm thành công.",
  "data": {
    "id": "01JFV3K8M2P9Q4R5S6T7U8V9W0",
    "name": "Quán cà phê ven hồ"
  },
  "errors": null,
  "meta": {
    "pagination": {
      "page": 1,
      "per_page": 25,
      "total": 120,
      "total_pages": 5,
      "next_cursor": null
    }
  },
  "request_id": "req_9f8a7b6c5d4e"
}
```

### Lỗi (400 / 401 / 403 / 404 / 409 / 422 / 429 / 500)
```json
{
  "success": false,
  "message": "Dữ liệu không hợp lệ.",
  "data": null,
  "errors": {
    "name": ["Tên địa điểm không được để trống."]
  },
  "meta": null,
  "request_id": "req_9f8a7b6c5d4e"
}
```

### Mã Trạng thái HTTP Chuẩn
- `200 OK`, `201 Created`, `204 No Content`
- `400 Bad Request` (JSON sai định dạng, tham số sai)
- `401 Unauthorized` (chưa đăng nhập hoặc phiên đã bị thu hồi)
- `403 Forbidden` (không đủ quyền hoặc sai CSRF token)
- `404 Not Found` (tài nguyên không tồn tại hoặc không có quyền thấy)
- `409 Conflict` (xung đột phiên bản Optimistic Locking hoặc trùng lặp trạng thái)
- `422 Unprocessable Entity` (lỗi validate nghiệp vụ)
- `429 Too Many Requests` (vượt giới hạn tốc độ, kèm header `Retry-After`)
- `500 Internal Server Error` (lỗi hệ thống, không lộ chi tiết nội bộ)

---

## 3. Danh mục Endpoints Dự kiến theo Module

### Auth & User
- `GET /api/v1/me` — Thông tin người dùng hiện tại, cấu hình giao diện và danh sách workspace được truy cập.
- `PATCH /api/v1/me/profile` — Cập nhật tên hiển thị, ngôn ngữ, múi giờ, giao diện.
- `PATCH /api/v1/me/settings` — Lưu bố cục dashboard, trạng thái sidebar, chế độ xem mặc định.
- `GET /api/v1/me/sessions` | `DELETE /api/v1/me/sessions/{id}` — Quản lý & thu hồi phiên đăng nhập.

### Workspaces, Members & Sharing
- `GET /api/v1/workspaces` | `POST /api/v1/workspaces` | `PATCH /api/v1/workspaces/{id}` | `DELETE /api/v1/workspaces/{id}`
- `GET /api/v1/workspaces/{id}/members` | `PATCH /api/v1/workspaces/{id}/members/{memberId}` | `DELETE /api/v1/workspaces/{id}/members/{memberId}`
- `POST /api/v1/workspaces/{id}/invitations` | `POST /api/v1/invitations/{id}/accept` | `POST /api/v1/invitations/{id}/decline` | `DELETE /api/v1/invitations/{id}`
- `GET /api/v1/resources/{resourceId}/permissions` | `POST /api/v1/resources/{resourceId}/permissions` | `DELETE /api/v1/resources/{resourceId}/permissions/{permId}`

### Places (Địa điểm)
- `GET /api/v1/places` (hỗ trợ bộ lọc đa tiêu chí, bounding box bản đồ, sort allowlist, pagination)
- `POST /api/v1/places` | `GET /api/v1/places/{id}` | `PATCH /api/v1/places/{id}` | `DELETE /api/v1/places/{id}`
- `POST /api/v1/places/check-duplicates` — Phát hiện địa điểm có khả năng trùng lặp.
- `POST /api/v1/places/bulk` — Thao tác hàng loạt (di chuyển bộ sưu tập, đổi danh mục, lưu trữ) kiểm tra quyền từng mục.
- `POST /api/v1/places/{id}/favorite` — Bật/tắt yêu thích.
- `GET /api/v1/places/{id}/visits` | `POST /api/v1/places/{id}/visits`
- `GET /api/v1/place-categories` | `POST /api/v1/place-categories`
- `GET /api/v1/regions` | `POST /api/v1/regions`
- `GET /api/v1/saved-filters` | `POST /api/v1/saved-filters` | `DELETE /api/v1/saved-filters/{id}`

### Contacts, Birthdays, Anniversaries & Calendar
- `GET/POST/PATCH/DELETE /api/v1/contacts`, `/api/v1/birthdays`, `/api/v1/anniversaries`
- `GET /api/v1/calendar/events?start=...&end=...` — Tổng hợp sự kiện hợp lệ theo quyền.
- `POST/PATCH/DELETE /api/v1/calendar/events` (hỗ trợ scope `single` | `following` | `all` cho chuỗi lặp).
- `GET /api/v1/calendar/export.ics` | `POST /api/v1/calendar/import.ics`

### Plans, Expenses, Tasks, Content & Media
- `GET/POST/PATCH/DELETE /api/v1/plans`, `/api/v1/plans/{id}/itinerary-items`, `/api/v1/plans/{id}/polls`, `/api/v1/plans/{id}/checklists`
- `GET/POST/PATCH/DELETE /api/v1/expenses`, `GET /api/v1/plans/{id}/expense-summary`, `POST /api/v1/expenses/settlements`
- `GET/POST/PATCH/DELETE /api/v1/tasks`, `/api/v1/notes`, `/api/v1/memories`, `/api/v1/albums`, `/api/v1/wishlists`, `/api/v1/gifts`, `/api/v1/collections`
- `POST /api/v1/media/upload` | `GET /media/{publicId}` (phục vụ ảnh/file riêng tư có xác thực quyền) | `DELETE /api/v1/media/{publicId}`

### Search, Notifications & Trash
- `GET /api/v1/search?q=...&scope=...` — Tìm kiếm toàn cục & Command Palette (có/không dấu, giới hạn theo quyền).
- `GET /api/v1/notifications` | `PATCH /api/v1/notifications/{id}/read` | `POST /api/v1/notifications/read-all`
- `GET /api/v1/trash` | `POST /api/v1/trash/{resourceId}/restore` | `DELETE /api/v1/trash/{resourceId}`
