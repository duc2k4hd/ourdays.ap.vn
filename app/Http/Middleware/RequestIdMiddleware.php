<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Support\Str;
use Closure;

final class RequestIdMiddleware
{
    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        $requestId = 'req_' . substr(Str::randomHex(12), 0, 16);
        $request->setAttribute('request_id', $requestId);

        $response = $next($request);
        return $response->withHeader('X-Request-Id', $requestId);
    }
}
