<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Support\Str;
use Closure;

final class SecurityHeadersMiddleware
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        $nonce = Str::base64UrlEncode(random_bytes(16));
        $request->setAttribute('csp_nonce', $nonce);
        $this->view->share('cspNonce', $nonce);

        $response = $next($request);

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: https://lh3.googleusercontent.com https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://*.basemaps.cartocdn.com",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' https://accounts.google.com",
            "frame-ancestors 'none'",
        ]);

        $response = $response
            ->withHeader('Content-Security-Policy', $csp)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');

        if ($request->isSecure() && $this->config->get('app.env') === 'production') {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (str_starts_with($request->path(), '/api/') || str_starts_with($request->path(), '/settings') || str_starts_with($request->path(), '/admin')) {
            $response = $response->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        return $response;
    }
}
