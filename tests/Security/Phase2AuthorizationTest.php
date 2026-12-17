<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Permission\AuthorizationService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\ResourceSharingService;
use App\Modules\Workspace\WorkspaceRepository;
use App\Modules\Workspace\WorkspaceService;
use Tests\TestCase;

final class Phase2AuthorizationTest extends TestCase
{
    public function testUserACannotAccessUserBPersonalWorkspaceOrPrivateResources(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-authz-a', 'usera@example.test', 'User A');
        $b = $this->loginAsFakeGoogleUser('sub-authz-b', 'userb@example.test', 'User B');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var AuthorizationService $authz */
        $authz = $app->container()->get(AuthorizationService::class);
        /** @var ResourceSharingService $sharing */
        $sharing = $app->container()->get(ResourceSharingService::class);

        $userA = (array) $users->findById($a['user_id']);
        $userB = (array) $users->findById($b['user_id']);
        $wsA = (array) $wsRepo->findPersonalForUser($a['user_id']);

        // User A tạo 2 tài nguyên riêng tư, chỉ chia sẻ tài nguyên 1 (chỉ xem) cho User B
        $res1 = $sharing->registerResource((int) $wsA['id'], $a['user_id'], 'place', 'workspace', 'Quán cà phê 1');
        $res2 = $sharing->registerResource((int) $wsA['id'], $a['user_id'], 'place', 'workspace', 'Quán cà phê 2');

        $sharing->grantToUser($userA, $res1, $b['user_id'], ['view']);

        // User B chỉ xem được res1, không sửa/xóa được res1, và hoàn toàn không thấy res2 hay workspace của A
        self::assertTrue($authz->canResource($userB, $res1, 'view'));
        self::assertFalse($authz->canResource($userB, $res1, 'update'));
        self::assertFalse($authz->canResource($userB, $res1, 'delete'));
        self::assertFalse($authz->canResource($userB, $res2, 'view'));
        self::assertFalse($authz->canWorkspace($userB, (int) $wsA['id'], 'view'));

        // Thu hồi quyền chia sẻ: User B mất quyền ngay lập tức
        $sharing->revokeFromUser($userA, $res1, $b['user_id']);
        self::assertFalse($authz->canResource($userB, $res1, 'view'));
    }

    public function testRoleMatrixAndAntiPrivilegeEscalation(): void
    {
        $ownerAuth = $this->loginAsFakeGoogleUser('sub-role-owner', 'o@example.test', 'Owner');
        $editorAuth = $this->loginAsFakeGoogleUser('sub-role-editor', 'e@example.test', 'Editor');
        $contribAuth = $this->loginAsFakeGoogleUser('sub-role-contrib', 'c@example.test', 'Contributor');
        $viewerAuth = $this->loginAsFakeGoogleUser('sub-role-viewer', 'v@example.test', 'Viewer');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);
        /** @var AuthorizationService $authz */
        $authz = $app->container()->get(AuthorizationService::class);
        /** @var ResourceSharingService $sharing */
        $sharing = $app->container()->get(ResourceSharingService::class);

        $owner = (array) $users->findById($ownerAuth['user_id']);
        $editor = (array) $users->findById($editorAuth['user_id']);
        $contrib = (array) $users->findById($contribAuth['user_id']);
        $viewer = (array) $users->findById($viewerAuth['user_id']);

        $ws = $wsService->createSharedWorkspace($owner, ['name' => 'Gia đình']);
        $wid = (int) $ws['id'];

        foreach ([['e@example.test', 'editor', $editor], ['c@example.test', 'contributor', $contrib], ['v@example.test', 'viewer', $viewer]] as [$mail, $role, $u]) {
            $inv = $invService->inviteToWorkspace($owner, $wid, $mail, $role);
            $invService->acceptByToken($inv['token'], $u);
        }

        // Tạo 1 tài nguyên bởi Owner và 1 tài nguyên bởi Contributor
        $ownerRes = $sharing->registerResource($wid, $ownerAuth['user_id'], 'place', 'workspace', 'Địa điểm của Owner');
        $contribRes = $sharing->registerResource($wid, $contribAuth['user_id'], 'place', 'workspace', 'Địa điểm của Contributor');

