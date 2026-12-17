<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Contracts\CacheInterface;
use App\Core\Config;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use RuntimeException;

/**
 * Xác thực Google OAuth 2.0 + OpenID Connect (Authorization Code Flow + PKCE S256 + JWKS RS256).
 */
final class GoogleOidcClient implements GoogleOidcClientInterface
{
    private const ALLOWED_ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public function __construct(
        private readonly Config $config,
        private readonly CacheInterface $cache
    ) {
    }

    public function buildAuthorizationUrl(string $state, string $nonce, string $codeChallenge): string
    {
        $clientId = (string) $this->config->get('auth.google.client_id', '');
        $redirectUri = (string) $this->config->get('auth.google.redirect_uri', '');
        $endpoint = (string) $this->config->get('auth.google.auth_endpoint');
        $scopes = (array) $this->config->get('auth.google.scopes', ['openid', 'email', 'profile']);

        if ($clientId === '' || $redirectUri === '') {
            throw new RuntimeException('Chưa cấu hình GOOGLE_CLIENT_ID hoặc GOOGLE_REDIRECT_URI trong tệp môi trường.');
        }

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];

        return $endpoint . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeAndVerifyCode(string $code, string $codeVerifier, string $expectedNonce): array
    {
        $clientId = (string) $this->config->get('auth.google.client_id', '');
        $clientSecret = (string) $this->config->get('auth.google.client_secret', '');
        $redirectUri = (string) $this->config->get('auth.google.redirect_uri', '');
        $tokenEndpoint = (string) $this->config->get('auth.google.token_endpoint');

        $tokenResponse = $this->httpPostForm($tokenEndpoint, [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => $codeVerifier,
        ]);

        $idToken = $tokenResponse['id_token'] ?? null;
        if (!is_string($idToken) || $idToken === '') {
            throw new RuntimeException('Google không trả về ID Token hợp lệ.');
        }

        $jwks = $this->fetchGoogleJwks();
        $keys = JWK::parseKeySet($jwks, 'RS256');
        $claims = (array) JWT::decode($idToken, $keys);

        // Kiểm tra các claim bắt buộc theo đặc tả OpenID Connect
        $iss = (string) ($claims['iss'] ?? '');
        if (!in_array($iss, self::ALLOWED_ISSUERS, true)) {
            throw new RuntimeException('Issuer của ID Token không hợp lệ.');
        }

        $aud = (string) ($claims['aud'] ?? '');
        if (!hash_equals($clientId, $aud)) {
            throw new RuntimeException('Audience của ID Token không khớp ứng dụng.');
        }

        $nonce = (string) ($claims['nonce'] ?? '');
        if ($nonce === '' || !hash_equals($expectedNonce, $nonce)) {
            throw new RuntimeException('Nonce của ID Token không khớp phiên đăng nhập.');
        }

        $sub = (string) ($claims['sub'] ?? '');
        if ($sub === '') {
            throw new RuntimeException('ID Token thiếu định danh sub.');
        }

        return [
            'sub' => $sub,
            'email' => isset($claims['email']) && is_string($claims['email']) ? strtolower(trim($claims['email'])) : null,
            'email_verified' => (bool) ($claims['email_verified'] ?? false),
            'name' => isset($claims['name']) && is_string($claims['name']) ? trim($claims['name']) : null,
            'picture' => isset($claims['picture']) && is_string($claims['picture']) ? trim($claims['picture']) : null,
            'locale' => isset($claims['locale']) && is_string($claims['locale']) ? trim($claims['locale']) : null,
        ];
    }

    /**
     * @param array<string, string> $data
     * @return array<string, mixed>
     */
    private function httpPostForm(string $url, array $data): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Không thể khởi tạo kết nối cURL.');
        }

        $opts = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        $caFile = $this->resolveLocalCaBundle();
        if ($caFile !== null) {
            $opts[CURLOPT_CAINFO] = $caFile;
        }
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $httpCode < 200 || $httpCode >= 300) {
            $detail = '';
            if ($this->config->get('app.env') === 'local') {
                $errJson = is_string($raw) ? json_decode($raw, true) : null;
                $gErr = is_array($errJson) ? trim((string) (($errJson['error'] ?? '') . ' ' . ($errJson['error_description'] ?? ''))) : '';
                $detail = ' (' . ($curlErr !== '' ? $curlErr : ("HTTP {$httpCode} " . $gErr)) . ')';
            }
            throw new RuntimeException('Không thể xác thực mã ủy quyền với Google.' . $detail);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Phản hồi từ Google OAuth không đúng định dạng JSON.');
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchGoogleJwks(): array
    {
        $cached = $this->cache->get('google_oidc_jwks');
        if (is_array($cached) && isset($cached['keys'])) {
            return $cached;
        }

        $jwksUri = (string) $this->config->get('auth.google.jwks_uri');
        $ch = curl_init($jwksUri);
        if ($ch === false) {
            throw new RuntimeException('Không thể tải Google JWKS.');
        }

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        $caFile = $this->resolveLocalCaBundle();
        if ($caFile !== null) {
            $opts[CURLOPT_CAINFO] = $caFile;
        }
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $httpCode !== 200) {
            throw new RuntimeException('Không thể tải khóa công khai JWKS từ Google.');
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['keys'])) {
            throw new RuntimeException('Dữ liệu JWKS từ Google không hợp lệ.');
        }

        $this->cache->set('google_oidc_jwks', $decoded, 3600);
        return $decoded;
    }

    private function resolveLocalCaBundle(): ?string
    {
        if (ini_get('curl.cainfo') || ini_get('openssl.cafile')) {
            return null;
        }
        foreach ([
            'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
            'C:\\laragon\\etc\\ssl\\cacert.pem',
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
