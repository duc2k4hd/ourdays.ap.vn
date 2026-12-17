<?php

declare(strict_types=1);

use App\Core\Router;
use App\Http\Controllers\HomeController;
use App\Modules\Auth\AuthController;
use App\Modules\User\ProfileController;

return static function (Router $router): void {
    // Public routes
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/health', [HomeController::class, 'health']);
    $router->get('/privacy', [HomeController::class, 'privacy']);
    $router->get('/terms', [HomeController::class, 'terms']);

    // Google OAuth 2.0 + OIDC routes
    $router->get('/login', [AuthController::class, 'showLogin'], ['rate:auth']);
    $router->get('/auth/google', [AuthController::class, 'redirectToGoogle'], ['rate:auth']);
    $router->get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'], ['rate:auth']);
    $router->post('/logout', [AuthController::class, 'logout']);

    // Authenticated routes
    $router->group('', ['auth'], static function (Router $r): void {
        $r->get('/dashboard', [HomeController::class, 'dashboard']);

        $r->get('/settings/profile', [ProfileController::class, 'showProfile']);
        $r->post('/settings/profile', [ProfileController::class, 'updateProfile']);

        $r->get('/settings/security', [ProfileController::class, 'showSecurity']);
        $r->post('/settings/security/sessions/revoke-others', [ProfileController::class, 'revokeOtherSessions']);
        $r->post('/settings/security/sessions/{id}/revoke', [ProfileController::class, 'revokeSession']);

        $r->get('/settings/appearance', [ProfileController::class, 'showAppearance']);
        $r->post('/settings/appearance', [ProfileController::class, 'updateAppearance']);
    });
};
