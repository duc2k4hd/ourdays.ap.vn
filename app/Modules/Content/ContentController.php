<?php

declare(strict_types=1);

namespace App\Modules\Content;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use App\Modules\Media\MediaService;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\PublicShareService;
use App\Modules\Workspace\WorkspaceRepository;
use Throwable;

final class ContentController
{
    public function __construct(
        private readonly ContentService $content,
        private readonly WorkspaceRepository $workspaces,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config,
        private readonly ?AuthorizationService $authz = null,
        private readonly ?PublicShareService $publicShare = null,
        private readonly ?MediaService $media = null
    ) {
    }

    private function targetWorkspaceId(Request $request): int
    {
        $active = $request->attribute('active_workspace');
        if (is_array($active) && isset($active['id'])) {
            return (int) $active['id'];
        }
        $list = (array) $request->attribute('workspaces', []);
        return isset($list[0]['id']) ? (int) $list[0]['id'] : 0;
    }

    private function filterWorkspaceId(Request $request): ?int
    {
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $active = $request->attribute('active_workspace');
        return (!$isAll && is_array($active)) ? (int) $active['id'] : null;
    }

    public function memories(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $wsId = $this->filterWorkspaceId($request);
        $html = $this->view->render('pages/memories/index', [
            'pageTitle' => 'Nhật ký & Kỷ niệm',
            'activeNav' => 'memories',
            'breadcrumbs' => [['label' => 'Nhật ký', 'url' => null]],
            'memories' => $this->content->listMemories((int) $user['id'], $wsId),
            'onThisDay' => $this->content->listMemories((int) $user['id'], $wsId, true),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeMemory(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'memory_date' => ['required', 'string', 'max:16'],
            'content' => ['nullable', 'string', 'max:10000'],
            'mood' => ['nullable', 'string', 'max:32'],
            'location_text' => ['nullable', 'string', 'max:180'],
            'visibility' => ['nullable', 'in:private,workspace'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tiêu đề và ngày kỷ niệm.');
            return Response::redirect('/memories');
        }
        try {
            $this->content->createMemory($user, $this->targetWorkspaceId($request), $v->validated(), $request);
            $this->session->flash('success', 'Đã lưu kỷ niệm mới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/memories');
    }

    public function showMemory(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $memory = $this->content->findMemoryByPublicId((string) ($params['id'] ?? ''));

        if ($memory === null || ($this->authz !== null && !$this->authz->canResource($user, (int) $memory['resource_id'], 'view'))) {
            return Response::html($this->view->render('errors/error', [
                'status' => 404,
                'title' => 'Không tìm thấy kỷ niệm',
                'message' => 'Kỷ niệm không tồn tại hoặc bạn không có quyền xem.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 404);
        }

        $resourceId = (int) $memory['resource_id'];
        $canShare = ((int) ($memory['owner_id'] ?? 0) === (int) $user['id'])
            || ($this->authz !== null && $this->authz->canResource($user, $resourceId, 'share'));
        $canUpdate = $this->authz !== null && $this->authz->canResource($user, $resourceId, 'update');

        $html = $this->view->render('pages/memories/show', [
            'pageTitle' => (string) $memory['title'],
            'activeNav' => 'memories',
            'breadcrumbs' => [
                ['label' => 'Nhật ký & Kỷ niệm', 'url' => '/memories'],
                ['label' => (string) $memory['title'], 'url' => null],
            ],
            'memory' => $memory,
            'mediaList' => $this->content->listMediaForResource($resourceId),
            'canUpdate' => $canUpdate,
            'canShare' => $canShare,
            'publicShareLink' => $canShare && $this->publicShare !== null ? $this->publicShare->getActiveLink($resourceId) : null,
            'sharedUsers' => $canShare && $this->publicShare !== null ? $this->publicShare->listSharedUsers($resourceId) : [],
            'appUrl' => rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/'),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function uploadMemoryMedia(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $memory = $this->content->findMemoryByPublicId((string) ($params['id'] ?? ''));
        if ($memory === null) {
            return Response::redirect('/memories');
        }

        $files = $request->files();
        $fileBag = $files['media'] ?? null;
        if (!is_array($fileBag) || $this->media === null) {
            $this->session->flash('error', 'Vui lòng chọn ảnh hoặc video để tải lên.');
            return Response::redirect('/memories/' . $memory['public_id']);
        }

        try {
            $res = $this->media->uploadMultipleForResource($user, (int) $memory['workspace_id'], (int) $memory['resource_id'], $fileBag, 'gallery', $request);
            $cnt = count($res['uploaded']);
            if ($cnt > 0) {
                $this->session->flash('success', "Đã tải lên {$cnt} ảnh/video cho kỷ niệm.");
            } else {
                $this->session->flash('error', $res['errors'] !== [] ? implode('; ', $res['errors']) : 'Tải tệp thất bại.');
            }
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/memories/' . $memory['public_id']);
    }

    public function notes(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/notes/index', [
            'pageTitle' => 'Ghi chú',
            'activeNav' => 'notes',
            'breadcrumbs' => [['label' => 'Ghi chú', 'url' => null]],
            'notes' => $this->content->listNotes((int) $user['id'], $this->filterWorkspaceId($request)),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeNote(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'content_markdown' => ['nullable', 'string', 'max:100000'],
            'folder_name' => ['nullable', 'string', 'max:80'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tiêu đề ghi chú.');
            return Response::redirect('/notes');
        }
        try {
            $data = $v->validated();
            $data['content_markdown'] = \App\Support\SafeRichHtml::sanitize((string) ($data['content_markdown'] ?? ''));
            $created = $this->content->createNote($user, $this->targetWorkspaceId($request), $data, $request);
            $this->session->flash('success', 'Đã lưu ghi chú mới.');
            return Response::redirect('/notes/' . $created['public_id']);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/notes');
    }

    public function showNote(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $note = $this->content->findNoteByPublicId((string) ($params['id'] ?? ''));
        if ($note === null || ($this->authz !== null && !$this->authz->canResource($user, (int) $note['resource_id'], 'view'))) {
            return Response::html($this->view->render('errors/error', [
                'status' => 404,
                'title' => 'Không tìm thấy ghi chú',
                'message' => 'Ghi chú không tồn tại hoặc bạn không có quyền xem.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 404);
        }

        $html = $this->view->render('pages/notes/show', [
            'pageTitle' => (string) $note['title'],
            'activeNav' => 'notes',
            'breadcrumbs' => [
                ['label' => 'Ghi chú', 'url' => '/notes'],
                ['label' => (string) $note['title'], 'url' => null],
            ],
            'note' => $note,
            'canUpdate' => $this->authz !== null && $this->authz->canResource($user, (int) $note['resource_id'], 'update'),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function updateNote(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $pubId = (string) ($params['id'] ?? '');
        $v = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'content_markdown' => ['nullable', 'string', 'max:100000'],
            'version' => ['required', 'int'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Tiêu đề ghi chú không hợp lệ.');
            return Response::redirect('/notes/' . $pubId);
        }

        try {
            $data = $v->validated();
            $cleanHtml = \App\Support\SafeRichHtml::sanitize((string) ($data['content_markdown'] ?? ''));
            $newVer = $this->content->updateNote($user, $pubId, (string) $data['title'], $cleanHtml, (int) $data['version'], $request);
            $this->session->flash('success', "Đã lưu ghi chú (phiên bản v{$newVer}).");
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/notes/' . $pubId);
    }

    public function uploadNoteImage(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $files = $request->files();
        $file = $files['image'] ?? null;

        if (!is_array($file) || $this->media === null) {
            return Response::api(false, 'Vui lòng chọn tệp ảnh hợp lệ.', status: 422, requestId: $reqId);
        }

        try {
            $wsId = $this->targetWorkspaceId($request);
            $notePubId = trim((string) $request->input('note_public_id', ''));
            $resourceId = 0;

            if ($notePubId !== '') {
                $note = $this->content->findNoteByPublicId($notePubId);
                if ($note !== null) {
                    $resourceId = (int) $note['resource_id'];
                    $wsId = (int) $note['workspace_id'];
                }
            }
            if ($resourceId <= 0) {
                $resourceId = $this->content->registerNoteInlineMediaResource($user, $wsId);
            }

            $uploaded = $this->media->uploadImageForResource($user, $wsId, $resourceId, $file, 'inline', $request);
            return Response::api(true, 'Đã tải ảnh lên.', data: [
                'public_id' => $uploaded['public_id'],
                'url' => '/media/' . $uploaded['public_id'],
                'thumb_url' => '/media/' . $uploaded['public_id'] . '?size=thumb',
            ], requestId: $reqId);
        } catch (Throwable $e) {
            return Response::api(false, $e->getMessage(), status: 422, requestId: $reqId);
        }
    }

    public function wishlists(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/wishlists/index', [
            'pageTitle' => 'Danh sách mong muốn',
            'activeNav' => 'wishlists',
            'breadcrumbs' => [['label' => 'Danh sách mong muốn', 'url' => null]],
            'items' => $this->content->listWishlist((int) $user['id'], $this->filterWorkspaceId($request)),
            'statuses' => ContentService::WISHLIST_STATUSES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeWishlist(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'category' => ['nullable', 'string', 'max:48'],
            'estimated_cost' => ['nullable', 'string', 'max:20'],
            'deadline' => ['nullable', 'string', 'max:16'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập điều bạn muốn thực hiện.');
            return Response::redirect('/wishlists');
        }
        try {
            $this->content->createWishlistItem($user, $this->targetWorkspaceId($request), $v->validated(), $request);
            $this->session->flash('success', 'Đã thêm vào danh sách mong muốn.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/wishlists');
    }

    public function convertWishlist(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $plan = $this->content->convertWishlistToPlan($user, (string) ($params['id'] ?? ''), $request);
            $this->session->flash('success', 'Đã chuyển thành kế hoạch thực tế.');
            return Response::redirect('/plans/' . $plan['public_id']);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/wishlists');
        }
    }

    public function gifts(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $targetWsId = $this->targetWorkspaceId($request);
        $html = $this->view->render('pages/gifts/index', [
            'pageTitle' => 'Ý tưởng quà tặng',
            'activeNav' => 'gifts',
            'breadcrumbs' => [['label' => 'Quà tặng', 'url' => null]],
            'gifts' => $this->content->listGiftIdeas((int) $user['id'], $this->filterWorkspaceId($request)),
            'members' => $targetWsId > 0 ? $this->workspaces->listMembers($targetWsId) : [],
            'statuses' => ContentService::GIFT_STATUSES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeGift(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'gift_name' => ['required', 'string', 'min:1', 'max:180'],
            'recipient_name' => ['required', 'string', 'min:1', 'max:150'],
            'hidden_from_user_id' => ['nullable', 'int'],
            'occasion' => ['nullable', 'string', 'max:120'],
            'price_range' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tên món quà và người nhận.');
            return Response::redirect('/gifts');
        }
        try {
            $this->content->createGiftIdea($user, $this->targetWorkspaceId($request), $v->validated(), $request);
            $this->session->flash('success', 'Đã lưu ý tưởng quà tặng.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/gifts');
    }

    public function collections(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/collections/index', [
            'pageTitle' => 'Bộ sưu tập',
            'activeNav' => 'collections',
            'breadcrumbs' => [['label' => 'Bộ sưu tập', 'url' => null]],
            'collections' => $this->content->listCollections($user, $this->filterWorkspaceId($request)),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeCollection(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tên bộ sưu tập.');
            return Response::redirect('/collections');
        }
        try {
            $data = $v->validated();
            $this->content->createCollection($user, $this->targetWorkspaceId($request), (string) $data['name'], $data['description'] ?? null);
            $this->session->flash('success', 'Đã tạo bộ sưu tập mới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/collections');
    }
}
