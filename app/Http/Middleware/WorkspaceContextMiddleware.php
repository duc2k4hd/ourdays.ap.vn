<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Workspace\WorkspaceRepository;
use App\Modules\Workspace\WorkspaceService;
use Closure;

/**
 * Xác định ngữ cảnh Workspace hiện tại (Personal, Shared hoặc chế độ Tổng hợp 'all')
 * và chia sẻ danh sách Workspace hợp lệ cho Workspace Switcher.
 */
final class WorkspaceContextMiddleware
{
    public function __construct(
        private readonly Session $session,
        private readonly WorkspaceRepository $workspaces,
        private readonly WorkspaceService $workspaceService,
        private readonly View $view
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        $user = $request->attribute('auth_user');
        if (!is_array($user)) {
            return $next($request);
        }

        $userId = (int) $user['id'];
        $list = $this->workspaces->listForUser($userId);

        // Bảo đảm tài khoản luôn có Personal Workspace (phòng trường hợp user tạo từ Phase 1)
        if ($list === []) {
            $this->workspaceService->ensurePersonalWorkspace($userId);
            $list = $this->workspaces->listForUser($userId);
        }

        $selectedKey = (string) $this->session->get('active_workspace_key', '');
        $activeWorkspace = null;
        $isAllMode = ($selectedKey === 'all');

        if (!$isAllMode) {
            foreach ($list as $ws) {
                if ($ws['public_id'] === $selectedKey) {
                    $activeWorkspace = $ws;
                    break;
                }
            }
            if ($activeWorkspace === null && $list !== []) {
                $activeWorkspace = $list[0]; // Mặc định là Personal Workspace
                $this->session->set('active_workspace_key', $activeWorkspace['public_id']);
            }
        }

        $pendingInvitationsCount = !empty($user['email'])
            ? count($this->workspaces->listPendingInvitationsForEmail((string) $user['email']))
            : 0;

        $request->setAttribute('workspaces', $list);
        $request->setAttribute('active_workspace', $activeWorkspace);
        $request->setAttribute('is_all_workspaces', $isAllMode);

        $this->view->share('workspaces', $list);
        $this->view->share('activeWorkspace', $activeWorkspace);
        $this->view->share('isAllWorkspaces', $isAllMode);
        $this->view->share('pendingInvitationsCount', $pendingInvitationsCount);

        return $next($request);
    }
}
