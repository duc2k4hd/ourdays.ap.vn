<?php

declare(strict_types=1);

namespace App\Core;

use App\Support\Str;

/**
 * Quản lý phiên làm việc phía máy chủ (Server-side Session lưu CSDL).
 * Hỗ trợ regenerate ID chống session fixation, thu hồi phiên tức thời, timeout và flash messages.
 */
final class Session
{
    private ?string $sessionId = null;
    private ?string $sessionHash = null;
    private ?int $userId = null;
    /** @var array<string, mixed> */
    private array $data = [];
    private bool $started = false;
    private bool $dirty = false;
    private bool $cookieNeedsUpdate = false;
    private bool $cookieNeedsClear = false;

    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    public function start(Request $request): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;

        $cookieName = (string) $this->config->get('auth.session.cookie_name', 'ourdays_session');
        $rawId = $request->cookie($cookieName);

        if (is_string($rawId) && preg_match('/^[a-f0-9]{64}$/', $rawId) === 1) {
            $hash = hash('sha256', $rawId);
            $row = $this->db->fetchOne(
                'SELECT id, user_id, payload_json, last_activity_at, expires_at, revoked_at
                 FROM user_sessions
                 WHERE id = :id LIMIT 1',
                ['id' => $hash]
            );

            if ($row !== null && $this->isRowValid($row)) {
                $this->sessionId = $rawId;
                $this->sessionHash = $hash;
                $this->userId = $row['user_id'] !== null ? (int) $row['user_id'] : null;
                $decoded = json_decode((string) $row['payload_json'], true);
                $this->data = is_array($decoded) ? $decoded : [];
                $this->consumeFlash();
                $this->dirty = true; // Cập nhật last_activity_at
                return;
            }
        }

