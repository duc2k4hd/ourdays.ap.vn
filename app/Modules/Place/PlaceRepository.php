<?php

declare(strict_types=1);

namespace App\Modules\Place;

use App\Core\Database;
use App\Support\Str;

final class PlaceRepository
{
    private const SORT_ALLOWLIST = [
        'updated_desc' => 'p.updated_at DESC, p.id DESC',
        'created_desc' => 'p.created_at DESC, p.id DESC',
        'name_asc' => 'p.normalized_name ASC, p.id ASC',
        'rating_desc' => 'COALESCE(p.personal_rating, 0) DESC, p.updated_at DESC',
        'priority_desc' => 'p.priority DESC, p.updated_at DESC',
        'last_visited_desc' => 'p.last_visited_at DESC, p.updated_at DESC',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Tìm kiếm & lọc địa điểm theo phạm vi quyền thực tế của người dùng (Deny by Default).
     *
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function searchForUser(int $userId, array $filters, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $now = gmdate('Y-m-d H:i:s');

        $where = [
            'p.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            "w.status = 'active'",
            '(
                (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :auth_uid_1))
                OR rp.id IS NOT NULL
            )',
        ];
        $params = [
            'auth_uid_1' => $userId,
            'auth_uid_2' => $userId,
            'auth_uid_3' => $userId,
            'auth_uid_4' => $userId,
            'now_rp' => $now,
        ];

        if (!empty($filters['workspace_id'])) {
            $where[] = 'p.workspace_id = :ws_id';
            $params['ws_id'] = (int) $filters['workspace_id'];
        }

        if (!empty($filters['q']) && is_string($filters['q'])) {
            $normQ = Str::normalizeVietnamese($filters['q']);
            if ($normQ !== '') {
                $where[] = '(p.normalized_name LIKE :q1 OR p.normalized_address LIKE :q2 OR p.tags_text LIKE :q3)';
                $like = '%' . $normQ . '%';
                $params['q1'] = $like;
                $params['q2'] = $like;
                $params['q3'] = $like;
            }
        }

        if (!empty($filters['province_id'])) {
            $where[] = 'p.province_region_id = :prov_id';
            $params['prov_id'] = (int) $filters['province_id'];
        }

        if (!empty($filters['area_id'])) {
            $where[] = 'p.area_region_id = :area_id';
            $params['area_id'] = (int) $filters['area_id'];
        }

        if (!empty($filters['category_id'])) {
            $where[] = '(p.primary_category_id = :cat1 OR p.secondary_category_id = :cat2 OR c1.parent_id = :cat3)';
            $catId = (int) $filters['category_id'];
            $params['cat1'] = $catId;
            $params['cat2'] = $catId;
            $params['cat3'] = $catId;
        }

        if (!empty($filters['visit_status']) && is_string($filters['visit_status'])) {
            $where[] = 'p.visit_status = :vstatus';
            $params['vstatus'] = $filters['visit_status'];
        }

        if (!empty($filters['business_status']) && is_string($filters['business_status'])) {
            $where[] = 'p.business_status = :bstatus';
            $params['bstatus'] = $filters['business_status'];
        }

        if (!empty($filters['price_range']) && is_string($filters['price_range'])) {
            $where[] = 'p.price_range = :price';
            $params['price'] = $filters['price_range'];
        }

        if (!empty($filters['min_rating'])) {
            $where[] = 'p.personal_rating >= :min_rating';
            $params['min_rating'] = (int) $filters['min_rating'];
        }

        if (!empty($filters['favorite_only'])) {
            $where[] = 'pf.user_id IS NOT NULL';
        }

        if (!empty($filters['never_visited'])) {
            $where[] = 'p.visit_count = 0';
        }

        if (!empty($filters['has_image'])) {
            $where[] = 'p.cover_media_id IS NOT NULL';
        }

        if (!empty($filters['has_notes'])) {
            $where[] = "(p.detailed_notes IS NOT NULL AND p.detailed_notes <> '')";
        }

