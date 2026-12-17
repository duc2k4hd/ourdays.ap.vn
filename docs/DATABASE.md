# THIẾT KẾ CƠ SỞ DỮ LIỆU (DATABASE DESIGN)

- **Hệ quản trị**: MySQL 8.0+ hoặc MariaDB 10.6+
- **Bộ mã**: `utf8mb4` / `utf8mb4_unicode_ci`
- **Engine**: `InnoDB` (hỗ trợ Foreign Key, Transaction, Row-level Locking)
- **Thời gian**:
  - Toàn bộ cột `*_at` lưu trữ theo **UTC** (`DATETIME` hoặc `TIMESTAMP` thống nhất sử dụng `DATETIME(3)` / `DATETIME` UTC để tránh giới hạn năm 2038).
  - Sự kiện chỉ có ngày (sinh nhật, ngày kỷ niệm, ngày ghé thăm) dùng kiểu `DATE`.
  - Sự kiện lịch địa phương lưu thêm cột `timezone VARCHAR(64)`.
- **Định danh**: Sử dụng `BIGINT UNSIGNED AUTO_INCREMENT` cho khóa chính nội bộ (tối ưu tốc độ JOIN và kích thước chỉ mục) kết hợp `CHAR(26)` ULID (`public_id`) công khai trên URL/API. **Lưu ý**: ULID không thay thế kiểm tra phân quyền.
- **Tiền tệ**: Luôn dùng `DECIMAL(15, 2)` (tuyệt đối không dùng `FLOAT` hay `DOUBLE`).

---

## 1. Quy ước Chung cho Bảng

1. `id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT`
2. `public_id CHAR(26) NOT NULL UNIQUE` (với các tài nguyên xuất hiện trên URL/API)
3. `workspace_id BIGINT UNSIGNED NOT NULL` (với mọi tài nguyên thuộc không gian làm việc)
4. `created_by BIGINT UNSIGNED NULL` (tham chiếu `users.id`)
5. `created_at DATETIME NOT NULL`, `updated_at DATETIME NOT NULL`, `deleted_at DATETIME NULL` (cho các tài nguyên hỗ trợ Thùng rác)
6. `version INT UNSIGNED NOT NULL DEFAULT 1` (cho tài nguyên cần Optimistic Locking như `notes`, `plans`, `places`)

---

## 2. Chi tiết Các Nhóm Bảng

### 2.1. Nhóm Identity & Session
- **`users`**: `id`, `public_id`, `email` (có thể thay đổi, không dùng làm khóa nhận diện OAuth), `email_verified_at`, `display_name` (tùy chỉnh bởi người dùng), `google_name` (đồng bộ từ Google), `avatar_media_id` (ảnh tự tải), `google_avatar_url`, `locale`, `timezone`, `theme` (`light`/`dark`/`system`), `status` (`active`, `locked`, `pending_deletion`), `locked_reason`, `locked_at`, `permission_version`, `last_login_at`, `created_at`, `updated_at`, `deleted_at`.
- **`user_identities`**: `id`, `user_id` (FK), `provider` (`google`), `provider_subject` (Google `sub`, UNIQUE cùng `provider`), `provider_email`, `provider_email_verified`, `raw_profile_json` (chỉ thông tin cơ bản không nhạy cảm), `created_at`, `updated_at`.
- **`user_settings`**: `user_id` (PK, FK), `dashboard_layout_json`, `default_workspace_id`, `place_default_view`, `sidebar_collapsed`, `anniversary_count_mode` (`zero_based`/`one_based`), `leap_day_birthday_policy` (`feb_28`/`mar_01`), `updated_at`.
- **`user_sessions`**: `id` (session hash `CHAR(64)` PK), `user_id` (FK), `ip_address`, `user_agent`, `device_label`, `is_admin_session`, `mfa_verified_at`, `last_activity_at`, `expires_at`, `revoked_at`, `created_at`.
- **`login_history`**: `id`, `user_id`, `provider`, `ip_address`, `user_agent`, `status` (`success`/`failed`/`blocked`), `failure_reason`, `request_id`, `created_at`.
- **`user_connections`**: `id`, `requester_id`, `addressee_id`, `status` (`pending`/`accepted`/`blocked`), `created_at`, `updated_at`.

