<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\AdminAuthorizationService;
use App\Modules\Permission\AuditLogger;
use Closure;

/**
 * Middleware tách biệt hoàn toàn cho khu vực quản trị /admin.
 * Mọi nỗ lực truy cập trái phép đều bị chặn 403 và ghi vào security_logs.
 */
final class AdminMiddleware
{
    public function __construct(
        private readonly AdminAuthorizationService $adminAuthz,
        private readonly AuditLogger $audit,
        private readonly View $view
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $requiredPerm = null): Response
    {
        $user = $request->attribute('auth_user');
        if (!is_array($user) || !$this->adminAuthz->isAdmin($user)) {
            $actorId = is_array($user) ? (int) ($user['id'] ?? 0) : null;
            $this->audit->security($actorId ?: null, 'admin.unauthorized_access', 'high', $request, ['path' => $request->path()]);
            return $this->forbidden($request);
        }

        if ($requiredPerm !== null && $requiredPerm !== '' && !$this->adminAuthz->can($user, $requiredPerm)) {
            $this->audit->security((int) $user['id'], 'admin.permission_denied', 'warning', $request, [
                'path' => $request->path(),
                'required' => $requiredPerm,
            ]);
            return $this->forbidden($request);
        }

        return $next($request);
    }

    private function forbidden(Request $request): Response
    {
        $reqId = (string) ($request->attribute('request_id') ?? '');
        if ($request->expectsJson()) {
            return Response::api(false, 'Không có quyền truy cập khu vực quản trị.', status: 403, requestId: $reqId);
        }

        return Response::html($this->view->render('errors/error', [
            'status' => 403,
            'title' => '403 — Truy cập bị từ chối',
            'message' => 'Bạn không có thẩm quyền truy cập khu vực quản trị hệ thống.',
            'requestId' => $reqId,
        ]), 403);
    }
}