        // Lọc theo khung nhìn bản đồ (bounding box: south,west,north,east)
        if (!empty($filters['bbox']) && is_string($filters['bbox'])) {
            $parts = array_map('trim', explode(',', $filters['bbox']));
            if (count($parts) === 4 && is_numeric($parts[0]) && is_numeric($parts[1]) && is_numeric($parts[2]) && is_numeric($parts[3])) {
                $where[] = '(p.latitude BETWEEN :lat_min AND :lat_max AND p.longitude BETWEEN :lng_min AND :lng_max)';
                $params['lat_min'] = (float) $parts[0];
                $params['lat_max'] = (float) $parts[2];
                $params['lng_min'] = (float) $parts[1];
                $params['lng_max'] = (float) $parts[3];
            }
        }

        $baseFrom = "
            FROM places p
            INNER JOIN resources r ON r.id = p.resource_id
            INNER JOIN workspaces w ON w.id = p.workspace_id
            LEFT JOIN workspace_members wm ON wm.workspace_id = p.workspace_id AND wm.user_id = :auth_uid_2 AND wm.status = 'active'
            LEFT JOIN resource_permissions rp ON rp.resource_id = p.resource_id AND rp.user_id = :auth_uid_3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
            LEFT JOIN place_categories c1 ON c1.id = p.primary_category_id
            LEFT JOIN regions reg_prov ON reg_prov.id = p.province_region_id
            LEFT JOIN regions reg_area ON reg_area.id = p.area_region_id
            LEFT JOIN place_favorites pf ON pf.place_id = p.id AND pf.user_id = :auth_uid_4
            LEFT JOIN media_files mf ON mf.id = p.cover_media_id AND mf.deleted_at IS NULL
        ";

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countRow = $this->db->fetchOne('SELECT COUNT(DISTINCT p.id) AS cnt' . $baseFrom . $whereSql, $params);
        $total = (int) ($countRow['cnt'] ?? 0);

        $sortKey = is_string($filters['sort'] ?? null) ? $filters['sort'] : 'updated_desc';
        $orderBy = self::SORT_ALLOWLIST[$sortKey] ?? self::SORT_ALLOWLIST['updated_desc'];

        $sql = "
            SELECT DISTINCT
                p.id, p.resource_id, p.workspace_id, p.created_by, p.name, p.slug,
                p.primary_category_id, p.province_region_id, p.area_region_id,
                p.address_detail, p.latitude, p.longitude, p.google_maps_url,
                p.price_range, p.estimated_cost, p.currency, p.short_description,
                p.personal_rating, p.priority, p.visit_status, p.business_status,
                p.planned_visit_date, p.last_visited_at, p.visit_count, p.tags_text,
                p.version, p.created_at, p.updated_at,
                r.public_id, r.visibility,
                w.name AS workspace_name,
                c1.name AS category_name, c1.color AS category_color,
                reg_prov.name AS province_name,
                reg_area.name AS area_name,
                CASE WHEN pf.user_id IS NOT NULL THEN 1 ELSE 0 END AS is_favorite,
                mf.public_id AS cover_media_public_id
            {$baseFrom}
            {$whereSql}
            ORDER BY {$orderBy}
            LIMIT {$perPage} OFFSET {$offset}
        ";