### 2.2. Nhóm Workspace & Authorization (Cốt lõi Phân quyền)
- **`workspaces`**: `id`, `public_id`, `type` (`personal`/`shared`), `name`, `description`, `icon`, `color`, `avatar_media_id`, `owner_id` (FK `users.id`), `status` (`active`/`archived`), `created_at`, `updated_at`, `deleted_at`.
  - *Ràng buộc nghiệp vụ*: Mỗi người dùng có đúng 1 workspace loại `personal`.
- **`permissions`**: `id`, `code` (UNIQUE, ví dụ: `view`, `create`, `update`, `delete`, `restore`, `force_delete`, `comment`, `manage_members`, `share`, `export`, `manage_settings`), `scope` (`workspace`/`resource`/`admin`), `description`.
- **`workspace_roles`**: `id`, `workspace_id` (NULL nếu là vai trò mặc định hệ thống), `code` (`owner`, `manager`, `editor`, `contributor`, `viewer` hoặc custom), `name`, `priority_level` (số nguyên phân cấp để chặn cấp quyền cao hơn quyền mình), `is_system`.
- **`workspace_role_permissions`**: `role_id` (FK), `permission_id` (FK) — PK tổng hợp.
- **`workspace_members`**: `id`, `workspace_id` (FK), `user_id` (FK), `role_id` (FK), `custom_permissions_json` (ghi đè giới hạn trong phạm vi cho phép), `joined_at`, `invited_by`, `status` (`active`/`removed`), `created_at`, `updated_at`. UNIQUE(`workspace_id`, `user_id`).
- **`workspace_invitations`**: `id`, `public_id`, `workspace_id` (NULL nếu mời tài nguyên đơn lẻ), `resource_id` (FK `resources.id`, NULL nếu mời cả workspace), `inviter_id`, `invitee_email`, `invitee_user_id` (NULL nếu chưa có tài khoản), `role_id`, `permissions_json`, `token_hash` (CHAR(64) UNIQUE), `status` (`pending`/`accepted`/`declined`/`revoked`/`expired`), `expires_at`, `responded_at`, `created_at`.
- **`resources`**: Bảng đăng ký tài nguyên tập trung cho Resource-level Access Control và liên kết toàn vẹn (Tag, Collection, Comment, Media, Trash):
  - `id BIGINT UNSIGNED PK AUTO_INCREMENT`
  - `public_id CHAR(26) UNIQUE`
  - `workspace_id BIGINT UNSIGNED NOT NULL` (FK `workspaces.id`)
  - `resource_type VARCHAR(32) NOT NULL` (`place`, `collection`, `plan`, `birthday`, `anniversary`, `event`, `note`, `album`, `task`, `memory`, `wishlist`, `gift`, `contact`)
  - `owner_id BIGINT UNSIGNED NOT NULL` (FK `users.id`)
  - `visibility` (`workspace`/`private`/`custom`) — hỗ trợ trường hợp tài nguyên riêng tư trong workspace chung (như nhật ký riêng hoặc quà tặng bí mật).
  - `created_at`, `updated_at`, `deleted_at`.
  - *Đảm bảo toàn vẹn*: Mỗi bảng nghiệp vụ (`places`, `notes`, `plans`,...) có cột `resource_id BIGINT UNSIGNED NOT NULL UNIQUE` tham chiếu `resources(id) ON DELETE CASCADE`, và khóa ngoại tổng hợp `(resource_id, workspace_id)` trỏ về `resources(id, workspace_id)` nhằm **ngăn chặn tuyệt đối ở tầng CSDL** việc gắn nhầm tài nguyên giữa hai workspace khác nhau.
- **`resource_permissions`**: `id`, `resource_id` (FK `resources.id`), `user_id` (FK `users.id`), `permissions_bitmask` hoặc bảng nối `resource_permission_grants` (`view`, `update`, `delete`, `comment`, `share`, `export`...), `granted_by`, `expires_at` (tùy chọn), `revoked_at`, `created_at`, `updated_at`.
- **`admin_roles`**, **`admin_role_permissions`**, **`admin_user_roles`**: Tách biệt hoàn toàn khỏi quyền workspace (`super_admin`, `system_admin`, `support_admin`, `content_admin`, `security_admin`, `readonly_auditor`).

