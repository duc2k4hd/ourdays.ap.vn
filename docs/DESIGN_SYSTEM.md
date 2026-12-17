# HỆ THỐNG THIẾT KẾ GIAO DIỆN (UI/UX DESIGN SYSTEM)

## 1. Triết lý Thẩm mỹ & Trải nghiệm

Thiết kế hướng tới phong cách **SaaS hiện đại, phẳng (Flat), gọn gàng và thực dụng** (tương tự Linear / Notion / Apple Reminders), ưu tiên tốc độ đọc hiểu thông tin và thao tác hàng ngày.

### Những điều TUYỆT ĐỐI tránh
- Gradient sặc sỡ không phục vụ ngữ nghĩa, hiệu ứng kính mờ (glassmorphism) tràn lan, phát sáng (glow), bóng đổ (shadow) đậm.
- Card lồng trong card, bo góc quá lớn đồng loạt, khoảng trắng thừa thãi vô nghĩa.
- Hero banner hay các thẻ thống kê giả/khổng lồ chiếm diện tích trong Dashboard.
- Biến giao diện mobile thành phiên bản thu nhỏ của desktop.

### Những điều ưu tiên
- Cấu trúc phẳng với đường phân cách mảnh (`1px solid var(--border-subtle)`).
- Hệ thống phân cấp chữ (Typography hierarchy) rõ ràng, hiển thị tiếng Việt sắc nét.
- Danh sách gọn (List View là mặc định cho Địa điểm), bảng dữ liệu sạch, thanh công cụ (Toolbar), chỉnh sửa trực tiếp (Inline editing), Drawer, Popover, và Bottom Sheet trên mobile.
- Bảng màu trung tính làm chủ đạo + **1 màu nhấn chính (Primary Accent)** + màu trạng thái ngữ nghĩa (Success, Warning, Danger, Info) tiết chế.

---

## 2. Design Tokens (CSS Variables)

### 2.1. Màu sắc (Light Mode & Dark Mode)
- **Light Mode (mặc định)**:
  - `--bg-canvas: #F8F9FA` (nền tổng thể)
  - `--bg-surface: #FFFFFF` (bề mặt nội dung chính, sidebar, drawer)
  - `--bg-subtle: #F1F3F5` (hover nhẹ, input nền nhạt, tag trung tính)
  - `--border-subtle: #E5E7EB` | `--border-strong: #D1D5DB`
  - `--text-primary: #111827` | `--text-secondary: #4B5563` | `--text-muted: #6B7280`
  - `--accent-primary: #2563EB` | `--accent-hover: #1D4ED8` | `--accent-soft: #EFF6FF`
  - `--status-success: #15803D` | `--status-warning: #B45309` | `--status-danger: #B91C1C` | `--status-info: #0369A1`
- **Dark Mode (`[data-theme="dark"]` & `prefers-color-scheme`)**:
  - `--bg-canvas: #0F1115`
  - `--bg-surface: #161920`
  - `--bg-subtle: #1F242E`
  - `--border-subtle: #2A303C` | `--border-strong: #374151`
  - `--text-primary: #F3F4F6` | `--text-secondary: #D1D5DB` | `--text-muted: #9CA3AF`
  - `--accent-primary: #3B82F6` | `--accent-hover: #60A5FA` | `--accent-soft: rgba(59, 130, 246, 0.14)`

*(Độ tương phản chữ chính và chữ phụ đều đáp ứng chuẩn WCAG 2.2 AA ≥ 4.5:1.)*

### 2.2. Typography (Tối ưu Tiếng Việt)
- **Font Family**: `'Be Vietnam Pro', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif`
- **Scale**:
  - `--text-xs: 12px` (line-height 1.4 — metadata, timestamp)
  - `--text-sm: 13px` (line-height 1.45 — bảng dữ liệu, toolbar, sidebar)
  - `--text-base: 14px` trên desktop / `15px` trên mobile (line-height 1.55 — nội dung chính)
  - `--text-md: 16px` (line-height 1.5 — tiêu đề mục nhỏ, input mobile chống auto-zoom iOS)
  - `--text-lg: 18px` (line-height 1.35 — tiêu đề drawer/modal)
  - `--text-xl: 22px` (line-height 1.3 — tiêu đề trang)

### 2.3. Spacing, Radius, Shadow & Z-Index
- **Spacing Scale**: `4px`, `8px`, `12px`, `16px`, `20px`, `24px`, `32px`, `40px`.
- **Border Radius** (phân biệt theo ngữ cảnh):
  - Nút bấm, Input, Tag: `6px` – `8px`
  - Dropdown, Popover, Toast: `8px` – `10px`
  - Modal, Bottom Sheet: `12px` (Bottom Sheet chỉ bo 2 góc trên)
  - Avatar: `9999px` (tròn)
