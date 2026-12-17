<?php

declare(strict_types=1);

namespace App\Modules\Place;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Str;
use RuntimeException;

final class PlaceService
{
    public const VISIT_STATUSES = [
        'want_to_go' => 'Muốn đi',
        'planned' => 'Đã lên kế hoạch',
        'visited' => 'Đã đi',
        'want_to_revisit' => 'Muốn quay lại',
        'undecided' => 'Chưa xác định',
    ];

    public const BUSINESS_STATUSES = [
        'open' => 'Đang hoạt động',
        'temporarily_closed' => 'Tạm đóng cửa',
        'permanently_closed' => 'Ngừng hoạt động',
        'archived' => 'Đã lưu trữ',
    ];

    public const PRICE_RANGES = [
        'free' => 'Miễn phí',
        'budget' => 'Tiết kiệm',
        'moderate' => 'Vừa phải',
        'expensive' => 'Cao cấp',
        'luxury' => 'Sang trọng',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly PlaceRepository $repo,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Tạo địa điểm mới (chỉ yêu cầu trường tên; các trường khác cho phép bổ sung sau).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo địa điểm trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $name = trim((string) $input['name']);
        $normName = Str::normalizeVietnamese($name);
        $slug = Str::slug($name) ?: 'dia-diem';
        $address = isset($input['address_detail']) ? trim((string) $input['address_detail']) : null;
        $normAddr = $address !== null && $address !== '' ? Str::normalizeVietnamese($address) : null;
        $rawVis = (string) ($input['visibility'] ?? 'workspace');
        $visibility = in_array($rawVis, ['workspace', 'private'], true) ? $rawVis : 'workspace';
        $now = gmdate('Y-m-d H:i:s');

        $gmapUrl = $this->sanitizeHttpUrl($input['google_maps_url'] ?? null);
        $lat = isset($input['latitude']) && $input['latitude'] !== '' ? (float) $input['latitude'] : null;
        $lng = isset($input['longitude']) && $input['longitude'] !== '' ? (float) $input['longitude'] : null;
        if (($lat === null || $lng === null) && $gmapUrl !== null) {
            $parsed = \App\Support\GoogleMapsParser::extractCoordinates($gmapUrl, true);
            if ($parsed !== null) {
                $lat = $parsed['latitude'];
                $lng = $parsed['longitude'];
            }
        }
        $input['latitude'] = $lat;
        $input['longitude'] = $lng;
        $input['google_maps_url'] = $gmapUrl;

        $result = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $name, $normName, $slug, $address, $normAddr, $visibility, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'place', $visibility, $name);

