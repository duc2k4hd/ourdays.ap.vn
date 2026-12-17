<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use App\Modules\Permission\AuthorizationService;
use Throwable;

final class WorkspaceController
{
    public function __construct(
        private readonly WorkspaceRepository $repo,
        private readonly WorkspaceService $service,
        private readonly InvitationService $invitations,
        private readonly AuthorizationService $authz,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    public function index(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/workspaces/index', [
            'pageTitle' => 'Không gian làm việc',
            'activeNav' => 'workspaces',
            'breadcrumbs' => [
                ['label' => 'Không gian làm việc', 'url' => null],
            ],
            'workspacesList' => $this->repo->listForUser((int) $user['id']),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function store(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);

        if ($validator->fails()) {
            $first = array_values($validator->errors())[0][0] ?? 'Dữ liệu không hợp lệ.';
            $this->session->flash('error', $first);
            return Response::redirect('/workspaces');
        }

        $data = $validator->validated();
        $created = $this->service->createSharedWorkspace($user, [
            'name' => (string) $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? '#2563EB',
        ], $request);

        $this->session->set('active_workspace_key', $created['public_id']);
        $this->session->flash('success', 'Đã tạo không gian chia sẻ mới.');
        return Response::redirect('/workspaces');
    }

    public function switchWorkspace(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $key = trim((string) $request->input('workspace_key', ''));

        if ($key === 'all') {
            $this->session->set('active_workspace_key', 'all');
            return Response::redirect('/dashboard');
        }

        $ws = $this->repo->findByPublicId($key);
        if ($ws === null || !$this->authz->canWorkspace($user, (int) $ws['id'], 'view')) {
            $this->session->flash('error', 'Bạn không có quyền truy cập không gian này.');
            return Response::redirect('/dashboard');
        }

        $this->session->set('active_workspace_key', $ws['public_id']);
        return Response::redirect('/dashboard');
    }

    public function members(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));

        if ($ws === null || !$this->authz->canWorkspace($user, (int) $ws['id'], 'view')) {
            return Response::html($this->view->render('errors/error', [
                'status' => 403,
                'title' => 'Không có quyền truy cập',
                'message' => 'Bạn không có quyền xem danh sách thành viên của không gian này.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 403);
        }

        $workspaceId = (int) $ws['id'];
        $html = $this->view->render('pages/workspaces/members', [
            'pageTitle' => 'Thành viên — ' . $ws['name'],
            'activeNav' => 'workspaces',
            'breadcrumbs' => [
                ['label' => 'Không gian', 'url' => '/workspaces'],
                ['label' => $ws['name'], 'url' => null],
                ['label' => 'Thành viên', 'url' => null],
            ],
            'workspace' => $ws,
            'members' => $this->repo->listMembers($workspaceId),
            'pendingInvitations' => $this->authz->canWorkspace($user, $workspaceId, 'manage_members')
                ? $this->repo->listPendingInvitationsForWorkspace($workspaceId)
                : [],
            'canManageMembers' => $this->authz->canWorkspace($user, $workspaceId, 'manage_members'),
            'canManageRoles' => $this->authz->canWorkspace($user, $workspaceId, 'manage_roles'),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function invite(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));
        if ($ws === null) {
            return Response::redirect('/workspaces');
        }

        $validator = Validator::make($request->allInput(), [
            'email' => ['required', 'email', 'max:191'],
            'role' => ['required', 'in:manager,editor,contributor,viewer'],
        ]);

        if ($validator->fails()) {
            $first = array_values($validator->errors())[0][0] ?? 'Email hoặc vai trò không hợp lệ.';
            $this->session->flash('error', $first);
            return Response::redirect('/workspaces/' . $ws['public_id'] . '/members');
        }

        $data = $validator->validated();
        try {
            $this->invitations->inviteToWorkspace($user, (int) $ws['id'], (string) $data['email'], (string) $data['role'], $request);
            $this->session->flash('success', 'Đã tạo lời mời thành công.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/workspaces/' . $ws['public_id'] . '/members');
    }

    public function settings(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));

        if ($ws === null || !$this->authz->canWorkspace($user, (int) $ws['id'], 'manage_settings')) {
            return Response::html($this->view->render('errors/error', [
                'status' => 403,
                'title' => 'Không có quyền truy cập',
                'message' => 'Bạn không có quyền quản lý cấu hình không gian này.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 403);
        }

        $html = $this->view->render('pages/workspaces/settings', [
            'pageTitle' => 'Cài đặt — ' . $ws['name'],
            'activeNav' => 'workspaces',
            'breadcrumbs' => [
                ['label' => 'Không gian', 'url' => '/workspaces'],
                ['label' => $ws['name'], 'url' => '/workspaces/' . $ws['public_id'] . '/members'],
                ['label' => 'Cài đặt', 'url' => null],
            ],
            'workspace' => $ws,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function updateSettings(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));
        if ($ws === null) {
            return Response::redirect('/workspaces');
        }

        $validator = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Dữ liệu cập nhật không hợp lệ.');
            return Response::redirect('/workspaces/' . $ws['public_id'] . '/settings');
        }

        try {
            $this->service->updateWorkspace($user, (int) $ws['id'], $validator->validated(), $request);
            $this->session->flash('success', 'Đã lưu cài đặt không gian.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/workspaces/' . $ws['public_id'] . '/settings');
    }

    public function invitations(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $email = (string) ($user['email'] ?? '');
        $list = $email !== '' ? $this->repo->listPendingInvitationsForEmail($email) : [];

        $html = $this->view->render('pages/workspaces/invitations', [
            'pageTitle' => 'Lời mời',
            'activeNav' => 'invitations',
            'breadcrumbs' => [
                ['label' => 'Lời mời chờ xử lý', 'url' => null],
            ],
            'invitationsList' => $list,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function acceptInvitation(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->invitations->acceptByPublicId((string) ($params['id'] ?? ''), $user, $request);
            $this->session->flash('success', 'Bạn đã tham gia không gian thành công.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/invitations');
    }

    public function declineInvitation(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->invitations->declineByPublicId((string) ($params['id'] ?? ''), $user, $request);
            $this->session->flash('success', 'Đã từ chối lời mời.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/invitations');
    }

    public function sharedWithMe(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/workspaces/shared_with_me', [
            'pageTitle' => 'Được chia sẻ với tôi',
            'activeNav' => 'shared',
            'breadcrumbs' => [
                ['label' => 'Được chia sẻ với tôi', 'url' => null],
            ],
            'sharedResources' => $this->repo->listResourcesSharedWithUser((int) $user['id']),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }
}
