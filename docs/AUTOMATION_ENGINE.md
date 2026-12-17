# AUTOMATION ENGINE, SMART REMINDERS & CLI QUEUE WORKERS

## 1. Kiến trúc Transactional Outbox & Automation
`Domain Event (trong DB Transaction)` → `outbox_messages` → `AutomationService::processOutbox()` → `Condition Tree (AND/OR, độ sâu tối đa 3)` → `EmailQueueService` → `email_jobs`.
- Nếu DB Transaction rollback, bản ghi Outbox cũng rollback theo nên không bao giờ phát sự kiện ảo.
- Chống đệ quy (`automation.*` bị bỏ qua) và chặn thực thi mã nguồn tùy ý (chỉ chấp nhận toán tử allowlist `eq`, `neq`, `gt`, `gte`, `lt`, `lte`, `contains`, `in`).

## 2. Trung tâm Lời nhắc Thông minh (`/reminders`)
- Quản lý tại bảng `smart_reminders`, hỗ trợ lặp lại (`once`, `daily`, `weekdays`, `weekly`, `monthly`, `yearly`), Snooze nhanh, Mark Done, Pause/Resume.
- Chống catch-up flood sau downtime dài: khi scheduler chạy lại, chỉ phát 1 nhắc nhở rồi nhảy tới chu kỳ tương lai tiếp theo.

## 3. Lệnh CLI Hợp nhất (`php bin/console`)
- `php bin/console scheduler:run` — Chạy toàn bộ lập lịch (có `flock` chống chạy trùng)
- `php bin/console reminders:process` — Quét lời nhắc đến hạn
- `php bin/console email:work` — Xử lý lô email với atomic claiming & heartbeat
- `php bin/console email:retry` — Đẩy lại các email lỗi sang hàng đợi
- `php bin/console email:cleanup` — Dọn dẹp email job cũ (> 90 ngày)
- `php bin/console notifications:process` — Xử lý thông báo In-app
- `php bin/console digests:generate` — Sinh Daily Digest (bỏ qua nếu không có nội dung trừ khi user bật always)
- `php bin/console automations:run` — Xử lý Outbox & Automation Rules
- `php bin/console queue:recover` — Khôi phục email job bị treo `processing` quá 10 phút
- `php bin/console routes:audit` — Kiểm toán 100% URL tiếng Anh kebab-case & không trùng lặp
