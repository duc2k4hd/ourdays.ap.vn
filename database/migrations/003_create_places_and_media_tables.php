<?php

declare(strict_types=1);

use App\Core\Database;
use App\Support\Str;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1. Media files (lưu ngoài public/ tại storage/private/)
        $db->execute("
            CREATE TABLE media_files (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                uploaded_by {$fkInt} NOT NULL,
                disk VARCHAR(32) NOT NULL DEFAULT 'private',
                storage_path VARCHAR(255) NOT NULL,
                thumbnail_path VARCHAR(255) NULL,
                original_name VARCHAR(255) NOT NULL,
                mime_type VARCHAR(80) NOT NULL,
                extension VARCHAR(16) NOT NULL,
                size_bytes BIGINT UNSIGNED NOT NULL,
                width INT UNSIGNED NULL,
                height INT UNSIGNED NULL,
                sha256_hash CHAR(64) NOT NULL,
                is_exif_stripped TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_media_ws ON media_files (workspace_id, deleted_at)');

        $db->execute("
            CREATE TABLE media_attachments (
                id {$pk},
                media_id {$fkInt} NOT NULL,
                resource_id {$fkInt} NOT NULL,
                attachment_role VARCHAR(32) NOT NULL DEFAULT 'gallery',
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (media_id) REFERENCES media_files(id) ON DELETE CASCADE,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_media_att_res ON media_attachments (resource_id, attachment_role, sort_order)');
        $db->execute('CREATE INDEX idx_media_att_media ON media_attachments (media_id)');

        // 2. Danh mục địa điểm dạng cây (hệ thống + tùy chỉnh theo workspace)
        $db->execute("
            CREATE TABLE place_categories (
                id {$pk},
                workspace_id {$fkInt} NULL,
                parent_id {$fkInt} NULL,
                name VARCHAR(100) NOT NULL,
                slug VARCHAR(120) NOT NULL,
                icon VARCHAR(32) NULL,
                color VARCHAR(16) NOT NULL DEFAULT '#2563EB',
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (parent_id) REFERENCES place_categories(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_place_cat_ws ON place_categories (workspace_id, parent_id, sort_order)');

        // 3. Khu vực địa lý phân cấp (hành chính có phiên bản + khu vực quen dùng/cá nhân)
        $db->execute("
            CREATE TABLE regions (
                id {$pk},
                workspace_id {$fkInt} NULL,
                parent_id {$fkInt} NULL,
                name VARCHAR(120) NOT NULL,
                normalized_name VARCHAR(120) NOT NULL,
                region_type VARCHAR(24) NOT NULL,
                official_code VARCHAR(32) NULL,
                source_name VARCHAR(120) NULL,
                data_version VARCHAR(32) NULL,
                effective_from DATE NULL,
                replaced_by_id {$fkInt} NULL,
                is_private TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (parent_id) REFERENCES regions(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_regions_ws_type ON regions (workspace_id, region_type, parent_id)');
        $db->execute('CREATE INDEX idx_regions_norm ON regions (normalized_name)');

        // 4. Địa điểm (Places) với khóa ngoại tổng hợp (resource_id, workspace_id) chống lệch workspace
        $db->execute("
            CREATE TABLE places (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                created_by {$fkInt} NOT NULL,
                name VARCHAR(180) NOT NULL,
                normalized_name VARCHAR(180) NOT NULL,
                slug VARCHAR(200) NOT NULL,
                primary_category_id {$fkInt} NULL,
                secondary_category_id {$fkInt} NULL,
                province_region_id {$fkInt} NULL,
                area_region_id {$fkInt} NULL,
                ward_name VARCHAR(120) NULL,
                address_detail VARCHAR(255) NULL,
                normalized_address VARCHAR(255) NULL,
                latitude DECIMAL(10, 7) NULL,
                longitude DECIMAL(10, 7) NULL,
                google_maps_url VARCHAR(500) NULL,
                external_place_id VARCHAR(191) NULL,
                website_url VARCHAR(500) NULL,
                phone VARCHAR(40) NULL,
                opening_hours_json TEXT NULL,
                price_range VARCHAR(24) NULL,
                estimated_cost DECIMAL(15, 2) NULL,
                currency CHAR(3) NOT NULL DEFAULT 'VND',
                short_description VARCHAR(500) NULL,
                detailed_notes TEXT NULL,
                cover_media_id {$fkInt} NULL,
                personal_rating TINYINT UNSIGNED NULL,
                priority TINYINT UNSIGNED NOT NULL DEFAULT 2,
                visit_status VARCHAR(24) NOT NULL DEFAULT 'want_to_go',
                business_status VARCHAR(24) NOT NULL DEFAULT 'open',
                planned_visit_date DATE NULL,
                last_visited_at DATE NULL,
                visit_count INT UNSIGNED NOT NULL DEFAULT 0,
                source_label VARCHAR(120) NULL,
                tags_text VARCHAR(255) NULL,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (primary_category_id) REFERENCES place_categories(id) ON DELETE SET NULL,
                FOREIGN KEY (secondary_category_id) REFERENCES place_categories(id) ON DELETE SET NULL,
                FOREIGN KEY (province_region_id) REFERENCES regions(id) ON DELETE SET NULL,
                FOREIGN KEY (area_region_id) REFERENCES regions(id) ON DELETE SET NULL,
                FOREIGN KEY (cover_media_id) REFERENCES media_files(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_places_ws_status ON places (workspace_id, deleted_at, visit_status, business_status)');
        $db->execute('CREATE INDEX idx_places_ws_cat ON places (workspace_id, primary_category_id, deleted_at)');
        $db->execute('CREATE INDEX idx_places_ws_region ON places (workspace_id, province_region_id, area_region_id, deleted_at)');
        $db->execute('CREATE INDEX idx_places_geo ON places (latitude, longitude)');
        $db->execute('CREATE INDEX idx_places_norm ON places (normalized_name)');

        // 5. Yêu thích độc lập theo từng người dùng
        $db->execute("
            CREATE TABLE place_favorites (
                place_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (place_id, user_id),
                FOREIGN KEY (place_id) REFERENCES places(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 6. Lịch sử ghé thăm nhiều lần
        $db->execute("
            CREATE TABLE place_visits (
                id {$pk},
                place_id {$fkInt} NOT NULL,
                workspace_id {$fkInt} NOT NULL,
                visited_date DATE NOT NULL,
                visited_time TIME NULL,
                companions_text VARCHAR(255) NULL,
                cost_amount DECIMAL(15, 2) NULL,
                currency CHAR(3) NOT NULL DEFAULT 'VND',
                rating TINYINT UNSIGNED NULL,
                review TEXT NULL,
                notes TEXT NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (place_id) REFERENCES places(id) ON DELETE CASCADE,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_place_visits_place ON place_visits (place_id, visited_date)');

        // 7. Bộ lọc đã lưu
        $db->execute("
            CREATE TABLE saved_filters (
                id {$pk},
                user_id {$fkInt} NOT NULL,
                workspace_id {$fkInt} NULL,
                module VARCHAR(32) NOT NULL,
                name VARCHAR(120) NOT NULL,
                filter_json TEXT NOT NULL,
                is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_saved_filters_user ON saved_filters (user_id, module)');

        // Seed danh mục địa điểm hệ thống (dạng cây)
        $now = gmdate('Y-m-d H:i:s');
        $categoriesTree = [
            'Ăn uống' => ['#D97706', ['Nhà hàng', 'Quán ăn', 'Đồ ăn vặt', 'Quán cà phê', 'Trà sữa', 'Tiệm bánh', 'Buffet']],
            'Đi chơi' => ['#2563EB', ['Công viên', 'Khu vui chơi', 'Rạp chiếu phim', 'Trung tâm thương mại', 'Bảo tàng', 'Triển lãm', 'Thư viện']],
            'Du lịch' => ['#0891B2', ['Bãi biển', 'Địa điểm thiên nhiên', 'Di tích lịch sử', 'Địa điểm ngắm cảnh', 'Khu nghỉ dưỡng', 'Homestay']],
            'Hoạt động trải nghiệm' => ['#7C3AED', ['Workshop', 'Chụp ảnh', 'Làm đồ thủ công', 'Thể thao', 'Dã ngoại']],
            'Mua sắm' => ['#DB2777', []],
            'Địa điểm tổ chức sự kiện' => ['#059669', []],
            'Địa điểm khác' => ['#64748B', []],
        ];

        $order = 1;
        foreach ($categoriesTree as $parentName => [$color, $children]) {
            $db->execute(
                'INSERT INTO place_categories (workspace_id, parent_id, name, slug, color, sort_order, is_active, created_at, updated_at)
                 VALUES (NULL, NULL, :name, :slug, :color, :ord, 1, :c, :u)',
                ['name' => $parentName, 'slug' => Str::slug($parentName), 'color' => $color, 'ord' => $order++, 'c' => $now, 'u' => $now]
            );
            $parentId = $db->lastInsertId();
            $childOrder = 1;
            foreach ($children as $childName) {
                $db->execute(
                    'INSERT INTO place_categories (workspace_id, parent_id, name, slug, color, sort_order, is_active, created_at, updated_at)
                     VALUES (NULL, :pid, :name, :slug, :color, :ord, 1, :c, :u)',
                    ['pid' => $parentId, 'name' => $childName, 'slug' => Str::slug($childName), 'color' => $color, 'ord' => $childOrder++, 'c' => $now, 'u' => $now]
                );
            }
        }

        // Seed dữ liệu khu vực (có nguồn & phiên bản)
        $db->execute(
            'INSERT INTO regions (workspace_id, parent_id, name, normalized_name, region_type, official_code, source_name, data_version, is_private, created_at, updated_at)
             VALUES (NULL, NULL, :name, :norm, :type, :code, :src, :ver, 0, :c, :u)',
            ['name' => 'Việt Nam', 'norm' => 'viet nam', 'type' => 'country', 'code' => 'VN', 'src' => 'System Seed', 'ver' => '2026.1', 'c' => $now, 'u' => $now]
        );
        $vnId = $db->lastInsertId();

        $provinces = [
            'Hải Phòng' => ['31', ['Khu vực trung tâm', 'Lê Chân', 'Ngô Quyền', 'Hải An', 'Kiến An', 'Đồ Sơn', 'Thủy Nguyên', 'Cát Hải', 'Cát Bà']],
            'Hà Nội' => ['01', ['Hoàn Kiếm', 'Ba Đình', 'Tây Hồ', 'Cầu Giấy', 'Đống Đa']],
            'TP. Hồ Chí Minh' => ['79', ['Quận 1', 'Quận 3', 'Thủ Đức', 'Bình Thạnh', 'Phú Nhuận']],
            'Đà Nẵng' => ['48', ['Hải Châu', 'Sơn Trà', 'Ngũ Hành Sơn']],
        ];

        foreach ($provinces as $provName => [$code, $areas]) {
            $db->execute(
                'INSERT INTO regions (workspace_id, parent_id, name, normalized_name, region_type, official_code, source_name, data_version, is_private, created_at, updated_at)
                 VALUES (NULL, :pid, :name, :norm, :type, :code, :src, :ver, 0, :c, :u)',
                ['pid' => $vnId, 'name' => $provName, 'norm' => Str::normalizeVietnamese($provName), 'type' => 'province', 'code' => $code, 'src' => 'System Seed', 'ver' => '2026.1', 'c' => $now, 'u' => $now]
            );
            $provId = $db->lastInsertId();
            foreach ($areas as $areaName) {
                $db->execute(
                    'INSERT INTO regions (workspace_id, parent_id, name, normalized_name, region_type, official_code, source_name, data_version, is_private, created_at, updated_at)
                     VALUES (NULL, :pid, :name, :norm, :type, NULL, :src, :ver, 0, :c, :u)',
                    ['pid' => $provId, 'name' => $areaName, 'norm' => Str::normalizeVietnamese($areaName), 'type' => 'familiar_area', 'src' => 'System Seed', 'ver' => '2026.1', 'c' => $now, 'u' => $now]
                );
            }
        }
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS saved_filters');
        $db->execute('DROP TABLE IF EXISTS place_visits');
        $db->execute('DROP TABLE IF EXISTS place_favorites');
        $db->execute('DROP TABLE IF EXISTS places');
        $db->execute('DROP TABLE IF EXISTS regions');
        $db->execute('DROP TABLE IF EXISTS place_categories');
        $db->execute('DROP TABLE IF EXISTS media_attachments');
        $db->execute('DROP TABLE IF EXISTS media_files');
    },
];
