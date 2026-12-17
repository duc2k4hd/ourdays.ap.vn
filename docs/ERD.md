# SƠ ĐỒ THỰC THỂ QUAN HỆ (ERD)

Tài liệu này mô tả các mối quan hệ cốt lõi giữa các bảng trong cơ sở dữ liệu, chia theo nhóm miền nghiệp vụ để dễ theo dõi và đối chiếu trước khi viết migration.

---

## 1. Nhóm Identity, Workspace và Phân quyền (RBAC + Resource-level)

```mermaid
erDiagram
    users ||--o{ user_identities : "has"
    users ||--|| user_settings : "has"
    users ||--o{ user_sessions : "has"
    users ||--o{ login_history : "logs"
    users ||--o{ workspaces : "owns"
    users ||--o{ workspace_members : "joins"
    workspaces ||--o{ workspace_members : "contains"
    workspace_roles ||--o{ workspace_members : "assigns"
    workspace_roles ||--o{ workspace_role_permissions : "has"
    permissions ||--o{ workspace_role_permissions : "granted_to"
    workspaces ||--o{ resources : "isolates"
    users ||--o{ resources : "owns"
    resources ||--o{ resource_permissions : "grants"
    users ||--o{ resource_permissions : "receives"
    workspaces ||--o{ workspace_invitations : "sends"
    resources ||--o{ workspace_invitations : "shares_via"
    users ||--o{ admin_user_roles : "assigned"
    admin_roles ||--o{ admin_user_roles : "has"
    admin_roles ||--o{ admin_role_permissions : "maps"
    permissions ||--o{ admin_role_permissions : "admin_perm"
```

---

## 2. Nhóm Quản lý Địa điểm (Places)

```mermaid
erDiagram
    workspaces ||--o{ places : "contains"
    resources ||--|| places : "identifies"
    place_categories ||--o{ place_categories : "parent_of"
    place_categories ||--o{ places : "primary_category"
    regions ||--o{ regions : "parent_of"
    regions ||--o{ places : "province_or_area"
    places ||--o{ place_visits : "visited_in"
    place_visits ||--o{ place_visit_members : "attended_by"
    places ||--o{ place_favorites : "favorited_by"
    users ||--o{ place_favorites : "favorites"
    resources ||--o{ media_attachments : "attaches"
    media_files ||--o{ media_attachments : "stored_as"
```

---

## 3. Nhóm Danh bạ, Sinh nhật, Kỷ niệm và Lịch

```mermaid
erDiagram
    resources ||--|| contacts : "identifies"
    contacts ||--o{ contact_group_members : "belongs_to"
    contact_groups ||--o{ contact_group_members : "groups"
    contacts ||--o{ birthdays : "has_birthday"
    resources ||--|| birthdays : "identifies"
    birthdays ||--o{ birthday_wishes_log : "logs"
    resources ||--|| anniversaries : "identifies"
    resources ||--|| calendar_events : "identifies"
    calendar_events ||--o| recurrence_rules : "repeats_by"
    calendar_events ||--o{ recurrence_exceptions : "overrides"
    resources ||--o{ reminders : "triggers"
    users ||--o{ reminders : "notifies"
```

---

## 4. Nhóm Kế hoạch, Chi phí và Công việc

```mermaid
erDiagram
    resources ||--|| plans : "identifies"
    plans ||--o{ plan_members : "includes"
    plans ||--o{ plan_itineraries : "has_days"
    plan_itineraries ||--o{ plan_itinerary_items : "schedules"
    places ||--o{ plan_itinerary_items : "referenced_by"
    plans ||--o{ plan_checklists : "tracks"
    plans ||--o{ polls : "votes_via"
    polls ||--o{ poll_options : "offers"
    poll_options ||--o{ poll_votes : "receives"
    plans ||--o{ expenses : "incurs"
    resources ||--|| expenses : "identifies"
    expenses ||--o{ expense_splits : "divided_into"
    plans ||--o{ expense_settlements : "settled_by"
    resources ||--|| tasks : "identifies"
    tasks ||--o{ tasks : "subtask_of"
    tasks ||--o{ task_assignees : "assigned_to"
    tasks ||--o{ task_checklists : "has"
    task_checklists ||--o{ task_checklist_items : "contains"
```

---

## 5. Nhóm Nội dung, Bộ sưu tập, Thông báo và Hệ thống

```mermaid
erDiagram
    resources ||--|| notes : "identifies"
    notes ||--o{ note_versions : "snapshots"
    resources ||--|| memories : "identifies"
    resources ||--|| albums : "identifies"
    albums ||--o{ album_items : "contains"
    media_files ||--o{ album_items : "media"
    resources ||--|| wishlists : "identifies"
    wishlists ||--o{ wishlist_items : "contains"
    resources ||--|| gift_ideas : "identifies"
    resources ||--|| collections : "identifies"
    collections ||--o{ collection_items : "groups"
    resources ||--o{ collection_items : "item_ref"
    resources ||--o{ resource_tags : "tagged_with"
    tags ||--o{ resource_tags : "applied_to"
    resources ||--o{ comments : "discussed_in"
    users ||--o{ notifications : "receives"
    users ||--o{ notification_preferences : "configures"
    notification_jobs ||--o{ notification_deliveries : "delivers"
    users ||--o{ audit_logs : "acts_in"
```

---

## 6. Ghi chú về Toàn vẹn Dữ liệu Liên bảng

- Bảng `resources` đóng vai trò **Resource Registry** duy nhất: mọi bảng nghiệp vụ đều có khóa ngoại tổng hợp `(resource_id, workspace_id) -> resources(id, workspace_id)` để bảo đảm một tài nguyên không thể nằm ở workspace A nhưng lại đăng ký quyền ở workspace B.
- Mọi thao tác tạo tài nguyên mới (ví dụ: tạo `place`) phải chạy trong **1 Database Transaction**: tạo bản ghi `resources` trước → tạo bản ghi `places` với `resource_id` đó → gắn tags/media nếu có.
- Khi xóa mềm (`deleted_at`), cập nhật đồng bộ `deleted_at` trên cả bảng nghiệp vụ và `resources`, đồng thời vô hiệu hóa các `reminders` / `notification_jobs` đang chờ.
