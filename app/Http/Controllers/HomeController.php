<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\User\UserRepository;

final class HomeController
{
    public function __construct(
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config,
        private readonly UserRepository $users
    ) {
    }

    public function index(Request $request): Response
    {
        if ($this->session->userId() !== null) {
            return Response::redirect('/dashboard');
        }
        return Response::redirect('/login');
    }

    public function dashboard(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $activeSessions = $this->users->listActiveSessions((int) $user['id']);

        $html = $this->view->render('pages/dashboard', [
            'pageTitle' => 'Tổng quan',
            'activeNav' => 'dashboard',
            'breadcrumbs' => [
                ['label' => 'Cá nhân', 'url' => '/dashboard'],
                ['label' => 'Tổng quan', 'url' => null],
            ],
            'user' => $user,
            'activeSessionCount' => count($activeSessions),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function privacy(Request $request): Response
    {
        $html = $this->view->render('pages/legal/privacy', [
            'pageTitle' => 'Chính sách quyền riêng tư',
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function terms(Request $request): Response
    {
        $html = $this->view->render('pages/legal/terms', [
            'pageTitle' => 'Điều khoản sử dụng',
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function health(Request $request): Response
    {
        return Response::api(
            success: true,
            message: 'ok',
            data: ['status' => 'healthy'],
            requestId: (string) ($request->attribute('request_id') ?? '')
        );
    }
}