### 2.3. Nhóm Địa điểm (Places)
- **`place_categories`**: `id`, `workspace_id` (NULL = danh mục hệ thống dùng chung), `parent_id` (FK tự tham chiếu), `name`, `slug`, `icon`, `color`, `sort_order`, `is_active`, `created_at`, `updated_at`.
- **`regions`**: `id`, `workspace_id` (NULL = đơn vị hành chính chính thức; có giá trị = khu vực cá nhân/tùy chỉnh), `parent_id`, `name`, `normalized_name` (không dấu phục vụ tìm kiếm), `region_type` (`country`, `province`, `district`, `ward`, `familiar_area`, `custom_zone`), `official_code`, `source_name`, `data_version`, `effective_from`, `replaced_by_id` (ánh xạ sáp nhập/địa danh cũ), `is_private`, `created_at`, `updated_at`.
- **`places`**: `id`, `resource_id` (UNIQUE FK), `workspace_id` (FK), `created_by`, `name`, `normalized_name`, `slug`, `primary_category_id` (FK), `secondary_category_id` (FK NULL), `province_region_id` (FK NULL), `area_region_id` (FK NULL), `ward_region_id` (FK NULL), `address_detail`, `latitude DECIMAL(10, 7) NULL`, `longitude DECIMAL(10, 7) NULL`, `google_maps_url`, `external_place_id` (phát hiện trùng lặp), `website_url`, `phone`, `opening_hours_json`, `price_range` (`free`/`budget`/`moderate`/`expensive`/`luxury`), `estimated_cost DECIMAL(15, 2) NULL`, `currency CHAR(3) DEFAULT 'VND'`, `short_description`, `detailed_notes`, `cover_media_id`, `personal_rating TINYINT UNSIGNED NULL` (1–5), `priority TINYINT UNSIGNED DEFAULT 2`, `visit_status` (`want_to_go`/`planned`/`visited`/`want_to_revisit`/`undecided`), `business_status` (`open`/`temporarily_closed`/`permanently_closed`/`archived`), `planned_visit_date DATE NULL`, `last_visited_at DATE NULL`, `visit_count INT UNSIGNED DEFAULT 0`, `source_label`, `version INT UNSIGNED DEFAULT 1`, `created_at`, `updated_at`, `deleted_at`.
- **`place_favorites`**: `place_id`, `user_id`, `created_at` — PK tổng hợp (mỗi người dùng trong workspace có thể yêu thích độc lập).
- **`place_visits`**: `id`, `place_id` (FK), `workspace_id` (FK), `plan_id` (FK NULL), `visited_date DATE NOT NULL`, `visited_time TIME NULL`, `cost_amount DECIMAL(15, 2) NULL`, `currency CHAR(3) DEFAULT 'VND'`, `rating TINYINT UNSIGNED NULL`, `review`, `notes`, `created_by`, `created_at`, `updated_at`.
- **`place_visit_members`**: `visit_id`, `user_id` NULL, `contact_id` NULL, `display_name`.
- **`saved_filters`**: `id`, `user_id`, `workspace_id`, `module` (`places`, `tasks`...), `name`, `filter_json`, `is_pinned`, `created_at`, `updated_at`.

