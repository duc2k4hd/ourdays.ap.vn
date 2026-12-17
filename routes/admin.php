<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Admin\AdminController;

return static function (Router $router): void {
    $router->group('/admin', ['auth', 'admin:admin.dashboard'], static function (Router $r): void {
        $r->get('', [AdminController::class, 'dashboard']);

        $r->get('/users', [AdminController::class, 'users'], ['admin:admin.users.view']);
        $r->post('/users/{id}/lock', [AdminController::class, 'lockUser'], ['admin:admin.users.manage']);
        $r->post('/users/{id}/unlock', [AdminController::class, 'unlockUser'], ['admin:admin.users.manage']);

        $r->get('/audit-logs', [AdminController::class, 'auditLogs'], ['admin:admin.audit.view']);
        $r->get('/security', [AdminController::class, 'securityLogs'], ['admin:admin.security.view']);
        $r->get('/jobs', [AdminController::class, 'jobs'], ['admin:admin.jobs.manage']);

        $r->get('/settings', [AdminController::class, 'settings'], ['admin:admin.settings.manage']);
        $r->post('/settings', [AdminController::class, 'updateSetting'], ['admin:admin.settings.manage']);
    });
};
