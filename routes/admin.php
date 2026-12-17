<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Admin\AdminController;
use App\Modules\Admin\AdminEmailController;

return static function (Router $router): void {
    $router->group('/admin', ['auth', 'admin:admin.dashboard'], static function (Router $r): void {
        $r->get('', [AdminController::class, 'dashboard']);

        $r->get('/users', [AdminController::class, 'users'], ['admin:admin.users.view']);
        $r->post('/users/{id}/lock', [AdminController::class, 'lockUser'], ['admin:admin.users.manage']);
        $r->post('/users/{id}/unlock', [AdminController::class, 'unlockUser'], ['admin:admin.users.manage']);

        $r->get('/audit-logs', [AdminController::class, 'auditLogs'], ['admin:admin.audit.view']);
        $r->get('/security', [AdminController::class, 'securityLogs'], ['admin:admin.security.view']);
        $r->get('/jobs', [AdminController::class, 'jobs'], ['admin:admin.jobs.manage']);

        $r->get('/settings', [AdminController::class, 'settings'], ['admin:admin.settings.manage'], 'admin.settings');
        $r->post('/settings', [AdminController::class, 'updateSetting'], ['admin:admin.settings.manage'], 'admin.settings.update');

        // Admin Email Center & System Health
        $r->get('/settings/email', [AdminEmailController::class, 'settings'], ['admin:admin.settings.manage'], 'admin.settings.email');
        $r->post('/settings/email', [AdminEmailController::class, 'updateSettings'], ['admin:admin.settings.manage'], 'admin.settings.email.update');
        $r->post('/settings/email/test-connection', [AdminEmailController::class, 'testConnection'], ['admin:admin.settings.manage'], 'admin.settings.email.test');
        $r->post('/settings/email/send-test', [AdminEmailController::class, 'sendTest'], ['admin:admin.settings.manage'], 'admin.settings.email.send_test');
        $r->get('/email/templates', [AdminEmailController::class, 'templates'], ['admin:admin.settings.manage'], 'admin.email.templates');
        $r->get('/email/queue', [AdminEmailController::class, 'queue'], ['admin:admin.jobs.manage'], 'admin.email.queue');
        $r->get('/email/logs', [AdminEmailController::class, 'queue'], ['admin:admin.jobs.manage'], 'admin.email.logs');
        $r->get('/system/health', [AdminEmailController::class, 'systemHealth'], ['admin:admin.dashboard'], 'admin.system.health');
    });
};
