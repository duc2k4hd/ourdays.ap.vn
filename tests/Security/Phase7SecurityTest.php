<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Place\PlaceService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\WorkspaceRepository;
use App\Modules\Workspace\WorkspaceService;
use Tests\TestCase;

final class Phase7SecurityTest extends TestCase
{
    public function testGlobalSearchNeverLeaksAnotherUsersPrivateResources(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p7sec-a', 'p7sa@example.test', 'User A');
        $b = $this->loginAsFakeGoogleUser('sub-p7sec-b', 'p7sb@example.test', 'User B');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var PlaceService $places */
        $places = $app->container()->get(PlaceService::class);

        $userA = (array) $users->findById($a['user_id']);
        $wsA = (int) ((array) $wsRepo->findPersonalForUser($a['user_id']))['id'];
        $places->create($userA, $wsA, ['name' => 'Địa điểm mật mã XYZ999']);

        // User B tìm "XYZ999" phải trả về 0 kết quả
        $appSearch = $this->createApp();
        $resB = $this->request(
            $appSearch,
            'GET',
            '/api/v1/search',
            query: ['q' => 'XYZ999'],
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $b['cookie']]
        );
        self::assertSame(200, $resB->status());
        self::assertCount(0, json_decode($resB->content(), true)['data']);
    }

    public function testEditorCannotForceDeleteFromTrashOnlyOwnerCan(): void
    {
        $ownerAuth = $this->loginAsFakeGoogleUser('sub-p7-own', 'p7own@example.test', 'Owner');
        $editorAuth = $this->loginAsFakeGoogleUser('sub-p7-ed', 'p7ed@example.test', 'Editor');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);
        /** @var PlaceService $places */
        $places = $app->container()->get(PlaceService::class);

        $owner = (array) $users->findById($ownerAuth['user_id']);
        $editor = (array) $users->findById($editorAuth['user_id']);

        $ws = $wsService->createSharedWorkspace($owner, ['name' => 'Nhóm chung']);
        $inv = $invService->inviteToWorkspace($owner, (int) $ws['id'], 'p7ed@example.test', 'editor');
        $invService->acceptByToken($inv['token'], $editor);

        $place = $places->create($owner, (int) $ws['id'], ['name' => 'Quán đã xóa mềm']);
        $places->softDelete($editor, $place); // Editor có quyền xóa mềm

        // Editor cố xóa vĩnh viễn -> phải bị từ chối 403
        $appEd = $this->createApp();
        $denied = $this->request(
            $appEd,
            'POST',
            '/trash/' . $place['public_id'] . '/force-delete',
            body: ['_csrf' => $editorAuth['csrf']],
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $editorAuth['cookie']]
        );
        self::assertSame(403, $denied->status());

        // Owner xóa vĩnh viễn -> thành công (302 redirect)
        $appOwn = $this->createApp();
        $ok = $this->request(
            $appOwn,
            'POST',
            '/trash/' . $place['public_id'] . '/force-delete',
            body: ['_csrf' => $ownerAuth['csrf']],
            cookies: ['ourdays_session' => $ownerAuth['cookie']]
        );
        self::assertSame(302, $ok->status());
    }
}
