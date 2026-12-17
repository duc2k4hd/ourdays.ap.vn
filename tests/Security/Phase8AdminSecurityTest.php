<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Admin\AdminService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\AuthorizationException;
use Tests\TestCase;

final class Phase8AdminSecurityTest extends TestCase
{
    public function testRegularUserIsBlockedFromAdminAndLoggedInSecurityLogs(): void
    {
        $user = $this->loginAsFakeGoogleUser('sub-adm-regular', 'regular@example.test', 'Regular User');

        $app = $this->createApp();
        $res = $this->request($app, 'GET', '/admin', cookies: ['ourdays_session' => $user['cookie']]);
        self::assertSame(403, $res->status());

        $secLog = $this->db->fetchOne("SELECT event_type FROM security_logs WHERE event_type = 'admin.unauthorized_access' LIMIT 1");
        self::assertNotNull($secLog);
    }

    public function testSupportAdminCannotModifySettingsOrEscalateToSuperAdmin(): void
    {
        $supportAuth = $this->loginAsFakeGoogleUser('sub-adm-sup', 'support@example.test', 'Support Admin');
        $otherAuth = $this->loginAsFakeGoogleUser('sub-adm-oth', 'other@example.test', 'Other');

        // Gán vai trò support_admin trực tiếp qua CSDL (mô phỏng CLI promote)
        $role = (array) $this->db->fetchOne("SELECT id FROM admin_roles WHERE code = 'support_admin'");
        $this->db->execute(
            'INSERT INTO admin_user_roles (user_id, admin_role_id, created_at) VALUES (:u, :r, :now)',
            ['u' => $supportAuth['user_id'], 'r' => (int) $role['id'], 'now' => gmdate('Y-m-d H:i:s')]
        );

        // Support Admin xem được /admin và /admin/users
        $app1 = $this->createApp();
        self::assertSame(200, $this->request($app1, 'GET', '/admin', cookies: ['ourdays_session' => $supportAuth['cookie']])->status());

        // Nhưng KHÔNG được truy cập /admin/settings (403)
        $app2 = $this->createApp();
        self::assertSame(403, $this->request($app2, 'GET', '/admin/settings', cookies: ['ourdays_session' => $supportAuth['cookie']])->status());

        // Và KHÔNG thể tự nâng mình hoặc người khác lên super_admin
        /** @var AdminService $adminService */
        $adminService = $app1->container()->get(AdminService::class);
        /** @var UserRepository $users */
        $users = $app1->container()->get(UserRepository::class);
        $supportUser = (array) $users->findById($supportAuth['user_id']);

        $this->expectException(AuthorizationException::class);
        $adminService->assignAdminRole($supportUser, $otherAuth['user_id'], 'super_admin');
    }

    public function testSuperAdminLocksUserRevokingSessionImmediatelyAndSecretsNeverLeak(): void
    {
        $superAuth = $this->loginAsFakeGoogleUser('sub-adm-super', 'super@example.test', 'Super Admin');
        $victimAuth = $this->loginAsFakeGoogleUser('sub-adm-victim', 'victim@example.test', 'Victim');

        $role = (array) $this->db->fetchOne("SELECT id FROM admin_roles WHERE code = 'super_admin'");
        $this->db->execute(
            'INSERT INTO admin_user_roles (user_id, admin_role_id, created_at) VALUES (:u, :r, :now)',
            ['u' => $superAuth['user_id'], 'r' => (int) $role['id'], 'now' => gmdate('Y-m-d H:i:s')]
        );

        // Lưu 1 secret thật trong system_settings và kiểm tra trang /admin/settings KHÔNG hiển thị plaintext
        $this->db->execute("UPDATE system_settings SET setting_value = 'TOP-SECRET-KEY-999' WHERE setting_key = 'smtp_secret_placeholder'");
        $appSet = $this->createApp();
        $setRes = $this->request($appSet, 'GET', '/admin/settings', cookies: ['ourdays_session' => $superAuth['cookie']]);
        self::assertSame(200, $setRes->status());
        self::assertStringNotContainsString('TOP-SECRET-KEY-999', $setRes->content());

        // Kiểm tra toàn bộ các trang quản trị render 200
        foreach (['/admin', '/admin/users', '/admin/audit-logs', '/admin/security', '/admin/jobs'] as $url) {
            $appP = $this->createApp();
            self::assertSame(200, $this->request($appP, 'GET', $url, cookies: ['ourdays_session' => $superAuth['cookie']])->status());
        }

        // Super Admin khóa tài khoản Victim -> phiên của Victim bị thu hồi ngay lập tức (401)
        $victimRow = (array) $this->db->fetchOne('SELECT public_id FROM users WHERE id = :id', ['id' => $victimAuth['user_id']]);
        $appLock = $this->createApp();
        $lockRes = $this->request(
            $appLock,
            'POST',
            '/admin/users/' . $victimRow['public_id'] . '/lock',
            body: ['_csrf' => $superAuth['csrf'], 'reason' => 'Kiểm thử khóa tài khoản'],
            cookies: ['ourdays_session' => $superAuth['cookie']]
        );
        self::assertSame(302, $lockRes->status());

        $appCheck = $this->createApp();
        $victimApi = $this->request(
            $appCheck,
            'GET',
            '/api/v1/me',
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $victimAuth['cookie']]
        );
        self::assertSame(401, $victimApi->status());
    }
}
