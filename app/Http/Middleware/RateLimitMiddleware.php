<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\CacheInterface;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Closure;

final class RateLimitMiddleware
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly Config $config,
        private readonly Session $session
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        $bucket = $arg ?: 'api';
        $limit = match ($bucket) {
            'auth' => (int) $this->config->get('security.rate_limit.auth_per_min', 20),
            default => (int) $this->config->get('security.rate_limit.api_per_min', 120),
        };
        $windowSeconds = 60;

        $actor = $this->session->userId() !== null
            ? 'u:' . $this->session->userId()
            : 'ip:' . $request->ip((array) $this->config->get('security.trusted_proxies', []));

        $key = "rl:{$bucket}:{$actor}";
        $count = $this->cache->increment($key, $windowSeconds);

        if ($count > $limit) {
            $requestId = (string) ($request->attribute('request_id') ?? '');
            $response = $request->expectsJson()
                ? Response::api(false, 'Bạn gửi quá nhiều yêu cầu. Vui lòng thử lại sau ít phút.', status: 429, requestId: $requestId)
                : Response::html('<h1>429 — Quá nhiều yêu cầu</h1><p>Vui lòng chờ một lát rồi thử lại.</p>', 429);

            return $response->withHeader('Retry-After', (string) $windowSeconds);
        }

        return $next($request)
            ->withHeader('X-RateLimit-Limit', (string) $limit)
            ->withHeader('X-RateLimit-Remaining', (string) max(0, $limit - $count));
    }
}
