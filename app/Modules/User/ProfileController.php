<?php

declare(strict_types=1);

namespace App\Modules\User;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;

final class ProfileController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    public function showProfile(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/settings/profile', [
            'pageTitle' => 'Hồ sơ cá nhân',
            'activeNav' => 'settings',
            'activeTab' => 'profile',
            'breadcrumbs' => [
                ['label' => 'Cài đặt', 'url' => '/settings/profile'],
                ['label' => 'Hồ sơ cá nhân', 'url' => null],
            ],
            'user' => $user,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function updateProfile(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'display_name' => ['required', 'string', 'min:2', 'max:120'],
            'locale' => ['required', 'in:vi,en'],
            'timezone' => ['required', 'timezone'],
        ]);

        if ($validator->fails()) {
            $firstError = array_values($validator->errors())[0][0] ?? 'Dữ liệu không hợp lệ.';
            $this->session->flash('error', $firstError);
            return Response::redirect('/settings/profile');
        }

        $data = $validator->validated();
        $this->users->updateProfile((int) $user['id'], [
            'display_name' => $data['display_name'],
            'is_display_name_custom' => 1,
            'locale' => $data['locale'],
            'timezone' => $data['timezone'],
        ]);

        $this->session->flash('success', 'Đã cập nhật hồ sơ cá nhân.');
        return Response::redirect('/settings/profile');
    }

    public function showSecurity(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $userId = (int) $user['id'];

        $html = $this->view->render('pages/settings/security', [
            'pageTitle' => 'Bảo mật & Phiên đăng nhập',
            'activeNav' => 'settings',
            'activeTab' => 'security',
            'breadcrumbs' => [
                ['label' => 'Cài đặt', 'url' => '/settings/profile'],
                ['label' => 'Bảo mật', 'url' => null],
            ],
            'sessions' => $this->users->listActiveSessions($userId),
            'currentSessionHash' => $this->session->currentHash(),
            'loginHistory' => $this->users->recentLoginHistory($userId, 15),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function revokeSession(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $sessionHash = (string) ($params['id'] ?? '');

        if ($sessionHash === '' || preg_match('/^[a-f0-9]{64}$/', $sessionHash) !== 1) {
            $this->session->flash('error', 'Mã phiên đăng nhập không hợp lệ.');
            return Response::redirect('/settings/security');
        }

        $revoked = $this->users->revokeSession((int) $user['id'], $sessionHash);
        if ($revoked && $sessionHash === $this->session->currentHash()) {
            $this->session->invalidate();
            return Response::redirect('/login');
        }

        $this->session->flash($revoked ? 'success' : 'error', $revoked ? 'Đã thu hồi phiên đăng nhập.' : 'Không tìm thấy phiên đăng nhập.');
        return Response::redirect('/settings/security');
    }

    public function revokeOtherSessions(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $count = $this->session->revokeAllForUser((int) $user['id'], $this->session->currentHash());
        $this->session->flash('success', "Đã thu hồi {$count} phiên đăng nhập trên các thiết bị khác.");
        return Response::redirect('/settings/security');
    }

    public function showAppearance(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/settings/appearance', [
            'pageTitle' => 'Giao diện & Hiển thị',
            'activeNav' => 'settings',
            'activeTab' => 'appearance',
            'breadcrumbs' => [
                ['label' => 'Cài đặt', 'url' => '/settings/profile'],
                ['label' => 'Giao diện', 'url' => null],
            ],
            'user' => $user,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function updateAppearance(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'theme' => ['required', 'in:light,dark,system'],
            'place_default_view' => ['required', 'in:list,compact,table,gallery,map'],
            'sidebar_collapsed' => ['nullable', 'bool'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Tùy chọn giao diện không hợp lệ.');
            return Response::redirect('/settings/appearance');
        }

        $data = $validator->validated();
        $this->users->updateProfile((int) $user['id'], ['theme' => $data['theme']]);
        $this->users->updateSettings((int) $user['id'], [
            'place_default_view' => $data['place_default_view'],
            'sidebar_collapsed' => !empty($data['sidebar_collapsed']) ? 1 : 0,
        ]);

        $this->session->flash('success', 'Đã lưu tùy chọn giao diện.');
        return Response::redirect('/settings/appearance');
    }
}
