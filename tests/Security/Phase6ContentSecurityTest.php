<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Content\ContentService;
use App\Modules\Place\PlaceService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\WorkspaceService;
use Tests\TestCase;

final class Phase6ContentSecurityTest extends TestCase
{
    public function testPrivateMemoryHiddenGiftAndCollectionChildAuthorizationInSharedWorkspace(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p6sec-a', 'p6sa@example.test', 'An');
        $b = $this->loginAsFakeGoogleUser('sub-p6sec-b', 'p6sb@example.test', 'Bình');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);
        /** @var ContentService $content */
        $content = $app->container()->get(ContentService::class);
        /** @var PlaceService $places */
        $places = $app->container()->get(PlaceService::class);

        $userA = (array) $users->findById($a['user_id']);
        $userB = (array) $users->findById($b['user_id']);

        $ws = $wsService->createSharedWorkspace($userA, ['name' => 'Không gian chung A-B']);
        $wid = (int) $ws['id'];
        $inv = $invService->inviteToWorkspace($userA, $wid, 'p6sb@example.test', 'editor');
        $invService->acceptByToken($inv['token'], $userB);

        // 1. Nhật ký riêng tư (visibility = private) trong Shared Workspace: B KHÔNG được thấy
        $privateMem = $content->createMemory($userA, $wid, [
            'title' => 'Nhật ký bí mật của An',
            'memory_date' => '2026-12-01',
            'visibility' => 'private',
        ]);
        self::assertCount(1, $content->listMemories($a['user_id'], $wid));
        self::assertCount(0, $content->listMemories($b['user_id'], $wid));

        // 2. Ý tưởng quà tặng ẩn khỏi người nhận (Bình): An thấy 1, Bình thấy 0
        $content->createGiftIdea($userA, $wid, [
            'gift_name' => 'Đồng hồ tặng Bình',
            'recipient_name' => 'Bình',
            'hidden_from_user_id' => $b['user_id'],
        ]);
        self::assertCount(1, $content->listGiftIdeas($a['user_id'], $wid));
        self::assertCount(0, $content->listGiftIdeas($b['user_id'], $wid));

        // 3. Bộ sưu tập chung chứa 1 địa điểm chung + 1 nhật ký riêng tư của An:
        //    An thấy 2 mục; Bình chỉ thấy đúng 1 mục (không vượt quyền tài nguyên con!)
        $sharedPlace = $places->create($userA, $wid, ['name' => 'Quán chung', 'visibility' => 'workspace']);
        $col = $content->createCollection($userA, $wid, 'Bộ sưu tập chung');
        $content->addItemToCollection($userA, $col['id'], (int) $sharedPlace['resource_id']);
        $content->addItemToCollection($userA, $col['id'], $privateMem['resource_id']);

        self::assertCount(2, $content->listAuthorizedCollectionItems($userA, $col['id']));
        self::assertCount(1, $content->listAuthorizedCollectionItems($userB, $col['id']));
    }
}
