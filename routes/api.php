<?php

declare(strict_types=1);

use App\Core\Router;
use App\Http\Controllers\SystemFeaturesController;
use App\Modules\Place\ApiPlaceController;
use App\Modules\User\ApiMeController;
use App\Modules\Workspace\ApiWorkspaceController;

return static function (Router $router): void {
    $router->group('/api/v1', ['rate:api', 'auth'], static function (Router $r): void {
        $r->get('/me', [ApiMeController::class, 'me']);
        $r->patch('/me/profile', [ApiMeController::class, 'updateProfile']);
        $r->patch('/me/settings', [ApiMeController::class, 'updateSettings']);
        $r->delete('/me/sessions/{id}', [ApiMeController::class, 'revokeSession']);

        $r->get('/workspaces', [ApiWorkspaceController::class, 'index']);
        $r->post('/workspaces', [ApiWorkspaceController::class, 'store']);
        $r->post('/workspaces/{id}/invitations', [ApiWorkspaceController::class, 'invite']);
        $r->patch('/workspaces/{id}/members/{memberId}', [ApiWorkspaceController::class, 'updateMemberRole']);
        $r->delete('/workspaces/{id}/members/{memberId}', [ApiWorkspaceController::class, 'removeMember']);

        // Places API
        $r->get('/places', [ApiPlaceController::class, 'index']);
        $r->post('/places', [ApiPlaceController::class, 'store']);
        $r->post('/places/parse-maps-url', [ApiPlaceController::class, 'parseMapsUrl']);
        $r->post('/places/check-duplicates', [ApiPlaceController::class, 'checkDuplicates']);
        $r->post('/places/bulk', [ApiPlaceController::class, 'bulkUpdate']);
        $r->get('/places/{id}', [ApiPlaceController::class, 'show']);
        $r->patch('/places/{id}', [ApiPlaceController::class, 'update']);
        $r->delete('/places/{id}', [ApiPlaceController::class, 'destroy']);
        $r->post('/places/{id}/favorite', [ApiPlaceController::class, 'toggleFavorite']);
        $r->get('/search', [SystemFeaturesController::class, 'apiSearch']);
    });
};
