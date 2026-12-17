<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceService;
use App\Support\Ulid;
use RuntimeException;

final class AuthService
{
    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly Session $session,
        private readonly Config $config,
        private readonly WorkspaceService $workspaces
    ) {
    }

    /**
     * Đăng nhập hoặc tạo mới tài khoản từ Google OIDC claims đã được xác thực.
     *
     * @param array{sub: string, email: ?string, email_verified: bool, name: ?string, picture: ?string, locale: ?string} $claims
     * @return array<string, mixed>
     */
    public function authenticateWithGoogleClaims(array $claims, Request $request): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $trusted = (array) $this->config->get('security.trusted_proxies', []);
        $ip = $request->ip($trusted);
        $ua = $request->userAgent();
        $requestId = (string) ($request->attribute('request_id') ?? '');

        $user = $this->users->findByIdentity('google', $claims['sub']);

        if ($user !== null) {
            if ($user['status'] !== 'active') {
                $this->recordLogin((int) $user['id'], $ip, $ua, 'blocked', 'account_locked', $requestId);
                throw new RuntimeException('Tài khoản của bạn hiện đang bị khóa. Vui lòng liên hệ quản trị viên.');
            }

            // Chỉ cập nhật thông tin đồng bộ Google, KHÔNG ghi đè tên hiển thị tùy chỉnh của người dùng
            $newDisplayName = !empty($user['is_display_name_custom'])
                ? (string) $user['display_name']
                : ($claims['name'] ?: (string) $user['display_name']);

            $this->db->transaction(function (Database $db) use ($user, $claims, $newDisplayName, $now): void {
                $db->execute(
                    'UPDATE users
                     SET email = :email,
                         email_verified_at = CASE WHEN :verified = 1 THEN COALESCE(email_verified_at, :now) ELSE email_verified_at END,
                         display_name = :display_name,
                         google_name = :google_name,
                         google_avatar_url = :picture,
                         last_login_at = :last_login,
                         updated_at = :updated_at
                     WHERE id = :id',
                    [
                        'email' => $claims['email'] ?? $user['email'],
                        'verified' => $claims['email_verified'] ? 1 : 0,
                        'now' => $now,
                        'display_name' => $newDisplayName,
                        'google_name' => $claims['name'],
                        'picture' => $claims['picture'],
                        'last_login' => $now,
                        'updated_at' => $now,
                        'id' => (int) $user['id'],
                    ]
                );

                $db->execute(
                    'UPDATE user_identities
                     SET provider_email = :email, provider_email_verified = :verified, updated_at = :now
                     WHERE user_id = :uid AND provider = :provider',
                    [
                        'email' => $claims['email'],
                        'verified' => $claims['email_verified'] ? 1 : 0,
                        'now' => $now,
                        'uid' => (int) $user['id'],
                        'provider' => 'google',
                    ]
                );
            });

            $userId = (int) $user['id'];
        } else {
            // Tạo người dùng mới trong 1 Transaction
            $userId = $this->db->transaction(function (Database $db) use ($claims, $now): int {
                $fallbackName = $claims['name'] ?: ($claims['email'] ? explode('@', $claims['email'])[0] : 'Người dùng');
                $defaultLocale = (string) $this->config->get('app.locale', 'vi');
                $defaultTz = (string) $this->config->get('app.timezone', 'Asia/Ho_Chi_Minh');

                $db->execute(
                    'INSERT INTO users (public_id, email, email_verified_at, display_name, is_display_name_custom, google_name, google_avatar_url, locale, timezone, theme, status, permission_version, last_login_at, created_at, updated_at)
                     VALUES (:pub, :email, :verified_at, :name, 0, :gname, :pic, :locale, :tz, :theme, :status, 1, :now, :created, :updated)',
                    [
                        'pub' => Ulid::generate(),
                        'email' => $claims['email'],
                        'verified_at' => $claims['email_verified'] ? $now : null,
                        'name' => mb_substr($fallbackName, 0, 120, 'UTF-8'),
                        'gname' => $claims['name'] ? mb_substr($claims['name'], 0, 120, 'UTF-8') : null,
                        'pic' => $claims['picture'],
                        'locale' => $defaultLocale,
                        'tz' => $defaultTz,
                        'theme' => 'system',
                        'status' => 'active',
                        'now' => $now,
                        'created' => $now,
                        'updated' => $now,
                    ]
                );
                $newId = $db->lastInsertId();

                $db->execute(
                    'INSERT INTO user_identities (user_id, provider, provider_subject, provider_email, provider_email_verified, created_at, updated_at)
                     VALUES (:uid, :provider, :sub, :email, :verified, :created, :updated)',
                    [
                        'uid' => $newId,
                        'provider' => 'google',
                        'sub' => $claims['sub'],
                        'email' => $claims['email'],
                        'verified' => $claims['email_verified'] ? 1 : 0,
                        'created' => $now,
                        'updated' => $now,
                    ]
                );

                $db->execute(
                    'INSERT INTO user_settings (user_id, place_default_view, sidebar_collapsed, anniversary_count_mode, leap_day_birthday_policy, updated_at)
                     VALUES (:uid, :view, 0, :count_mode, :leap, :now)',
                    [
                        'uid' => $newId,
                        'view' => 'list',
                        'count_mode' => 'one_based',
                        'leap' => 'feb_28',
                        'now' => $now,
                    ]
                );

                // Tự động tạo Không gian cá nhân trong cùng Transaction đăng ký lần đầu
                $this->workspaces->ensurePersonalWorkspace($newId);

                return $newId;
            });
        }

        // Regenerate Session ID chống Session Fixation
        $this->session->regenerate($request, $userId);
        $this->recordLogin($userId, $ip, $ua, 'success', null, $requestId);

        $fresh = $this->users->findById($userId);
        if ($fresh === null) {
            throw new RuntimeException('Không thể tải thông tin tài khoản sau khi đăng nhập.');
        }

        return $fresh;
    }

    public function recordFailedLogin(Request $request, string $reason): void
    {
        $trusted = (array) $this->config->get('security.trusted_proxies', []);
        $this->recordLogin(
            null,
            $request->ip($trusted),
            $request->userAgent(),
            'failed',
            $reason,
            (string) ($request->attribute('request_id') ?? '')
        );
    }

    private function recordLogin(?int $userId, string $ip, string $ua, string $status, ?string $reason, string $requestId): void
    {
        $this->db->execute(
            'INSERT INTO login_history (user_id, provider, ip_address, user_agent, status, failure_reason, request_id, created_at)
             VALUES (:uid, :provider, :ip, :ua, :status, :reason, :req, :now)',
            [
                'uid' => $userId,
                'provider' => 'google',
                'ip' => $ip,
                'ua' => $ua,
                'status' => $status,
                'reason' => $reason,
                'req' => $requestId,
                'now' => gmdate('Y-m-d H:i:s'),
            ]
        );
    }
}