### 2.4. Nhóm Danh bạ, Sinh nhật, Kỷ niệm, Lịch
- **`contacts`**: `id`, `resource_id`, `workspace_id`, `created_by`, `full_name`, `normalized_name`, `nickname`, `avatar_media_id`, `birth_day TINYINT NULL`, `birth_month TINYINT NULL`, `birth_year SMALLINT NULL`, `birth_calendar_type` (`solar`/`lunar`), `phone`, `email`, `hobbies`, `notes`, `linked_user_id` (FK NULL, chỉ gắn khi xác nhận), `created_at`, `updated_at`, `deleted_at`.
- **`contact_groups`**, **`contact_group_members`**, **`contact_relationships`**.
- **`birthdays`**: `id`, `resource_id`, `workspace_id`, `contact_id` (FK NULL), `person_name`, `normalized_name`, `calendar_type` (`solar`/`lunar`), `birth_day TINYINT NOT NULL`, `birth_month TINYINT NOT NULL`, `birth_year SMALLINT NULL`, `is_lunar_leap_month TINYINT(1) DEFAULT 0`, `leap_day_policy` (`feb_28`/`mar_01`), `notes`, `is_active`, `created_by`, `created_at`, `updated_at`, `deleted_at`.
- **`birthday_wishes_log`**: `id`, `birthday_id`, `year SMALLINT`, `wished_at`, `note`, `created_by`.
- **`anniversaries`**: `id`, `resource_id`, `workspace_id`, `title`, `normalized_title`, `category`, `start_date DATE NOT NULL`, `start_time TIME NULL`, `calendar_type` (`solar`/`lunar`), `count_mode` (`zero_based`/`one_based`), `repeat_cycle` (`none`/`monthly`/`yearly`), `milestones_json`, `description`, `cover_media_id`, `status`, `created_by`, `created_at`, `updated_at`, `deleted_at`.
- **`calendar_events`**: `id`, `resource_id`, `workspace_id`, `title`, `description`, `color`, `start_at DATETIME NOT NULL` (UTC) hoặc `start_date DATE`, `end_at DATETIME NULL`, `is_all_day TINYINT(1) DEFAULT 0`, `timezone VARCHAR(64)`, `location_text`, `place_id` (FK NULL), `has_recurrence TINYINT(1) DEFAULT 0`, `created_by`, `created_at`, `updated_at`, `deleted_at`.
- **`recurrence_rules`**: `id`, `event_id` (FK), `rrule VARCHAR(255) NOT NULL` (chuẩn RFC 5545), `until_at DATETIME NULL`, `count_limit INT NULL`.
- **`recurrence_exceptions`**: `id`, `event_id` (FK), `occurrence_date DATE NOT NULL`, `action` (`cancelled`/`modified`), `override_data_json`.
- **`reminders`**: `id`, `resource_id` (FK), `user_id` (FK), `offset_minutes INT` hoặc `offset_days INT`, `notify_time TIME`, `channels_json`, `is_enabled`, `next_trigger_at DATETIME NULL`, `created_at`, `updated_at`.

### 2.5. Nhóm Kế hoạch & Chi phí
- **`plans`**: `id`, `resource_id`, `workspace_id`, `title`, `normalized_title`, `description`, `cover_media_id`, `start_date DATE NULL`, `end_date DATE NULL`, `organizer_id`, `budget_amount DECIMAL(15, 2) NULL`, `currency CHAR(3) DEFAULT 'VND'`, `transport_notes`, `status`, `version`, `created_by`, `created_at`, `updated_at`, `deleted_at`.
- **`plan_members`**: `plan_id`, `user_id` NULL, `contact_id` NULL, `rsvp_status` (`invited`/`accepted`/`maybe`/`declined`/`pending`), `responded_at`.
- **`plan_itineraries`**: `id`, `plan_id`, `day_number`, `itinerary_date DATE NULL`, `title`, `notes`.
- **`plan_itinerary_items`**: `id`, `itinerary_id`, `place_id` (FK NULL), `place_snapshot_json` (chỉ chứa tên/địa chỉ/tọa độ công khai để tránh lộ ghi chú riêng tư), `title`, `start_time TIME NULL`, `end_time TIME NULL`, `estimated_cost DECIMAL(15, 2) NULL`, `notes`, `sort_order`.
- **`plan_checklists`**: `id`, `plan_id`, `title`, `assignee_id`, `is_completed`, `completed_at`, `sort_order`.
- **`polls`**, **`poll_options`**, **`poll_votes`**.
- **`expenses`**: `id`, `resource_id`, `workspace_id`, `plan_id` (FK NULL), `title`, `category`, `amount DECIMAL(15, 2) NOT NULL`, `currency CHAR(3) DEFAULT 'VND'`, `paid_by_user_id`, `split_method` (`equal`/`exact`/`percentage`/`shares`), `spent_at DATETIME NOT NULL`, `notes`, `receipt_media_id`, `created_by`, `created_at`, `updated_at`, `deleted_at`.
- **`expense_splits`**: `id`, `expense_id` (FK), `user_id`, `share_value DECIMAL(10, 4) NULL`, `owed_amount DECIMAL(15, 2) NOT NULL`, `is_excluded TINYINT(1) DEFAULT 0`.
- **`expense_settlements`**: `id`, `workspace_id`, `plan_id` NULL, `from_user_id`, `to_user_id`, `amount DECIMAL(15, 2) NOT NULL`, `currency CHAR(3)`, `settled_at DATETIME NOT NULL`, `notes`, `created_by`.

