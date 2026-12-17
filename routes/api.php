<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\User\ApiMeController;

return static function (Router $router): void {
    $router->group('/api/v1', ['rate:api', 'auth'], static function (Router $r): void {
        $r->get('/me', [ApiMeController::class, 'me']);
        $r->patch('/me/profile', [ApiMeController::class, 'updateProfile']);
        $r->patch('/me/settings', [ApiMeController::class, 'updateSettings']);
        $r->delete('/me/sessions/{id}', [ApiMeController::class, 'revokeSession']);
    });
};
