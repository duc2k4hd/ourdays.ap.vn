<?php

declare(strict_types=1);

namespace App\Modules\Place;

use App\Core\Request;
use App\Core\Response;
use App\Http\Requests\Validator;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use Throwable;

final class ApiPlaceController
{
    public function __construct(
        private readonly PlaceRepository $repo,
        private readonly PlaceService $service,
        private readonly AuthorizationService $authz
    ) {
    }

    public function index(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');

        $filters = [
            'workspace_id' => $request->query('workspace_id'),
            'q' => $request->query('q'),
            'province_id' => $request->query('province_id'),
            'area_id' => $request->query('area_id'),
            'category_id' => $request->query('category_id'),
            'visit_status' => $request->query('visit_status'),
            'business_status' => $request->query('business_status'),
            'price_range' => $request->query('price_range'),
            'min_rating' => $request->query('min_rating'),
            'favorite_only' => $request->query('favorite_only'),
            'never_visited' => $request->query('never_visited'),
            'bbox' => $request->query('bbox'),
            'sort' => $request->query('sort', 'updated_desc'),
        ];

        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));
        $res = $this->repo->searchForUser((int) $user['id'], $filters, $page, $perPage);

        return Response::api(
            success: true,
            message: 'OK',
            data: $res['items'],
            meta: [
                'pagination' => [
                    'page' => $res['page'],
                    'per_page' => $res['per_page'],
                    'total' => $res['total'],
                    'total_pages' => $res['total_pages'],
                ],
            ],
            requestId: $reqId
        );
    }

    public function store(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');

        $validator = Validator::make($request->allInput(), [
            'workspace_id' => ['required', 'int'],
            'name' => ['required', 'string', 'min:1', 'max:180'],
            'primary_category_id' => ['nullable', 'int'],
            'province_region_id' => ['nullable', 'int'],
            'area_region_id' => ['nullable', 'int'],
            'address_detail' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:24'],
            'longitude' => ['nullable', 'string', 'max:24'],
            'visit_status' => ['nullable', 'in:want_to_go,planned,visited,want_to_revisit,undecided'],
            'business_status' => ['nullable', 'in:open,temporarily_closed,permanently_closed,archived'],
            'visibility' => ['nullable', 'in:workspace,private'],
        ]);

        if ($validator->fails()) {
            return Response::api(false, 'Dữ liệu không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $reqId);
        }

        $data = $validator->validated();
        try {
            $created = $this->service->create($user, (int) $data['workspace_id'], $data, $request);
            return Response::api(true, 'Đã tạo địa điểm.', data: $created, status: 201, requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        } catch (Throwable $e) {
            return Response::api(false, $e->getMessage(), status: 400, requestId: $reqId);
        }
    }

    public function show(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);

        if ($place === null || !$this->authz->canResource($user, (int) $place['resource_id'], 'view')) {
            return Response::api(false, 'Không tìm thấy địa điểm.', status: 404, requestId: $reqId);
        }

        return Response::api(true, 'OK', data: $place, requestId: $reqId);
    }

    public function update(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);

        if ($place === null) {
            return Response::api(false, 'Không tìm thấy địa điểm.', status: 404, requestId: $reqId);
        }

        $validator = Validator::make($request->allInput(), [
            'name' => ['nullable', 'string', 'min:1', 'max:180'],
            'address_detail' => ['nullable', 'string', 'max:255'],
            'visit_status' => ['nullable', 'in:want_to_go,planned,visited,want_to_revisit,undecided'],
            'business_status' => ['nullable', 'in:open,temporarily_closed,permanently_closed,archived'],
            'personal_rating' => ['nullable', 'int'],
            'version' => ['nullable', 'int'],
        ]);

        if ($validator->fails()) {
            return Response::api(false, 'Dữ liệu không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $reqId);
        }

        try {
            $this->service->update($user, $place, $validator->validated(), $request);
            return Response::api(true, 'Đã cập nhật địa điểm.', requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        } catch (ConflictException $e) {
            return Response::api(false, $e->getMessage(), status: 409, requestId: $reqId);
        } catch (Throwable $e) {
            return Response::api(false, $e->getMessage(), status: 400, requestId: $reqId);
        }
    }

    public function destroy(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);

        if ($place === null) {
            return Response::api(false, 'Không tìm thấy địa điểm.', status: 404, requestId: $reqId);
        }

        try {
            $this->service->softDelete($user, $place, $request);
            return Response::api(true, 'Đã xóa địa điểm vào thùng rác.', requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        }
    }

    public function toggleFavorite(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);

        if ($place === null) {
            return Response::api(false, 'Không tìm thấy địa điểm.', status: 404, requestId: $reqId);
        }

        try {
            $isFav = $this->service->toggleFavorite($user, $place);
            return Response::api(true, $isFav ? 'Đã thêm vào yêu thích.' : 'Đã bỏ yêu thích.', data: ['is_favorite' => $isFav], requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        }
    }

    public function bulkUpdate(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');

        $ids = $request->input('ids', []);
        $changes = $request->input('changes', []);
        if (!is_array($ids) || !is_array($changes)) {
            return Response::api(false, 'Dữ liệu thao tác hàng loạt không hợp lệ.', status: 422, requestId: $reqId);
        }

        $cleanIds = array_values(array_filter($ids, static fn (mixed $v): bool => is_string($v) && $v !== ''));
        try {
            $count = $this->service->bulkUpdate($user, $cleanIds, $changes, $request);
            return Response::api(true, "Đã cập nhật {$count} địa điểm.", data: ['updated_count' => $count], requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        }
    }

    public function checkDuplicates(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $wsId = (int) $request->input('workspace_id', 0);
        $name = trim((string) $request->input('name', ''));

        if ($wsId <= 0 || !$this->authz->canWorkspace($user, $wsId, 'view')) {
            return Response::api(false, 'Không có quyền truy cập không gian này.', status: 403, requestId: $reqId);
        }

        $lat = $request->input('latitude');
        $lng = $request->input('longitude');
        $dups = $this->repo->findPotentialDuplicates(
            $wsId,
            $name,
            is_numeric($lat) ? (float) $lat : null,
            is_numeric($lng) ? (float) $lng : null,
            is_string($request->input('external_place_id')) ? (string) $request->input('external_place_id') : null
        );

        return Response::api(true, 'OK', data: $dups, requestId: $reqId);
    }

    public function parseMapsUrl(Request $request): Response
    {
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $url = trim((string) $request->input('url', ''));
        if ($url === '') {
            return Response::api(false, 'Vui lòng cung cấp link Google Maps.', status: 422, requestId: $reqId);
        }

        $parsed = \App\Support\GoogleMapsParser::extractCoordinates($url, true);
        if ($parsed === null) {
            return Response::api(false, 'Không trích xuất được tọa độ từ link Google Maps này.', status: 422, requestId: $reqId);
        }

        return Response::api(true, 'Đã lấy tọa độ thành công.', data: $parsed, requestId: $reqId);
    }
}
