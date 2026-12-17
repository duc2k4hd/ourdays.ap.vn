<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\User\UserRepository;
use Closure;

final class AuthMiddleware
{
    public function __construct(
        private readonly Session $session,
        private readonly UserRepository $users,
        private readonly View $view
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        $userId = $this->session->userId();
        if ($userId === null) {
            return $this->unauthenticated($request);
        }

        $user = $this->users->findActiveById($userId);
        if ($user === null) {
            $this->session->invalidate();
            return $this->unauthenticated($request, 'Tài khoản của bạn không khả dụng hoặc đã bị khóa.');
        }

        $request->setAttribute('auth_user', $user);
        $this->view->share('authUser', $user);

        return $next($request);
    }

    private function unauthenticated(Request $request, string $message = 'Vui lòng đăng nhập để tiếp tục.'): Response
    {
        if ($request->expectsJson()) {
            return Response::api(
                success: false,
                message: $message,
                status: 401,
                requestId: (string) ($request->attribute('request_id') ?? '')
            );
        }

        return Response::redirect('/login');
    }
}
