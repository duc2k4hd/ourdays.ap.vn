# QUY ƯỚC ĐỊNH TUYẾN TIẾNG ANH (ROUTING CONVENTIONS)

## Nguyên tắc Bắt buộc
1. **100% URL sau domain bằng tiếng Anh**, chữ thường (`lowercase`), phân tách bằng dấu gạch ngang (`kebab-case`).
2. Tuyệt đối không có URL tiếng Việt có dấu hoặc không dấu (`/dia-diem`, `/sinh-nhat`, `/cai-dat`...).
3. Dùng danh từ số nhiều cho collection (`/places`, `/birthdays`, `/anniversaries`, `/plans`, `/tasks`, `/notes`, `/memories`, `/collections`, `/wishlists`, `/gifts`, `/expenses`, `/reminders`, `/automations`, `/workspaces`, `/notifications`).
4. Route tĩnh luôn được `Router` ưu tiên khớp $O(1)$ trước dynamic route `{id}`.
5. Hỗ trợ Named Routes (`Router::url('places.show', ['id' => ...])`) và kiểm toán tự động bằng `php bin/console routes:audit` cũng như unit test trong `tests/Security/EmailAutomationEdgeCasesTest.php`.