- **Shadow** (rất nhẹ, chỉ dùng cho lớp nổi):
  - `--shadow-sm: 0 1px 2px rgba(0, 0, 0, 0.05)`
  - `--shadow-md: 0 4px 12px rgba(0, 0, 0, 0.08)`
  - `--shadow-lg: 0 12px 28px rgba(0, 0, 0, 0.14)`
- **Breakpoints (Mobile First)**: `sm: 640px`, `md: 768px`, `lg: 1024px`, `xl: 1280px`, `2xl: 1536px`.

---

## 3. Bố cục Desktop & Mobile

### 3.1. Desktop App Shell (`≥ 1024px`)
- **Left Sidebar** (`240px`, thu gọn còn `64px` dạng icon-only, ghi nhớ theo tài khoản):
  - Trên cùng: **Workspace Switcher** (dropdown chuyển nhanh giữa Personal, Shared và chế độ Tổng hợp).
  - Nhóm điều hướng gọn: Tổng quan, Địa điểm, Kế hoạch, Lịch, Mọi người, Sinh nhật, Kỷ niệm, Công việc, Nhật ký, Ghi chú, Bộ sưu tập, Danh sách mong muốn, Thông báo, Cài đặt.
- **Topbar** (`52px`, duy nhất 1 thanh, không lặp header):
  - Trái: Breadcrumb + tiêu đề ngữ cảnh gọn.
  - Phải: Ô tìm kiếm nhanh (`Ctrl+K`), nút Tạo mới (`+`), chuông Thông báo, Avatar tài khoản.
- **Main Content**: Tận dụng chiều rộng khả dụng (`full-width` cho danh sách/bảng/bản đồ; `max-width: 760px` cho đọc/viết nhật ký và ghi chú dài).
- **Contextual Right Panel / Drawer**: Mở chi tiết nhanh địa điểm, công việc hoặc lịch sử mà không mất ngữ cảnh danh sách.

### 3.2. Mobile Layout (`< 1024px`, Thiết kế riêng)
- **Bottom Navigation Bar** (cố định đáy, hỗ trợ `env(safe-area-inset-bottom)`, chiều cao `56px` + safe area):
  - 5 mục chính: `Tổng quan`, `Địa điểm`, `Tạo mới (+)` (mở Bottom Sheet thao tác nhanh), `Lịch`, `Khác` (mở Drawer điều hướng đầy đủ).
- **Tối ưu chạm và không gian**:
  - Vùng chạm tối thiểu `44px × 44px` cho thao tác chính.
  - Padding ngang gọn (`12px` – `16px`), không có thanh cuộn ngang toàn trang (`overflow-x: hidden` có kiểm soát).
  - Bộ lọc dùng Filter Chips cuộn ngang + Bottom Sheet lọc chi tiết.
  - Bảng dữ liệu chuyển thành danh sách gọn có thumbnail nhỏ trên mobile, không bắt cuộn ngang.
  - Form dài mở toàn màn hình với nút Lưu dính ở cuối (`sticky`), tránh bị bàn phím ảo che khuất.

---

## 4. Thư viện Thành phần Dùng chung (`resources/views/components/`)

Toàn bộ module dùng chung 1 bộ component thống nhất:
`Button`, `Input`, `Textarea`, `Select`, `MultiSelect`, `Combobox`, `DatePicker`, `DateRangePicker`, `TimePicker`, `Modal`, `Drawer`, `BottomSheet`, `Dropdown`, `ContextMenu`, `Tooltip`, `Toast`, `Alert`, `Tabs`, `DataTable`, `Pagination`, `Avatar`, `AvatarGroup`, `Tag`, `Breadcrumb`, `SearchBox`, `EmptyState`, `Skeleton`, `ErrorState`, `FileUploader`, `ImagePreview`, `ConfirmDialog`, `PermissionSelector`.

### Trạng thái Giao diện Bắt buộc trên Mọi Trang
- Loading / Skeleton State
- Empty State (có giải thích ngắn + nút tạo mới nếu có quyền)
- Error State (thân thiện, kèm `request_id`, không lộ lỗi kỹ thuật)
- Permission Denied State (`403`)
- Offline State (khi mất mạng)
- Success Feedback (Toast + nút Undo khi xóa mềm)

---

## 5. Khả năng Tiếp cận (Accessibility — WCAG 2.2 AA)

- HTML ngữ nghĩa (`<nav>`, `<main>`, `<aside>`, `<header>`, `<button>`, `<label for="...">`).
- Hỗ trợ điều hướng bàn phím đầy đủ (`Tab`, `Shift+Tab`, `Escape` đóng modal/drawer, phím mũi tên trong menu & Command Palette).
- Focus Trap trong Modal/Drawer và `:focus-visible` rõ nét.
- Không truyền đạt trạng thái chỉ bằng màu sắc (luôn kèm nhãn chữ hoặc biểu tượng).
- Tôn trọng `@media (prefers-reduced-motion: reduce)`.
- Không khóa zoom trình duyệt (`user-scalable=yes`).
