<?php

declare(strict_types=1);

namespace Tests;

use App\Contracts\EmailProviderInterface;
use App\Core\Application;
use App\Core\ArrayCache;
use App\Core\Database;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Modules\Auth\GoogleOidcClientInterface;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected Database $db;
    protected ArrayCache $cache;
    protected string $rootDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rootDir = dirname(__DIR__);
        $this->db = new Database(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->cache = new ArrayCache();

        $migrator = new Migrator($this->db, $this->rootDir . '/database/migrations');
        $migrator->up();
    }

    protected function createApp(?GoogleOidcClientInterface $oidc = null, ?EmailProviderInterface $emailProvider = null): Application
    {
        $factory = require $this->rootDir . '/bootstrap/app.php';
        return $factory($this->rootDir, $this->db, $this->cache, $oidc, $emailProvider);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     */
    protected function request(
        Application $app,
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        array $headers = [],
        array $cookies = []
    ): Response {
        $req = new Request(
            method: strtoupper($method),
            path: $path,
            query: $query,
            body: $body,
            headers: $headers,
            cookies: $cookies,
            server: ['REMOTE_ADDR' => '127.0.0.1']
        );
        return $app->handle($req);
    }

    protected function extractSessionCookie(Response $response): ?string
    {
        foreach ($response->cookies() as $cookie) {
            if ($cookie['name'] === 'ourdays_session' && is_string($cookie['value']) && $cookie['value'] !== '') {
                return $cookie['value'];
            }
        }
        return null;
    }

    /**
     * @return array{cookie: string, csrf: string, user_id: int}
     */
    protected function loginAsFakeGoogleUser(
        string $sub = 'google-sub-1001',
        string $email = 'minh@example.test',
        string $name = 'Nguyễn Văn Minh'
    ): array {
        $fakeOidc = new class ($sub, $email, $name) implements GoogleOidcClientInterface {
            public function __construct(
                private readonly string $sub,
                private readonly string $email,
                private readonly string $name
            ) {
            }

            public function buildAuthorizationUrl(string $state, string $nonce, string $codeChallenge): string
            {
                return 'https://accounts.google.com/o/oauth2/v2/auth?state=' . urlencode($state);
            }

            public function exchangeAndVerifyCode(string $code, string $codeVerifier, string $expectedNonce): array
            {
                return [
                    'sub' => $this->sub,
                    'email' => $this->email,
                    'email_verified' => true,
                    'name' => $this->name,
                    'picture' => 'https://lh3.googleusercontent.com/fake-avatar',
                    'locale' => 'vi',
                ];
            }
        };

        $app1 = $this->createApp($fakeOidc);
        $initRes = $this->request($app1, 'GET', '/auth/google');
        $initCookie = $this->extractSessionCookie($initRes);
        self::assertNotNull($initCookie);

        $location = (string) $initRes->header('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $state = (string) ($q['state'] ?? '');

        $app2 = $this->createApp($fakeOidc);
        $cbRes = $this->request(
            $app2,
            'GET',
            '/auth/google/callback',
            query: ['code' => 'valid-code', 'state' => $state],
            cookies: ['ourdays_session' => $initCookie]
        );
        self::assertSame(302, $cbRes->status());
        self::assertSame('/dashboard', $cbRes->header('Location'));

        $authCookie = $this->extractSessionCookie($cbRes);
        self::assertNotNull($authCookie);
        self::assertNotSame($initCookie, $authCookie, 'Session ID phải được regenerate sau khi đăng nhập.');

        /** @var Session $session */
        $session = $app2->container()->get(Session::class);

        return [
            'cookie' => $authCookie,
            'csrf' => $session->csrfToken(),
            'user_id' => (int) $session->userId(),
        ];
    }
}