            $db->execute(
                'INSERT INTO places (
                    resource_id, workspace_id, created_by, name, normalized_name, slug,
                    primary_category_id, province_region_id, area_region_id, ward_name,
                    address_detail, normalized_address, latitude, longitude, google_maps_url,
                    website_url, phone, price_range, estimated_cost, currency,
                    short_description, detailed_notes, personal_rating, priority,
                    visit_status, business_status, planned_visit_date, source_label, tags_text,
                    version, created_at, updated_at
                 ) VALUES (
                    :rid, :wid, :uid, :name, :nname, :slug,
                    :cat, :prov, :area, :ward,
                    :addr, :naddr, :lat, :lng, :gmap,
                    :web, :phone, :price, :cost, :curr,
                    :short_desc, :notes, :rating, :prio,
                    :vstatus, :bstatus, :planned, :source, :tags,
                    1, :created, :updated
                 )',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'uid' => $actorId,
                    'name' => $name,
                    'nname' => $normName,
                    'slug' => $slug,
                    'cat' => !empty($input['primary_category_id']) ? (int) $input['primary_category_id'] : null,
                    'prov' => !empty($input['province_region_id']) ? (int) $input['province_region_id'] : null,
                    'area' => !empty($input['area_region_id']) ? (int) $input['area_region_id'] : null,
                    'ward' => !empty($input['ward_name']) ? trim((string) $input['ward_name']) : null,
                    'addr' => $address ?: null,
                    'naddr' => $normAddr,
                    'lat' => isset($input['latitude']) && $input['latitude'] !== '' ? (float) $input['latitude'] : null,
                    'lng' => isset($input['longitude']) && $input['longitude'] !== '' ? (float) $input['longitude'] : null,
                    'gmap' => $this->sanitizeHttpUrl($input['google_maps_url'] ?? null),
                    'web' => $this->sanitizeHttpUrl($input['website_url'] ?? null),
                    'phone' => !empty($input['phone']) ? trim((string) $input['phone']) : null,
                    'price' => !empty($input['price_range']) && isset(self::PRICE_RANGES[$input['price_range']]) ? $input['price_range'] : null,
                    'cost' => isset($input['estimated_cost']) && $input['estimated_cost'] !== '' ? number_format((float) $input['estimated_cost'], 2, '.', '') : null,
                    'curr' => 'VND',
                    'short_desc' => !empty($input['short_description']) ? trim((string) $input['short_description']) : null,
                    'notes' => !empty($input['detailed_notes']) ? trim((string) $input['detailed_notes']) : null,
                    'rating' => !empty($input['personal_rating']) ? max(1, min(5, (int) $input['personal_rating'])) : null,
                    'prio' => !empty($input['priority']) ? max(1, min(3, (int) $input['priority'])) : 2,
                    'vstatus' => !empty($input['visit_status']) && isset(self::VISIT_STATUSES[$input['visit_status']]) ? $input['visit_status'] : 'want_to_go',
                    'bstatus' => !empty($input['business_status']) && isset(self::BUSINESS_STATUSES[$input['business_status']]) ? $input['business_status'] : 'open',
                    'planned' => !empty($input['planned_visit_date']) ? (string) $input['planned_visit_date'] : null,
                    'source' => !empty($input['source_label']) ? trim((string) $input['source_label']) : null,
                    'tags' => !empty($input['tags_text']) ? Str::normalizeVietnamese((string) $input['tags_text']) : null,
                    'created' => $now,
                    'updated' => $now,
                ]
            );

            $placeId = $db->lastInsertId();
            $resRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return ['id' => $placeId, 'resource_id' => $resourceId, 'public_id' => (string) ($resRow['public_id'] ?? '')];
        });

        $this->audit->log($actorId, 'place.created', 'place', $result['resource_id'], $workspaceId, 'success', $request, ['name' => $name]);

        return (array) $this->repo->findByPublicId($result['public_id'], $actorId);
    }

    /**
     * Cập nhật địa điểm có kiểm tra quyền và Optimistic Locking.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     */
    public function update(array $actor, array $place, array $input, ?Request $request = null): void
    {
        $resourceId = (int) $place['resource_id'];
        if (!$this->authz->canResource($actor, $resourceId, 'update')) {
            throw new AuthorizationException('Bạn không có quyền chỉnh sửa địa điểm này.');
        }

        if (isset($input['version']) && (int) $input['version'] !== (int) $place['version']) {
            throw new ConflictException('Địa điểm đã được cập nhật bởi phiên khác. Vui lòng tải lại trước khi lưu.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $sets = ['version = version + 1', 'updated_at = :updated_at'];
        $params = ['id' => (int) $place['id'], 'updated_at' => $now];

        if (isset($input['name']) && trim((string) $input['name']) !== '') {
            $name = trim((string) $input['name']);
            $sets[] = 'name = :name';
            $sets[] = 'normalized_name = :nname';
            $sets[] = 'slug = :slug';
            $params['name'] = $name;
            $params['nname'] = Str::normalizeVietnamese($name);
            $params['slug'] = Str::slug($name) ?: 'dia-diem';
        }

        if (array_key_exists('address_detail', $input)) {
            $addr = $input['address_detail'] !== null ? trim((string) $input['address_detail']) : null;
            $sets[] = 'address_detail = :addr';
            $sets[] = 'normalized_address = :naddr';
            $params['addr'] = $addr ?: null;
            $params['naddr'] = $addr ? Str::normalizeVietnamese($addr) : null;
        }

        $directMap = [
            'primary_category_id' => 'int',
            'province_region_id' => 'int',
            'area_region_id' => 'int',
            'ward_name' => 'str',
            'latitude' => 'float',
            'longitude' => 'float',
            'phone' => 'str',
            'short_description' => 'str',
            'detailed_notes' => 'str',
            'personal_rating' => 'int',
            'priority' => 'int',
            'visit_status' => 'str',
            'business_status' => 'str',
            'price_range' => 'str',
            'planned_visit_date' => 'str',
            'source_label' => 'str',
        ];

        // Nếu dán link Google Maps mà bỏ trống tọa độ -> tự động trích xuất tọa độ trên server
        $gmapInput = isset($input['google_maps_url']) ? $this->sanitizeHttpUrl($input['google_maps_url']) : null;
        $latBlank = !isset($input['latitude']) || $input['latitude'] === '' || $input['latitude'] === null;
        $lngBlank = !isset($input['longitude']) || $input['longitude'] === '' || $input['longitude'] === null;
        if ($gmapInput !== null && ($latBlank || $lngBlank)) {
            $parsed = \App\Support\GoogleMapsParser::extractCoordinates($gmapInput, true);
            if ($parsed !== null) {
                $input['latitude'] = $parsed['latitude'];
                $input['longitude'] = $parsed['longitude'];
            }
        }

        foreach ($directMap as $field => $type) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $val = $input[$field];
            if ($val === '' || $val === null) {
                $params[$field] = null;
            } else {
                $params[$field] = match ($type) {
                    'int' => (int) $val,
                    'float' => (float) $val,
                    default => trim((string) $val),
                };
            }
            $sets[] = "{$field} = :{$field}";
        }

        if (array_key_exists('google_maps_url', $input)) {
            $sets[] = 'google_maps_url = :gmap';
            $params['gmap'] = $this->sanitizeHttpUrl($input['google_maps_url']);
        }
        if (array_key_exists('website_url', $input)) {
            $sets[] = 'website_url = :web';
            $params['web'] = $this->sanitizeHttpUrl($input['website_url']);
        }
        if (array_key_exists('estimated_cost', $input)) {
            $sets[] = 'estimated_cost = :cost';
            $params['cost'] = ($input['estimated_cost'] !== '' && $input['estimated_cost'] !== null)
                ? number_format((float) $input['estimated_cost'], 2, '.', '')
                : null;
        }

        $this->db->transaction(function (Database $db) use ($sets, $params, $resourceId, $now): void {
            $db->execute('UPDATE places SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
            if (isset($params['name'])) {
                $db->execute('UPDATE resources SET title_snapshot = :t, updated_at = :u WHERE id = :rid', ['t' => $params['name'], 'u' => $now, 'rid' => $resourceId]);
            }
        });

        $this->audit->log((int) $actor['id'], 'place.updated', 'place', $resourceId, (int) $place['workspace_id'], 'success', $request);
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $place
     */
    public function softDelete(array $actor, array $place, ?Request $request = null): void
    {
        $resourceId = (int) $place['resource_id'];
        if (!$this->authz->canResource($actor, $resourceId, 'delete')) {
            throw new AuthorizationException('Bạn không có quyền xóa địa điểm này.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function (Database $db) use ($place, $resourceId, $now): void {
            $db->execute('UPDATE places SET deleted_at = :now, updated_at = :now WHERE id = :id', ['now' => $now, 'id' => (int) $place['id']]);
            $db->execute('UPDATE resources SET deleted_at = :now, updated_at = :now WHERE id = :rid', ['now' => $now, 'rid' => $resourceId]);
        });

        $this->audit->log((int) $actor['id'], 'place.deleted', 'place', $resourceId, (int) $place['workspace_id'], 'success', $request);
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $place
     */
    public function toggleFavorite(array $actor, array $place): bool
    {
        if (!$this->authz->canResource($actor, (int) $place['resource_id'], 'view')) {
            throw new AuthorizationException('Bạn không có quyền truy cập địa điểm này.');
        }

        $placeId = (int) $place['id'];
        $userId = (int) $actor['id'];
        $exists = $this->db->fetchOne(
            'SELECT place_id FROM place_favorites WHERE place_id = :pid AND user_id = :uid LIMIT 1',
            ['pid' => $placeId, 'uid' => $userId]
        );

        if ($exists !== null) {
            $this->db->execute('DELETE FROM place_favorites WHERE place_id = :pid AND user_id = :uid', ['pid' => $placeId, 'uid' => $userId]);
            return false;
        }

        $this->db->execute(
            'INSERT INTO place_favorites (place_id, user_id, created_at) VALUES (:pid, :uid, :now)',
            ['pid' => $placeId, 'uid' => $userId, 'now' => gmdate('Y-m-d H:i:s')]
        );
        return true;
    }

    /**
     * Ghi nhận một lần ghé thăm và tự động cập nhật visit_count + last_visited_at.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $place
     * @param array<string, mixed> $input
     */
    public function addVisit(array $actor, array $place, array $input, ?Request $request = null): int
    {
        $resourceId = (int) $place['resource_id'];
        if (!$this->authz->canResource($actor, $resourceId, 'update')) {
            throw new AuthorizationException('Bạn không có quyền thêm lịch sử ghé thăm cho địa điểm này.');
        }

        $placeId = (int) $place['id'];
        $workspaceId = (int) $place['workspace_id'];
        $now = gmdate('Y-m-d H:i:s');
        $visitedDate = (string) $input['visited_date'];

        $visitId = $this->db->transaction(function (Database $db) use ($placeId, $workspaceId, $actor, $visitedDate, $input, $now): int {
            $db->execute(
                'INSERT INTO place_visits (place_id, workspace_id, visited_date, visited_time, companions_text, cost_amount, currency, rating, review, notes, created_by, created_at, updated_at)
                 VALUES (:pid, :wid, :vdate, :vtime, :comp, :cost, :curr, :rating, :review, :notes, :uid, :c, :u)',
                [
                    'pid' => $placeId,
                    'wid' => $workspaceId,
                    'vdate' => $visitedDate,
                    'vtime' => !empty($input['visited_time']) ? (string) $input['visited_time'] : null,
                    'comp' => !empty($input['companions_text']) ? trim((string) $input['companions_text']) : null,
                    'cost' => isset($input['cost_amount']) && $input['cost_amount'] !== '' ? number_format((float) $input['cost_amount'], 2, '.', '') : null,
                    'curr' => 'VND',
                    'rating' => !empty($input['rating']) ? max(1, min(5, (int) $input['rating'])) : null,
                    'review' => !empty($input['review']) ? trim((string) $input['review']) : null,
                    'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => (int) $actor['id'],
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $vid = $db->lastInsertId();

            $stats = $db->fetchOne(
                'SELECT COUNT(*) AS cnt, MAX(visited_date) AS last_date FROM place_visits WHERE place_id = :pid',
                ['pid' => $placeId]
            );

            $db->execute(
                "UPDATE places
                 SET visit_count = :cnt,
                     last_visited_at = :last_date,
                     visit_status = CASE WHEN visit_status IN ('want_to_go', 'planned', 'undecided') THEN 'visited' ELSE visit_status END,
                     updated_at = :now
                 WHERE id = :pid",
                [
                    'cnt' => (int) ($stats['cnt'] ?? 1),
                    'last_date' => $stats['last_date'] ?? $visitedDate,
                    'now' => $now,
                    'pid' => $placeId,
                ]
            );

            return $vid;
        });

        $this->audit->log((int) $actor['id'], 'place.visit_added', 'place', $resourceId, $workspaceId, 'success', $request);
        return $visitId;
    }

    /**
     * Cập nhật hàng loạt có kiểm tra quyền trên TỪNG địa điểm một (chống vượt quyền bulk action).
     *
     * @param array<string, mixed> $actor
     * @param list<string> $publicIds
     * @param array<string, mixed> $changes
     */
    public function bulkUpdate(array $actor, array $publicIds, array $changes, ?Request $request = null): int
    {
        if ($publicIds === []) {
            return 0;
        }

        $actorId = (int) $actor['id'];
        $placesToUpdate = [];
        foreach (array_unique($publicIds) as $pubId) {
            $place = $this->repo->findByPublicId($pubId, $actorId);
            if ($place === null || !$this->authz->canResource($actor, (int) $place['resource_id'], 'update')) {
                throw new AuthorizationException('Thao tác hàng loạt bị từ chối vì chứa địa điểm bạn không có quyền chỉnh sửa.');
            }
            $placesToUpdate[] = $place;
        }

        $allowedBulk = array_intersect_key($changes, array_flip(['primary_category_id', 'visit_status', 'business_status']));
        if ($allowedBulk === []) {
            return 0;
        }

        $this->db->transaction(function () use ($actor, $placesToUpdate, $allowedBulk, $request): void {
            foreach ($placesToUpdate as $place) {
                $this->update($actor, $place, $allowedBulk, $request);
            }
        });

        return count($placesToUpdate);
    }

    public function setCoverMedia(int $placeId, int $mediaId): void
    {
        $this->db->execute(
            'UPDATE places SET cover_media_id = :mid, updated_at = :now WHERE id = :pid',
            ['mid' => $mediaId, 'now' => gmdate('Y-m-d H:i:s'), 'pid' => $placeId]
        );
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function createCustomCategory(array $actor, int $workspaceId, string $name, ?int $parentId = null, string $color = '#2563EB'): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo danh mục riêng trong không gian này.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO place_categories (workspace_id, parent_id, name, slug, color, sort_order, is_active, created_at, updated_at)
             VALUES (:wid, :pid, :name, :slug, :color, 99, 1, :c, :u)',
            ['wid' => $workspaceId, 'pid' => $parentId, 'name' => trim($name), 'slug' => Str::slug($name), 'color' => $color, 'c' => $now, 'u' => $now]
        );
        return $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function createCustomRegion(array $actor, int $workspaceId, string $name, ?int $parentId = null): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo khu vực riêng.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO regions (workspace_id, parent_id, name, normalized_name, region_type, is_private, created_at, updated_at)
             VALUES (:wid, :pid, :name, :norm, :type, 1, :c, :u)',
            ['wid' => $workspaceId, 'pid' => $parentId, 'name' => trim($name), 'norm' => Str::normalizeVietnamese($name), 'type' => 'custom_zone', 'c' => $now, 'u' => $now]
        );
        return $this->db->lastInsertId();
    }

    private function sanitizeHttpUrl(mixed $url): ?string
    {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }
        $trimmed = trim($url);
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('URL chỉ chấp nhận giao thức http:// hoặc https://.');
        }
        return mb_substr($trimmed, 0, 500, 'UTF-8');
    }
}