        // Khởi tạo phiên mới an toàn (chưa đăng nhập)
        $this->createNewSession($request);
    }

    public function regenerate(Request $request, ?int $userId = null): void
    {
        $oldHash = $this->sessionHash;
        $preservedData = $this->data;
        unset($preservedData['_csrf']); // Tạo mới CSRF token sau khi đổi phiên

        if ($oldHash !== null) {
            $this->db->execute(
                'UPDATE user_sessions SET revoked_at = :now WHERE id = :id AND revoked_at IS NULL',
                ['now' => gmdate('Y-m-d H:i:s'), 'id' => $oldHash]
            );
        }

        $this->userId = $userId ?? $this->userId;
        $this->data = $preservedData;
        $this->data['_csrf'] = Str::randomHex(32);

        $this->sessionId = Str::randomHex(32);
        $this->sessionHash = hash('sha256', $this->sessionId);
        $this->insertSessionRow($request);
        $this->cookieNeedsUpdate = true;
        $this->cookieNeedsClear = false;
        $this->dirty = false;
    }

    public function invalidate(): void
    {
        if ($this->sessionHash !== null) {
            $this->db->execute(
                'UPDATE user_sessions SET revoked_at = :now WHERE id = :id AND revoked_at IS NULL',
                ['now' => gmdate('Y-m-d H:i:s'), 'id' => $this->sessionHash]
            );
        }

        $this->sessionId = null;
        $this->sessionHash = null;
        $this->userId = null;
        $this->data = [];
        $this->dirty = false;
        $this->cookieNeedsUpdate = false;
        $this->cookieNeedsClear = true;
    }

    public function revokeAllForUser(int $userId, ?string $exceptHash = null): int
    {
        $now = gmdate('Y-m-d H:i:s');
        if ($exceptHash !== null) {
            return $this->db->execute(
                'UPDATE user_sessions SET revoked_at = :now WHERE user_id = :uid AND id <> :except AND revoked_at IS NULL',
                ['now' => $now, 'uid' => $userId, 'except' => $exceptHash]
            );
        }

        return $this->db->execute(
            'UPDATE user_sessions SET revoked_at = :now WHERE user_id = :uid AND revoked_at IS NULL',
            ['now' => $now, 'uid' => $userId]
        );
    }

    public function save(Request $request, Response $response): Response
    {
        if ($this->dirty && $this->sessionHash !== null) {
            $now = gmdate('Y-m-d H:i:s');
            $this->db->execute(
                'UPDATE user_sessions
                 SET user_id = :uid, payload_json = :payload, last_activity_at = :now, ip_address = :ip
                 WHERE id = :id AND revoked_at IS NULL',
                [
                    'uid' => $this->userId,
                    'payload' => (string) json_encode($this->data, JSON_UNESCAPED_UNICODE),
                    'now' => $now,
                    'ip' => $request->ip((array) $this->config->get('security.trusted_proxies', [])),
                    'id' => $this->sessionHash,
                ]
            );
            $this->dirty = false;
        }

        $cookieName = (string) $this->config->get('auth.session.cookie_name', 'ourdays_session');
        $secure = (bool) $this->config->get('auth.session.cookie_secure', true);
        $sameSite = (string) $this->config->get('auth.session.cookie_samesite', 'Lax');

        if ($this->cookieNeedsClear) {
            return $response->withCookie($cookieName, '', time() - 3600, '/', $secure, true, $sameSite);
        }

        if ($this->cookieNeedsUpdate && $this->sessionId !== null) {
            $absTtl = (int) $this->config->get('auth.session.absolute_ttl', 2592000);
            return $response->withCookie($cookieName, $this->sessionId, time() + $absTtl, '/', $secure, true, $sameSite);
        }

        return $response;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function currentHash(): ?string
    {
        return $this->sessionHash;
    }

    public function currentId(): ?string
    {
        return $this->sessionId;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->dirty = true;
    }

    public function forget(string $key): void
    {
        unset($this->data[$key]);
        $this->dirty = true;
    }

    public function csrfToken(): string
    {
        $token = $this->data['_csrf'] ?? null;
        if (!is_string($token) || strlen($token) < 32) {
            $token = Str::randomHex(32);
            $this->data['_csrf'] = $token;
            $this->dirty = true;
        }
        return $token;
    }

    public function flash(string $key, mixed $value): void
    {
        $flash = is_array($this->data['_flash_next'] ?? null) ? $this->data['_flash_next'] : [];
        $flash[$key] = $value;
        $this->data['_flash_next'] = $flash;
        $this->dirty = true;
    }

    public function getFlash(string $key, mixed $default = null): mixed
    {
        $flash = is_array($this->data['_flash_now'] ?? null) ? $this->data['_flash_now'] : [];
        return $flash[$key] ?? $default;
    }

    private function consumeFlash(): void
    {
        $next = is_array($this->data['_flash_next'] ?? null) ? $this->data['_flash_next'] : [];
        $this->data['_flash_now'] = $next;
        unset($this->data['_flash_next']);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function isRowValid(array $row): bool
    {
        if (!empty($row['revoked_at'])) {
            return false;
        }

        $now = time();
        $expiresAt = strtotime((string) $row['expires_at'] . ' UTC');
        if ($expiresAt === false || $expiresAt <= $now) {
            return false;
        }

        $idleTtl = (int) $this->config->get('auth.session.idle_ttl', 2592000);
        $lastActivity = strtotime((string) $row['last_activity_at'] . ' UTC');
        if ($lastActivity === false || ($now - $lastActivity) > $idleTtl) {
            return false;
        }

        return true;
    }

    private function createNewSession(Request $request): void
    {
        $this->sessionId = Str::randomHex(32);
        $this->sessionHash = hash('sha256', $this->sessionId);
        $this->userId = null;
        $this->data = ['_csrf' => Str::randomHex(32)];
        $this->insertSessionRow($request);
        $this->cookieNeedsUpdate = true;
        $this->dirty = false;
    }

    private function insertSessionRow(Request $request): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $absTtl = (int) $this->config->get('auth.session.absolute_ttl', 2592000);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $absTtl);
        $trusted = (array) $this->config->get('security.trusted_proxies', []);

        $this->db->execute(
            'INSERT INTO user_sessions (id, user_id, ip_address, user_agent, device_label, payload_json, is_admin_session, last_activity_at, expires_at, created_at)
             VALUES (:id, :uid, :ip, :ua, :device, :payload, 0, :now, :expires, :created)',
            [
                'id' => $this->sessionHash,
                'uid' => $this->userId,
                'ip' => $request->ip($trusted),
                'ua' => $request->userAgent(),
                'device' => $this->detectDeviceLabel($request->userAgent()),
                'payload' => (string) json_encode($this->data, JSON_UNESCAPED_UNICODE),
                'now' => $now,
                'expires' => $expiresAt,
                'created' => $now,
            ]
        );
    }

    private function detectDeviceLabel(string $ua): string
    {
        $lower = strtolower($ua);
        $os = match (true) {
            str_contains($lower, 'iphone') || str_contains($lower, 'ipad') => 'iOS',
            str_contains($lower, 'android') => 'Android',
            str_contains($lower, 'windows') => 'Windows',
            str_contains($lower, 'mac os') || str_contains($lower, 'macintosh') => 'macOS',
            str_contains($lower, 'linux') => 'Linux',
            default => 'Thiết bị không xác định',
        };
        $browser = match (true) {
            str_contains($lower, 'edg/') => 'Edge',
            str_contains($lower, 'chrome/') => 'Chrome',
            str_contains($lower, 'firefox/') => 'Firefox',
            str_contains($lower, 'safari/') => 'Safari',
            default => 'Trình duyệt',
        };
        return "{$browser} trên {$os}";
    }
}