        $items = $this->db->fetchAll($sql, $params);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByPublicId(string $publicId, int $userId): ?array
    {
        return $this->db->fetchOne(
            'SELECT p.*, r.public_id, r.owner_id, r.visibility,
                    w.name AS workspace_name, w.public_id AS workspace_public_id,
                    c1.name AS category_name, c1.color AS category_color,
                    reg_prov.name AS province_name, reg_area.name AS area_name,
                    CASE WHEN pf.user_id IS NOT NULL THEN 1 ELSE 0 END AS is_favorite,
                    mf.public_id AS cover_media_public_id
             FROM places p
             INNER JOIN resources r ON r.id = p.resource_id
             INNER JOIN workspaces w ON w.id = p.workspace_id
             LEFT JOIN place_categories c1 ON c1.id = p.primary_category_id
             LEFT JOIN regions reg_prov ON reg_prov.id = p.province_region_id
             LEFT JOIN regions reg_area ON reg_area.id = p.area_region_id
             LEFT JOIN place_favorites pf ON pf.place_id = p.id AND pf.user_id = :uid
             LEFT JOIN media_files mf ON mf.id = p.cover_media_id AND mf.deleted_at IS NULL
             WHERE r.public_id = :pub AND p.deleted_at IS NULL AND r.deleted_at IS NULL
             LIMIT 1',
            ['pub' => $publicId, 'uid' => $userId]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCategories(?int $workspaceId = null): array
    {
        if ($workspaceId !== null) {
            return $this->db->fetchAll(
                'SELECT id, workspace_id, parent_id, name, slug, color, sort_order
                 FROM place_categories
                 WHERE is_active = 1 AND (workspace_id IS NULL OR workspace_id = :wid)
                 ORDER BY CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END, sort_order ASC, name ASC',
                ['wid' => $workspaceId]
            );
        }

        return $this->db->fetchAll(
            'SELECT id, workspace_id, parent_id, name, slug, color, sort_order
             FROM place_categories
             WHERE is_active = 1 AND workspace_id IS NULL
             ORDER BY CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END, sort_order ASC, name ASC'
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRegions(?int $workspaceId = null, ?string $type = null): array
    {
        $where = ['(workspace_id IS NULL OR workspace_id = :wid)'];
        $params = ['wid' => $workspaceId ?? 0];

        if ($type !== null) {
            $where[] = 'region_type = :rtype';
            $params['rtype'] = $type;
        }

        return $this->db->fetchAll(
            'SELECT id, workspace_id, parent_id, name, region_type, is_private
             FROM regions
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY region_type ASC, name ASC',
            $params
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listVisits(int $placeId): array
    {
        return $this->db->fetchAll(
            'SELECT v.*, u.display_name AS created_by_name
             FROM place_visits v
             INNER JOIN users u ON u.id = v.created_by
             WHERE v.place_id = :pid
             ORDER BY v.visited_date DESC, v.id DESC',
            ['pid' => $placeId]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listMediaForResource(int $resourceId): array
    {
        return $this->db->fetchAll(
            'SELECT mf.id, mf.public_id, mf.original_name, mf.mime_type, mf.width, mf.height, ma.attachment_role
             FROM media_attachments ma
             INNER JOIN media_files mf ON mf.id = ma.media_id
             WHERE ma.resource_id = :rid AND mf.deleted_at IS NULL
             ORDER BY ma.sort_order ASC, mf.id DESC',
            ['rid' => $resourceId]
        );
    }

    /**
     * Phát hiện địa điểm có khả năng trùng lặp trong cùng workspace.
     *
     * @return list<array<string, mixed>>
     */
    public function findPotentialDuplicates(int $workspaceId, string $name, ?float $lat = null, ?float $lng = null, ?string $externalId = null): array
    {
        $norm = Str::normalizeVietnamese($name);
        $conditions = ['p.normalized_name = :norm'];
        $params = ['wid' => $workspaceId, 'norm' => $norm];

        if ($externalId !== null && trim($externalId) !== '') {
            $conditions[] = 'p.external_place_id = :ext_id';
            $params['ext_id'] = trim($externalId);
        }

        if ($lat !== null && $lng !== null) {
            // Bán kính ~150m (~0.0015 độ)
            $conditions[] = '(p.latitude BETWEEN :lat1 AND :lat2 AND p.longitude BETWEEN :lng1 AND :lng2)';
            $params['lat1'] = $lat - 0.0015;
            $params['lat2'] = $lat + 0.0015;
            $params['lng1'] = $lng - 0.0015;
            $params['lng2'] = $lng + 0.0015;
        }

        return $this->db->fetchAll(
            'SELECT p.id, r.public_id, p.name, p.address_detail, p.visit_status
             FROM places p
             INNER JOIN resources r ON r.id = p.resource_id
             WHERE p.workspace_id = :wid AND p.deleted_at IS NULL AND (' . implode(' OR ', $conditions) . ')
             LIMIT 10',
            $params
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSavedFilters(int $userId, ?int $workspaceId = null): array
    {
        return $this->db->fetchAll(
            'SELECT id, name, filter_json, is_pinned
             FROM saved_filters
             WHERE user_id = :uid AND module = :mod AND (workspace_id IS NULL OR workspace_id = :wid)
             ORDER BY is_pinned DESC, id DESC',
            ['uid' => $userId, 'mod' => 'places', 'wid' => $workspaceId ?? 0]
        );
    }
}
