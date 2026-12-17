<?php

declare(strict_types=1);

namespace App\Modules\Place;

use App\Contracts\MapProviderInterface;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use App\Modules\Media\MediaService;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\PublicShareService;
use Throwable;

final class PlaceController
{
    public function __construct(
        private readonly PlaceRepository $repo,
        private readonly PlaceService $service,
        private readonly MediaService $media,
        private readonly AuthorizationService $authz,
        private readonly MapProviderInterface $mapProvider,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config,
        private readonly ?PublicShareService $publicShare = null
    ) {
    }

    public function index(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $activeWorkspace = $request->attribute('active_workspace');
        $isAllMode = (bool) $request->attribute('is_all_workspaces', false);
        $workspaceId = (!$isAllMode && is_array($activeWorkspace)) ? (int) $activeWorkspace['id'] : null;

        $filters = [
            'workspace_id' => $workspaceId,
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
            'sort' => $request->query('sort', 'updated_desc'),
        ];

        $page = max(1, (int) $request->query('page', 1));
        $viewMode = (string) $request->query('view', (string) ($user['place_default_view'] ?? 'list'));
        if (!in_array($viewMode, ['list', 'compact', 'table', 'gallery', 'map', 'group_area', 'group_category'], true)) {
            $viewMode = 'list';
        }

        $result = $this->repo->searchForUser((int) $user['id'], $filters, $page, 25);

        $wsLabel = $isAllMode ? 'Tất cả không gian' : (string) ($activeWorkspace['name'] ?? 'Cá nhân');
        $html = $this->view->render('pages/places/index', [
            'pageTitle' => 'Địa điểm',
            'activeNav' => 'places',
            'breadcrumbs' => [
                ['label' => $wsLabel, 'url' => '/dashboard'],
                ['label' => 'Địa điểm', 'url' => null],
            ],
            'places' => $result['items'],
            'pagination' => $result,
            'filters' => $filters,
            'viewMode' => $viewMode,
            'categories' => $this->repo->listCategories($workspaceId),
            'provinces' => $this->repo->listRegions($workspaceId, 'province'),
            'areas' => $this->repo->listRegions($workspaceId, 'familiar_area'),
            'customZones' => $this->repo->listRegions($workspaceId, 'custom_zone'),
            'visitStatuses' => PlaceService::VISIT_STATUSES,
            'businessStatuses' => PlaceService::BUSINESS_STATUSES,
            'priceRanges' => PlaceService::PRICE_RANGES,
            'mapConfig' => $this->mapProvider->clientConfig(),
            'canCreate' => $workspaceId !== null ? $this->authz->canWorkspace($user, $workspaceId, 'create') : true,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function map(Request $request): Response
    {
        return Response::redirect('/places?view=map');
    }

    public function create(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $activeWorkspace = $request->attribute('active_workspace');
        $workspaceId = is_array($activeWorkspace) ? (int) $activeWorkspace['id'] : null;

        if ($workspaceId === null) {
            $workspaces = (array) $request->attribute('workspaces', []);
            $workspaceId = isset($workspaces[0]['id']) ? (int) $workspaces[0]['id'] : null;
        }

        if ($workspaceId === null || !$this->authz->canWorkspace($user, $workspaceId, 'create')) {
            return Response::html($this->view->render('errors/error', [
                'status' => 403,
                'title' => 'Không có quyền tạo địa điểm',
                'message' => 'Vai trò của bạn trong không gian này không có quyền thêm địa điểm mới.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 403);
        }

        $html = $this->view->render('pages/places/form', [
            'pageTitle' => 'Thêm địa điểm mới',
            'activeNav' => 'places',
            'breadcrumbs' => [
                ['label' => 'Địa điểm', 'url' => '/places'],
                ['label' => 'Thêm mới', 'url' => null],
            ],
            'place' => null,
            'categories' => $this->repo->listCategories($workspaceId),
            'provinces' => $this->repo->listRegions($workspaceId, 'province'),
            'areas' => $this->repo->listRegions($workspaceId, 'familiar_area'),
            'visitStatuses' => PlaceService::VISIT_STATUSES,
            'businessStatuses' => PlaceService::BUSINESS_STATUSES,
            'priceRanges' => PlaceService::PRICE_RANGES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function store(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $activeWorkspace = $request->attribute('active_workspace');
        $workspaces = (array) $request->attribute('workspaces', []);
        $workspaceId = is_array($activeWorkspace)
            ? (int) $activeWorkspace['id']
            : (isset($workspaces[0]['id']) ? (int) $workspaces[0]['id'] : 0);

        $validator = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:1', 'max:180'],
            'primary_category_id' => ['nullable', 'int'],
            'province_region_id' => ['nullable', 'int'],
            'area_region_id' => ['nullable', 'int'],
            'ward_name' => ['nullable', 'string', 'max:120'],
            'address_detail' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:24'],
            'longitude' => ['nullable', 'string', 'max:24'],
            'google_maps_url' => ['nullable', 'string', 'max:500'],
            'website_url' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:40'],
            'price_range' => ['nullable', 'in:free,budget,moderate,expensive,luxury'],
            'estimated_cost' => ['nullable', 'string', 'max:20'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'detailed_notes' => ['nullable', 'string', 'max:5000'],
            'personal_rating' => ['nullable', 'int'],
            'priority' => ['nullable', 'int'],
            'visit_status' => ['nullable', 'in:want_to_go,planned,visited,want_to_revisit,undecided'],
            'business_status' => ['nullable', 'in:open,temporarily_closed,permanently_closed,archived'],
            'planned_visit_date' => ['nullable', 'string', 'max:16'],
            'source_label' => ['nullable', 'string', 'max:120'],
            'tags_text' => ['nullable', 'string', 'max:255'],
            'visibility' => ['nullable', 'in:workspace,private'],
        ]);

        if ($validator->fails()) {
            $first = array_values($validator->errors())[0][0] ?? 'Dữ liệu địa điểm không hợp lệ.';
            $this->session->flash('error', $first);
            return Response::redirect('/places/create');
        }

        try {
            $created = $this->service->create($user, $workspaceId, $validator->validated(), $request);
            $mediaMsg = $this->handleUploadedPlaceMedia($user, (int) $created['workspace_id'], (int) $created['id'], (int) $created['resource_id'], null, $request);
            $this->session->flash('success', 'Đã lưu địa điểm mới.' . ($mediaMsg !== '' ? ' ' . $mediaMsg : ''));
            return Response::redirect('/places/' . $created['public_id']);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/places/create');
        }
    }

    public function show(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);

        if ($place === null || !$this->authz->canResource($user, (int) $place['resource_id'], 'view')) {
            return Response::html($this->view->render('errors/error', [
                'status' => 404,
                'title' => 'Không tìm thấy địa điểm',
                'message' => 'Địa điểm không tồn tại hoặc bạn không có quyền truy cập.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 404);
        }

        $directionsUrl = ($place['latitude'] !== null && $place['longitude'] !== null)
            ? $this->mapProvider->externalDirectionsUrl((float) $place['latitude'], (float) $place['longitude'], (string) $place['name'])
            : ($place['google_maps_url'] ?: null);

        $resourceId = (int) $place['resource_id'];
        $canShare = ((int) ($place['owner_id'] ?? $place['created_by'] ?? 0) === (int) $user['id'])
            || $this->authz->canResource($user, $resourceId, 'share');

        $html = $this->view->render('pages/places/show', [
            'pageTitle' => (string) $place['name'],
            'activeNav' => 'places',
            'breadcrumbs' => [
                ['label' => 'Địa điểm', 'url' => '/places'],
                ['label' => (string) $place['name'], 'url' => null],
            ],
            'place' => $place,
            'visits' => $this->repo->listVisits((int) $place['id']),
            'mediaList' => $this->repo->listMediaForResource($resourceId),
            'visitStatuses' => PlaceService::VISIT_STATUSES,
            'businessStatuses' => PlaceService::BUSINESS_STATUSES,
            'priceRanges' => PlaceService::PRICE_RANGES,
            'directionsUrl' => $directionsUrl,
            'canUpdate' => $this->authz->canResource($user, $resourceId, 'update'),
            'canDelete' => $this->authz->canResource($user, $resourceId, 'delete'),
            'canShare' => $canShare,
            'publicShareLink' => $canShare && $this->publicShare !== null ? $this->publicShare->getActiveLink($resourceId) : null,
            'sharedUsers' => $canShare && $this->publicShare !== null ? $this->publicShare->listSharedUsers($resourceId) : [],
            'appUrl' => rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/'),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function edit(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);

        if ($place === null || !$this->authz->canResource($user, (int) $place['resource_id'], 'update')) {
            return Response::html($this->view->render('errors/error', [
                'status' => 403,
                'title' => 'Không có quyền chỉnh sửa',
                'message' => 'Bạn không có quyền chỉnh sửa địa điểm này.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 403);
        }

        $wsId = (int) $place['workspace_id'];
        $html = $this->view->render('pages/places/form', [
            'pageTitle' => 'Chỉnh sửa — ' . $place['name'],
            'activeNav' => 'places',
            'breadcrumbs' => [
                ['label' => 'Địa điểm', 'url' => '/places'],
                ['label' => (string) $place['name'], 'url' => '/places/' . $place['public_id']],
                ['label' => 'Chỉnh sửa', 'url' => null],
            ],
            'place' => $place,
            'categories' => $this->repo->listCategories($wsId),
            'provinces' => $this->repo->listRegions($wsId, 'province'),
            'areas' => $this->repo->listRegions($wsId, 'familiar_area'),
            'visitStatuses' => PlaceService::VISIT_STATUSES,
            'businessStatuses' => PlaceService::BUSINESS_STATUSES,
            'priceRanges' => PlaceService::PRICE_RANGES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function update(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);
        if ($place === null) {
            return Response::redirect('/places');
        }

        $validator = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:1', 'max:180'],
            'primary_category_id' => ['nullable', 'int'],
            'province_region_id' => ['nullable', 'int'],
            'area_region_id' => ['nullable', 'int'],
            'ward_name' => ['nullable', 'string', 'max:120'],
            'address_detail' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:24'],
            'longitude' => ['nullable', 'string', 'max:24'],
            'google_maps_url' => ['nullable', 'string', 'max:500'],
            'website_url' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:40'],
            'price_range' => ['nullable', 'in:free,budget,moderate,expensive,luxury'],
            'estimated_cost' => ['nullable', 'string', 'max:20'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'detailed_notes' => ['nullable', 'string', 'max:5000'],
            'personal_rating' => ['nullable', 'int'],
            'priority' => ['nullable', 'int'],
            'visit_status' => ['nullable', 'in:want_to_go,planned,visited,want_to_revisit,undecided'],
            'business_status' => ['nullable', 'in:open,temporarily_closed,permanently_closed,archived'],
            'planned_visit_date' => ['nullable', 'string', 'max:16'],
            'source_label' => ['nullable', 'string', 'max:120'],
            'version' => ['nullable', 'int'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Dữ liệu cập nhật không hợp lệ.');
            return Response::redirect('/places/' . $place['public_id'] . '/edit');
        }

        try {
            $this->service->update($user, $place, $validator->validated(), $request);
            $mediaMsg = $this->handleUploadedPlaceMedia(
                $user,
                (int) $place['workspace_id'],
                (int) $place['id'],
                (int) $place['resource_id'],
                !empty($place['cover_media_id']) ? (int) $place['cover_media_id'] : null,
                $request
            );
            $this->session->flash('success', 'Đã cập nhật địa điểm.' . ($mediaMsg !== '' ? ' ' . $mediaMsg : ''));
            return Response::redirect('/places/' . $place['public_id']);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/places/' . $place['public_id'] . '/edit');
        }
    }

    public function delete(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);
        if ($place === null) {
            return Response::redirect('/places');
        }

        try {
            $this->service->softDelete($user, $place, $request);
            $this->session->flash('success', 'Đã chuyển địa điểm vào thùng rác.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/places');
    }

    public function addVisit(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);
        if ($place === null) {
            return Response::redirect('/places');
        }

        $validator = Validator::make($request->allInput(), [
            'visited_date' => ['required', 'string', 'max:16'],
            'visited_time' => ['nullable', 'string', 'max:10'],
            'companions_text' => ['nullable', 'string', 'max:255'],
            'cost_amount' => ['nullable', 'string', 'max:20'],
            'rating' => ['nullable', 'int'],
            'review' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Vui lòng nhập ngày ghé thăm hợp lệ.');
            return Response::redirect('/places/' . $place['public_id']);
        }

        try {
            $this->service->addVisit($user, $place, $validator->validated(), $request);
            $this->session->flash('success', 'Đã ghi nhận lịch sử ghé thăm.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/places/' . $place['public_id']);
    }

    public function uploadPhoto(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $place = $this->repo->findByPublicId((string) ($params['id'] ?? ''), (int) $user['id']);
        if ($place === null) {
            return Response::redirect('/places');
        }

        $files = $request->files();
        $fileBag = $files['media'] ?? $files['photo'] ?? null;
        if (!is_array($fileBag)) {
            $this->session->flash('error', 'Vui lòng chọn ít nhất một ảnh hoặc video để tải lên.');
            return Response::redirect('/places/' . $place['public_id']);
        }

        try {
            $res = $this->media->uploadMultipleForResource(
                $user,
                (int) $place['workspace_id'],
                (int) $place['resource_id'],
                $fileBag,
                'gallery',
                $request
            );

            $uploadedCount = count($res['uploaded']);
            if ($uploadedCount > 0 && empty($place['cover_media_id'])) {
                foreach ($res['uploaded'] as $item) {
                    if (empty($item['is_video'])) {
                        $this->service->setCoverMedia((int) $place['id'], (int) $item['id']);
                        break;
                    }
                }
            }

            if ($uploadedCount > 0 && $res['errors'] === []) {
                $this->session->flash('success', "Đã tải lên {$uploadedCount} ảnh/video an toàn.");
            } elseif ($uploadedCount > 0) {
                $this->session->flash('success', "Đã tải lên {$uploadedCount} tệp. Một số tệp lỗi: " . implode('; ', $res['errors']));
            } else {
                $this->session->flash('error', $res['errors'] !== [] ? implode('; ', $res['errors']) : 'Không có tệp hợp lệ nào được tải lên.');
            }
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/places/' . $place['public_id']);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function handleUploadedPlaceMedia(
        array $user,
        int $workspaceId,
        int $placeId,
        int $resourceId,
        ?int $currentCoverId,
        Request $request
    ): string {
        $files = $request->files();
        $fileBag = $files['media'] ?? $files['photo'] ?? null;
        if (!is_array($fileBag)) {
            return '';
        }

        $res = $this->media->uploadMultipleForResource($user, $workspaceId, $resourceId, $fileBag, 'gallery', $request);
        $uploadedCount = count($res['uploaded']);
        if ($uploadedCount > 0 && $currentCoverId === null) {
            foreach ($res['uploaded'] as $item) {
                if (empty($item['is_video'])) {
                    $this->service->setCoverMedia($placeId, (int) $item['id']);
                    break;
                }
            }
        }

        if ($uploadedCount === 0 && $res['errors'] === []) {
            return '';
        }
        $msg = $uploadedCount > 0 ? "Đã đính kèm {$uploadedCount} ảnh/video." : '';
        if ($res['errors'] !== []) {
            $msg .= ' Lỗi tệp: ' . implode('; ', $res['errors']);
        }
        return trim($msg);
    }
}
