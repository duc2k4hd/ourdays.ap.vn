<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use Throwable;

final class AdminController
{
    public function __construct(
        private readonly AdminService $admin,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    public function dashboard(Request $request): Response
    {
        $html = $this->view->render('pages/admin/dashboard', [
            'pageTitle' => 'Quản trị hệ thống',
            'activeAdminNav' => 'dashboard',
            'stats' => $this->admin->dashboardStats(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function users(Request $request): Response
    {
        $html = $this->view->render('pages/admin/users', [
            'pageTitle' => 'Quản lý người dùng',
            'activeAdminNav' => 'users',
            'users' => $this->admin->listUsers(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function lockUser(Request $request, array $params): Response
    {
        $actor = (array) $request->attribute('auth_user');
        $reason = trim((string) $request->input('reason', 'Vi phạm chính sách hoặc yêu cầu bảo mật'));
        try {
            $this->admin->lockUser($actor, (string) ($params['id'] ?? ''), $reason, $request);
            $this->session->flash('success', 'Đã khóa tài khoản và thu hồi toàn bộ phiên đăng nhập.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/users');
    }

    public function unlockUser(Request $request, array $params): Response
    {
        $actor = (array) $request->attribute('auth_user');
        try {
            $this->admin->unlockUser($actor, (string) ($params['id'] ?? ''), $request);
            $this->session->flash('success', 'Đã mở khóa tài khoản.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/users');
    }

    public function auditLogs(Request $request): Response
    {
        $html = $this->view->render('pages/admin/audit', [
            'pageTitle' => 'Nhật ký kiểm toán (Audit Logs)',
            'activeAdminNav' => 'audit',
            'logs' => $this->admin->recentAuditLogs(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function securityLogs(Request $request): Response
    {
        $html = $this->view->render('pages/admin/security', [
            'pageTitle' => 'Nhật ký bảo mật',
            'activeAdminNav' => 'security',
            'logs' => $this->admin->recentSecurityLogs(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function jobs(Request $request): Response
    {
        $html = $this->view->render('pages/admin/jobs', [
            'pageTitle' => 'Hàng đợi & Failed Jobs',
            'activeAdminNav' => 'jobs',
            'stats' => $this->admin->dashboardStats(),
            'failedJobs' => $this->admin->recentFailedJobs(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function settings(Request $request): Response
    {
        $html = $this->view->render('pages/admin/settings', [
            'pageTitle' => 'Cấu hình hệ thống',
            'activeAdminNav' => 'settings',
            'settings' => $this->admin->listSettings(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function updateSetting(Request $request): Response
    {
        $actor = (array) $request->attribute('auth_user');
        $key = trim((string) $request->input('setting_key', ''));
        $val = trim((string) $request->input('setting_value', ''));
        try {
            $this->admin->updateSetting($actor, $key, $val, $request);
            $this->session->flash('success', "Đã cập nhật cấu hình {$key}.");
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/settings');
    }
}
