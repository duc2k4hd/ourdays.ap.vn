<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class AuthAndProfileTest extends TestCase
{
    public function testGoogleLoginCreatesUserAndDoesNotOverwriteCustomDisplayName(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-001', 'an@example.test', 'Tên Google Gốc');

        // Cập nhật tên tùy chỉnh qua API
        $app = $this->createApp();
        $patchRes = $this->request(
            $app,
            'PATCH',
            '/api/v1/me/profile',
            body: ['display_name' => 'Tên Tùy Chỉnh Của An'],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(200, $patchRes->status());

        // Đăng nhập lại với tên Google mới: tên tùy chỉnh KHÔNG được bị ghi đè
        $authAgain = $this->loginAsFakeGoogleUser('sub-001', 'an@example.test', 'Tên Google Mới Đổi');
        $app2 = $this->createApp();
        $meRes = $this->request(
            $app2,
            'GET',
            '/api/v1/me',
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $authAgain['cookie']]
        );

        self::assertSame(200, $meRes->status());
        $json = json_decode($meRes->content(), true);
        self::assertSame('Tên Tùy Chỉnh Của An', $json['data']['display_name']);
    }

    public function testDashboardAndSettingsPagesRenderCleanly(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-002', 'binh@example.test', 'Lê Bình');

        foreach (['/dashboard', '/settings/profile', '/settings/security', '/settings/appearance'] as $path) {
            $app = $this->createApp();
            $res = $this->request($app, 'GET', $path, cookies: ['ourdays_session' => $auth['cookie']]);
            self::assertSame(200, $res->status(), "Trang {$path} phải trả về 200");
        }
    }

    public function testUserCanRevokeOtherSession(): void
    {
        $session1 = $this->loginAsFakeGoogleUser('sub-003', 'chi@example.test', 'Phạm Chi');
        $session2 = $this->loginAsFakeGoogleUser('sub-003', 'chi@example.test', 'Phạm Chi');

        $session1Hash = hash('sha256', $session1['cookie']);

        $app = $this->createApp();
        $revokeRes = $this->request(
            $app,
            'DELETE',
            '/api/v1/me/sessions/' . $session1Hash,
            headers: ['x-csrf-token' => $session2['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $session2['cookie']]
        );
        self::assertSame(200, $revokeRes->status());

        // Phiên 1 bị thu hồi không thể gọi API tiếp được nữa
        $appCheck = $this->createApp();
        $deniedRes = $this->request(
            $appCheck,
            'GET',
            '/api/v1/me',
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $session1['cookie']]
        );
        self::assertSame(401, $deniedRes->status());
    }
}
