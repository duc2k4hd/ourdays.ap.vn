<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Closure;

final class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly Session $session)
    {
    }

    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        $expected = $this->session->csrfToken();
        $provided = $request->header('x-csrf-token') ?? (is_string($request->input('_csrf')) ? $request->input('_csrf') : '');

        if ($provided === '' || !hash_equals($expected, $provided)) {
            $requestId = (string) ($request->attribute('request_id') ?? '');
            if ($request->expectsJson()) {
                return Response::api(
                    success: false,
                    message: 'Mã bảo mật CSRF không hợp lệ hoặc phiên đã hết hạn.',
                    status: 403,
                    requestId: $requestId
                );
            }

            return Response::html('<h1>403 — Yêu cầu không hợp lệ (CSRF)</h1><p>Vui lòng tải lại trang và thử lại.</p>', 403);
        }

        return $next($request);
    }
}