        // Viewer không thể tạo, sửa, xóa
        self::assertTrue($authz->canWorkspace($viewer, $wid, 'view'));
        self::assertFalse($authz->canWorkspace($viewer, $wid, 'create'));
        self::assertFalse($authz->canResource($viewer, $ownerRes, 'update'));
        self::assertFalse($authz->canResource($viewer, $ownerRes, 'delete'));

        // Contributor chỉ sửa được tài nguyên của chính mình, không sửa được của Owner và không xóa được
        self::assertTrue($authz->canResource($contrib, $contribRes, 'update'));
        self::assertFalse($authz->canResource($contrib, $ownerRes, 'update'));
        self::assertFalse($authz->canResource($contrib, $contribRes, 'delete'));

        // Editor không thể tự nâng quyền lên Manager hoặc Owner
        self::assertFalse($authz->canAssignRole($editor, $wid, 'manager'));
        self::assertFalse($authz->canAssignRole($editor, $wid, 'owner'));

        $this->expectException(AuthorizationException::class);
        $wsService->updateMemberRole($editor, $wid, $editorAuth['user_id'], 'manager');
    }

    public function testRemovedMemberLosesAccessImmediately(): void
    {
        $ownerAuth = $this->loginAsFakeGoogleUser('sub-rem-owner', 'ro@example.test', 'Owner');
        $memberAuth = $this->loginAsFakeGoogleUser('sub-rem-mem', 'rm@example.test', 'Member');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);
        /** @var AuthorizationService $authz */
        $authz = $app->container()->get(AuthorizationService::class);

        $owner = (array) $users->findById($ownerAuth['user_id']);
        $member = (array) $users->findById($memberAuth['user_id']);

        $ws = $wsService->createSharedWorkspace($owner, ['name' => 'Nhóm bạn']);
        $wid = (int) $ws['id'];

        $inv = $invService->inviteToWorkspace($owner, $wid, 'rm@example.test', 'editor');
        $invService->acceptByToken($inv['token'], $member);
        self::assertTrue($authz->canWorkspace($member, $wid, 'view'));

        $wsService->removeMember($owner, $wid, $memberAuth['user_id']);
        self::assertFalse($authz->canWorkspace($member, $wid, 'view'));
    }

    public function testInvitationTokenSecurityExpiredReusedAndWrongAccount(): void
    {
        $ownerAuth = $this->loginAsFakeGoogleUser('sub-inv-owner', 'io@example.test', 'Owner');
        $rightAuth = $this->loginAsFakeGoogleUser('sub-inv-right', 'right@example.test', 'Right User');
        $wrongAuth = $this->loginAsFakeGoogleUser('sub-inv-wrong', 'wrong@example.test', 'Wrong User');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);

        $owner = (array) $users->findById($ownerAuth['user_id']);
        $rightUser = (array) $users->findById($rightAuth['user_id']);
        $wrongUser = (array) $users->findById($wrongAuth['user_id']);

        $ws = $wsService->createSharedWorkspace($owner, ['name' => 'Kế hoạch cuối tuần']);
        $wid = (int) $ws['id'];

        // 1. Tài khoản sai email không thể chấp nhận lời mời
        $inv = $invService->inviteToWorkspace($owner, $wid, 'right@example.test', 'viewer');
        try {
            $invService->acceptByToken($inv['token'], $wrongUser);
            self::fail('Tài khoản sai email phải bị từ chối.');
        } catch (AuthorizationException) {
            self::assertTrue(true);
        }

        // 2. Tài khoản đúng email chấp nhận thành công, dùng lại lần 2 phải thất bại
        $invService->acceptByToken($inv['token'], $rightUser);
        try {
            $invService->acceptByToken($inv['token'], $rightUser);
            self::fail('Lời mời đã dùng không thể sử dụng lại.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }

        // 3. Lời mời hết hạn phải bị từ chối
        $expiredInv = $invService->inviteToWorkspace($owner, $wid, 'right@example.test', 'editor', ttlSeconds: -10);
        try {
            $invService->acceptByToken($expiredInv['token'], $rightUser);
            self::fail('Lời mời hết hạn phải bị từ chối.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
    }
}