### 2.6. Nhóm Nội dung, Công việc, Media, Thông báo & Hệ thống
- **`tasks`**, **`task_assignees`**, **`task_checklists`**, **`task_checklist_items`** (hỗ trợ `parent_task_id`, trạng thái Kanban, deadline, lặp lại).
- **`notes`**, **`note_folders`**, **`note_versions`** (có `version` cho Optimistic Locking, `content_markdown` thô và render an toàn).
- **`memories`**, **`albums`**, **`album_items`** (có `memory_date DATE` để truy vấn cực nhanh tính năng On This Day qua chỉ mục `(MONTH(memory_date), DAY(memory_date))` hoặc hai cột tách `memory_month`, `memory_day`).
- **`wishlists`**, **`wishlist_items`**, **`gift_ideas`** (có `recipient_contact_id` và `hidden_from_user_id` để ẩn quà tặng khỏi người nhận).
- **`collections`**, **`collection_items`** (`collection_id`, `resource_id`, `sort_order`, `added_by`).
- **`tags`**, **`resource_tags`**, **`comments`** (gắn qua `resource_id`).
- **`media_files`**: `id`, `public_id`, `workspace_id`, `uploaded_by`, `disk`, `storage_path`, `thumbnail_path`, `original_name`, `mime_type`, `extension`, `size_bytes`, `width`, `height`, `sha256_hash`, `is_exif_stripped`, `created_at`, `deleted_at`.
- **`media_attachments`**: `id`, `media_id` (FK), `resource_id` (FK), `attachment_role` (`cover`/`gallery`/`receipt`/`attachment`), `sort_order`, `created_at`.
- **`notifications`**, **`notification_preferences`**, **`notification_jobs`** (có `idempotency_key UNIQUE`, `status`, `attempts`, `available_at`, `locked_at`), **`notification_deliveries`**, **`push_subscriptions`**.
- **`audit_logs`**, **`security_logs`**, **`system_settings`**, **`feature_flags`**, **`failed_jobs`**, **`data_export_requests`**, **`account_deletion_requests`**.

---

## 3. Chiến lược Chỉ mục (Indexing) & Hiệu năng

1. **Tối ưu lọc Địa điểm (Module truy vấn nhiều nhất)**:
   - `idx_places_ws_deleted_status` trên `places (workspace_id, deleted_at, visit_status, business_status)`
   - `idx_places_ws_cat` trên `places (workspace_id, primary_category_id, deleted_at)`
   - `idx_places_ws_region` trên `places (workspace_id, province_region_id, area_region_id, deleted_at)`
   - `idx_places_geo` trên `places (latitude, longitude)` cho lọc khung nhìn bản đồ (bounding box).
   - `FULLTEXT idx_places_search (name, normalized_name, address_detail, short_description)` cho tìm kiếm nhanh.
2. **Tối ưu Nhắc nhở & Scheduler**:
   - `idx_reminders_trigger` trên `reminders (is_enabled, next_trigger_at)`
   - `idx_jobs_queue` trên `notification_jobs (status, available_at)`
3. **Tối ưu Sinh nhật & On This Day**:
   - `idx_birthdays_ws_month_day` trên `birthdays (workspace_id, is_active, deleted_at, birth_month, birth_day)`
   - `idx_memories_ws_month_day` trên `memories (workspace_id, deleted_at, memory_month, memory_day)`
4. **Tối ưu Phân quyền**:
   - `idx_ws_members_user` trên `workspace_members (user_id, status, workspace_id)`
   - `idx_res_perm_user` trên `resource_permissions (user_id, revoked_at, resource_id)`
   - `idx_resources_ws_type` trên `resources (workspace_id, resource_type, deleted_at)`
5. **Chống N+1 Query**: Sử dụng kỹ thuật nạp theo lô (`WHERE id IN (...)`) cho ảnh đại diện, tags, favorites và danh sách thành viên trong mọi trang danh sách.
