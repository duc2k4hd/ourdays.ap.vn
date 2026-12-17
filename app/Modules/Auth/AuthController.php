<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Support\Str;
use Throwable;

final class AuthController
{
    public function __construct(
        private readonly GoogleOidcClientInterface $oidc,
        private readonly AuthService $authService,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->session->userId() !== null) {
            return Response::redirect('/dashboard');
        }

        $html = $this->view->render('pages/login', [
            'pageTitle' => 'Đăng nhập',
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function redirectToGoogle(Request $request): Response
    {
        $state = Str::randomHex(24);
        $nonce = Str::randomHex(24);
        $codeVerifier = Str::base64UrlEncode(random_bytes(32));
        $codeChallenge = Str::base64UrlEncode(hash('sha256', $codeVerifier, true));

        $this->session->set('oauth_state', $state);
        $this->session->set('oauth_nonce', $nonce);
        $this->session->set('oauth_verifier', $codeVerifier);
        $this->session->set('oauth_started_at', time());

        try {
            $url = $this->oidc->buildAuthorizationUrl($state, $nonce, $codeChallenge);
            return Response::redirect($url);
        } catch (Throwable $e) {
            $this->session->flash('error', 'Chưa cấu hình kết nối Google OAuth. Vui lòng kiểm tra tệp .env.');
            return Response::redirect('/login');
        }
    }

    public function handleGoogleCallback(Request $request): Response
    {
        $error = $request->query('error');
        if (is_string($error) && $error !== '') {
            $this->authService->recordFailedLogin($request, 'oauth_denied');
            $this->session->flash('error', 'Bạn đã hủy quá trình đăng nhập Google.');
            return Response::redirect('/login');
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        $expectedState = (string) $this->session->get('oauth_state', '');
        $expectedNonce = (string) $this->session->get('oauth_nonce', '');
        $codeVerifier = (string) $this->session->get('oauth_verifier', '');
        $startedAt = (int) $this->session->get('oauth_started_at', 0);

        // Xóa ngay thông tin OAuth tạm dùng một lần
        $this->session->forget('oauth_state');
        $this->session->forget('oauth_nonce');
        $this->session->forget('oauth_verifier');
        $this->session->forget('oauth_started_at');

        if (
            $state === '' ||
            $expectedState === '' ||
            !hash_equals($expectedState, $state) ||
            $code === '' ||
            $codeVerifier === '' ||
            (time() - $startedAt) > 600
        ) {
            $this->authService->recordFailedLogin($request, 'invalid_oauth_state');
            $this->session->flash('error', 'Phiên xác thực Google không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.');
            return Response::redirect('/login');
        }

        try {
            $claims = $this->oidc->exchangeAndVerifyCode($code, $codeVerifier, $expectedNonce);
            $this->authService->authenticateWithGoogleClaims($claims, $request);
            return Response::redirect('/dashboard');
        } catch (Throwable $e) {
            $this->authService->recordFailedLogin($request, 'oidc_verification_failed');
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/login');
        }
    }

    public function logout(Request $request): Response
    {
        $this->session->invalidate();

        if ($request->expectsJson()) {
            return Response::api(
                success: true,
                message: 'Đã đăng xuất an toàn.',
                requestId: (string) ($request->attribute('request_id') ?? '')
            );
        }

        return Response::redirect('/login');
    }
}
