# DANH MỤC TÍNH NĂNG ĐÃ TRIỂN KHAI (FEATURE INVENTORY)

| Nhóm | Module | Routes chính | Trạng thái |
|---|---|---|---|
| Xác thực & Hồ sơ | Google OAuth 2.0 + OIDC (PKCE), Session, Profile | `/login`, `/auth/google`, `/settings/profile`, `/settings/security`, `/settings/appearance`, `/settings/data` | Hoàn thành & Đã test |
| Không gian & Phân quyền | Personal/Shared Workspace, RBAC 5 vai trò, Resource Sharing, Lời mời token hash, Audit Log | `/workspaces`, `/workspaces/{id}/members`, `/invitations`, `/shared-with-me` | Hoàn thành & Đã test |
| Địa điểm & Media | Places CRUD, Danh mục cây, Khu vực Hải Phòng/VN, Bộ lọc đa tiêu chí, Lịch sử ghé thăm, Private Media (EXIF strip) | `/places`, `/places/create`, `/places/{id}`, `/media/{id}`, `/api/v1/places*` | Hoàn thành & Đã test |
| Đời sống & Lịch | Contacts, Birthdays (Âm/Dương lịch + 29/02), Anniversaries, Calendar + ICS, Notifications | `/contacts`, `/birthdays`, `/anniversaries`, `/calendar`, `/calendar/export.ics`, `/notifications` | Hoàn thành & Đã test |
| Kế hoạch & Chi phí | Plans + Itineraries (snapshot địa điểm), RSVP, Polls, Tasks 1-click, Expenses (`Money` minor units + `bcmath`) | `/plans`, `/plans/{id}`, `/tasks`, `/expenses` | Hoàn thành & Đã test |
| Nội dung & Quà tặng | Memories (+ On This Day), Notes (SafeMarkdown + Optimistic Lock), Wishlist (+ Convert to Plan), Gifts (ẩn người nhận), Collections | `/memories`, `/notes`, `/wishlists`, `/gifts`, `/collections` | Hoàn thành & Đã test |
| Trải nghiệm & Tìm kiếm | Dashboard dữ liệu thật, Today Center, Upcoming, Global Search & Command Palette (`Ctrl+K`), Trash (`restore`/`force_delete` độc lập), PWA an toàn | `/dashboard`, `/today`, `/upcoming`, `/search`, `/trash`, `/api/v1/search` | Hoàn thành & Đã test |
| Email, Automation & Reminders | PHPMailer SMTP (AES-256-GCM), Templates allowlist, Queue + Outbox, Automation Rules, Daily Digest, Smart Reminders (Snooze/Done), `bin/console` | `/reminders`, `/automations`, `/settings/notifications`, `/admin/settings/email`, `/admin/email/*`, `/admin/system/health` | Hoàn thành & Đã test |
| Mở rộng Đời sống | Quick Capture Inbox (+ Convert), Habits, Goals, Milestones, Important Dates, Saved Links, Ideas, Life Timeline, Insights, Module Manager | `/inbox`, `/habits`, `/goals`, `/milestones`, `/important-dates`, `/saved-links`, `/ideas`, `/timeline`, `/insights`, `/settings/modules` | Hoàn thành & Đã test |
| Quản trị (`/admin`) | 6 vai trò Admin tách biệt, Dashboard số liệu thật, Khóa user + thu hồi session, Audit/Security Logs, System Settings | `/admin`, `/admin/users`, `/admin/audit-logs`, `/admin/security`, `/admin/jobs`, `/admin/settings` | Hoàn thành & Đã test |
