<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class WorkspaceAndSharingTest extends TestCase
{
    public function testPersonalWorkspaceIsAutoCreatedOnFirstGoogleLogin(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-ws-1', 'ws1@example.test', 'Nguyễn Lan');

        $app = $this->createApp();
        /** @var WorkspaceRepository $repo */
        $repo = $app->container()->get(WorkspaceRepository::class);
        $list = $repo->listForUser($auth['user_id']);

        self::assertCount(1, $list);
        self::assertSame('personal', $list[0]['type']);
        self::assertSame('owner', $list[0]['role_code']);
    }

    public function testCreateSharedWorkspaceInviteAndAcceptWorkflow(): void
    {
        $owner = $this->loginAsFakeGoogleUser('sub-ws-owner', 'owner@example.test', 'Chủ Nhà');
        $friend = $this->loginAsFakeGoogleUser('sub-ws-friend', 'friend@example.test', 'Bạn Thân');

        // Tạo Shared Workspace qua API
        $app1 = $this->createApp();
        $createRes = $this->request(
            $app1,
            'POST',
            '/api/v1/workspaces',
            body: ['name' => 'Nhóm Du Lịch Hải Phòng', 'description' => 'Lên lịch cuối tuần'],
            headers: ['x-csrf-token' => $owner['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $owner['cookie']]
        );
        self::assertSame(201, $createRes->status());
        $wsData = json_decode($createRes->content(), true)['data'];

        // Gửi lời mời cho friend@example.test với vai trò editor
        $app2 = $this->createApp();
        $invRes = $this->request(
            $app2,
            'POST',
            '/api/v1/workspaces/' . $wsData['public_id'] . '/invitations',
            body: ['email' => 'friend@example.test', 'role' => 'editor'],
            headers: ['x-csrf-token' => $owner['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $owner['cookie']]
        );
        self::assertSame(201, $invRes->status());
        $invPublicId = json_decode($invRes->content(), true)['data']['public_id'];

        // Friend chấp nhận lời mời
        $app3 = $this->createApp();
        $acceptRes = $this->request(
            $app3,
            'POST',
            '/invitations/' . $invPublicId . '/accept',
            body: ['_csrf' => $friend['csrf']],
            cookies: ['ourdays_session' => $friend['cookie']]
        );
        self::assertSame(302, $acceptRes->status());

        // Friend nhìn thấy workspace vừa tham gia với vai trò editor
        $app4 = $this->createApp();
        /** @var WorkspaceRepository $repo */
        $repo = $app4->container()->get(WorkspaceRepository::class);
        $friendWorkspaces = $repo->listForUser($friend['user_id']);
        self::assertCount(2, $friendWorkspaces);

        $joined = array_values(array_filter($friendWorkspaces, static fn (array $w): bool => $w['public_id'] === $wsData['public_id']));
        self::assertCount(1, $joined);
        self::assertSame('editor', $joined[0]['role_code']);
    }

    public function testWorkspaceWebPagesRenderProperly(): void
    {
        $owner = $this->loginAsFakeGoogleUser('sub-ws-pages', 'pages@example.test', 'Hoàng Nam');

        foreach (['/workspaces', '/invitations', '/shared-with-me'] as $path) {
            $app = $this->createApp();
            $res = $this->request($app, 'GET', $path, cookies: ['ourdays_session' => $owner['cookie']]);
            self::assertSame(200, $res->status(), "Trang {$path} phải trả về 200");
        }
    }
}
