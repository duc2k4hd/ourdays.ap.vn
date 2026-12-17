<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Contracts\EmailProviderInterface;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Email\EmailSettingsService;
use App\Modules\Email\EmailTemplateService;
use Throwable;

final class AdminEmailController
{
    public function __construct(
        private readonly Database $db,
        private readonly EmailSettingsService $emailSettings,
        private readonly EmailTemplateService $templates,
        private readonly EmailProviderInterface $provider,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    public function settings(Request $request): Response
    {
        $html = $this->view->render('pages/admin/email_settings', [
            'pageTitle' => 'Cấu hình Email & SMTP',
            'activeAdminNav' => 'email',
            'settings' => $this->emailSettings->getSafeSettingsForView(),
            'stats' => $this->emailSettings->monitoringStats(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function updateSettings(Request $request): Response
    {
        $admin = (array) $request->attribute('auth_user');
        try {
            $this->emailSettings->updateSettings($admin, $request->allInput(), $request);
            $this->session->flash('success', 'Đã lưu cấu hình SMTP (mật khẩu được mã hóa AES-256-GCM).');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/settings/email');
    }

    public function testConnection(Request $request): Response
    {
        $res = $this->provider->testConnection($this->emailSettings->getRawSettings());
        $this->session->flash($res['ok'] ? 'success' : 'error', $res['message']);
        return Response::redirect('/admin/settings/email');
    }

    public function sendTest(Request $request): Response
    {
        $admin = (array) $request->attribute('auth_user');
        $target = trim((string) $request->input('test_email', ''));
        $res = $this->emailSettings->sendTestEmail($admin, $target !== '' ? $target : null, $request);
        $this->session->flash($res['ok'] ? 'success' : 'error', $res['message']);
        return Response::redirect('/admin/settings/email');
    }

    public function templates(Request $request): Response
    {
        $html = $this->view->render('pages/admin/email_templates', [
            'pageTitle' => 'Mẫu Email (Templates)',
            'activeAdminNav' => 'email',
            'templates' => $this->templates->listAll(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function queue(Request $request): Response
    {
        $jobs = $this->db->fetchAll('SELECT public_id, module, category, recipient_email, template_key, status, attempts, max_attempts, error_code, error_message, scheduled_at, processed_at FROM email_jobs ORDER BY id DESC LIMIT 100');
        $html = $this->view->render('pages/admin/email_queue', [
            'pageTitle' => 'Hàng đợi & Nhật ký Email',
            'activeAdminNav' => 'email',
            'stats' => $this->emailSettings->monitoringStats(),
            'jobs' => $jobs,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }

    public function systemHealth(Request $request): Response
    {
        $runs = $this->db->fetchAll('SELECT * FROM scheduler_runs ORDER BY id DESC LIMIT 20');
        $workers = $this->db->fetchAll('SELECT * FROM worker_heartbeats ORDER BY last_seen_at DESC');
        $alerts = $this->db->fetchAll('SELECT * FROM system_alerts ORDER BY id DESC LIMIT 30');

        $html = $this->view->render('pages/admin/system_health', [
            'pageTitle' => 'Tình trạng Hệ thống (System Health)',
            'activeAdminNav' => 'health',
            'runs' => $runs,
            'workers' => $workers,
            'alerts' => $alerts,
            'emailStats' => $this->emailSettings->monitoringStats(),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/admin');

        return Response::html($html);
    }
}
