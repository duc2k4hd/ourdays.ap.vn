<?php

declare(strict_types=1);

namespace Tests\Security;

use Tests\TestCase;

final class Phase1SecurityTest extends TestCase
{
    public function testUnauthenticatedAccessIsBlockedOnWebAndApi(): void
    {
        $appWeb = $this->createApp();
        $webRes = $this->request($appWeb, 'GET', '/dashboard');
        self::assertSame(302, $webRes->status());
        self::assertSame('/login', $webRes->header('Location'));

        $appApi = $this->createApp();
        $apiRes = $this->request($appApi, 'GET', '/api/v1/me', headers: ['accept' => 'application/json']);
        self::assertSame(401, $apiRes->status());
    }

    public function testStateChangingRequestWithoutCsrfTokenIsRejected(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-sec-1', 'sec1@example.test', 'Người dùng A');

        $app = $this->createApp();
        $res = $this->request(
            $app,
            'PATCH',
            '/api/v1/me/profile',
            body: ['display_name' => 'Hacked'],
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(403, $res->status());

        // Logout cũng phải được bảo vệ bởi CSRF
        $appLogout = $this->createApp();
        $logoutRes = $this->request(
            $appLogout,
            'POST',
            '/logout',
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(403, $logoutRes->status());
    }

    public function testLockedAccountCannotContinueUsingExistingSession(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-sec-2', 'sec2@example.test', 'Người dùng B');

        $this->db->execute('UPDATE users SET status = :s WHERE id = :id', ['s' => 'locked', 'id' => $auth['user_id']]);

        $app = $this->createApp();
        $res = $this->request(
            $app,
            'GET',
            '/api/v1/me',
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(401, $res->status());
    }

    public function testUserCannotRevokeAnotherUsersSessionIdor(): void
    {
        $userA = $this->loginAsFakeGoogleUser('sub-sec-a', 'a@example.test', 'User A');
        $userB = $this->loginAsFakeGoogleUser('sub-sec-b', 'b@example.test', 'User B');

        $hashOfB = hash('sha256', $userB['cookie']);

        $app = $this->createApp();
        $res = $this->request(
            $app,
            'DELETE',
            '/api/v1/me/sessions/' . $hashOfB,
            headers: ['x-csrf-token' => $userA['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $userA['cookie']]
        );
        self::assertSame(404, $res->status());

        // Phiên của User B vẫn hoạt động bình thường
        $appB = $this->createApp();
        $checkB = $this->request($appB, 'GET', '/api/v1/me', headers: ['accept' => 'application/json'], cookies: ['ourdays_session' => $userB['cookie']]);
        self::assertSame(200, $checkB->status());
    }

    public function testSecurityHeadersAndXssEscapingAreEnforced(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-sec-xss', 'xss@example.test', '<script>alert(1)</script>');

        $app = $this->createApp();
        $res = $this->request($app, 'GET', '/dashboard', cookies: ['ourdays_session' => $auth['cookie']]);

        self::assertSame(200, $res->status());
        self::assertNotNull($res->header('Content-Security-Policy'));
        self::assertSame('nosniff', $res->header('X-Content-Type-Options'));
        self::assertSame('DENY', $res->header('X-Frame-Options'));
        self::assertNotNull($res->header('X-Request-Id'));
        self::assertStringNotContainsString('<script>alert(1)</script>', $res->content());
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $res->content());
    }

    public function testInvalidOAuthStateIsRejected(): void
    {
        $app = $this->createApp();
        $res = $this->request($app, 'GET', '/auth/google/callback', query: ['code' => 'abc', 'state' => 'forged-state']);
        self::assertSame(302, $res->status());
        self::assertSame('/login', $res->header('Location'));
    }
}
