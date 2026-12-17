<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\PlaceService;
use App\Modules\Plan\PlanService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\WorkspaceRepository;
use App\Modules\Workspace\WorkspaceService;
use Tests\TestCase;

final class Phase5SecurityTest extends TestCase
{
    public function testEmbeddingPrivatePlaceInSharedPlanDoesNotLeakPrivateNotesOrGrantPlaceAccess(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p5sec-a', 'p5sa@example.test', 'Owner A');
        $b = $this->loginAsFakeGoogleUser('sub-p5sec-b', 'p5sb@example.test', 'Member B');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);
        /** @var PlaceService $placeService */
        $placeService = $app->container()->get(PlaceService::class);
        /** @var PlanService $planService */
        $planService = $app->container()->get(PlanService::class);
        /** @var AuthorizationService $authz */
        $authz = $app->container()->get(AuthorizationService::class);

        $userA = (array) $users->findById($a['user_id']);
        $userB = (array) $users->findById($b['user_id']);
        $personalA = (array) $wsRepo->findPersonalForUser($a['user_id']);

        // A tạo địa điểm riêng tư có ghi chú nhạy cảm trong Personal Workspace
        $privatePlace = $placeService->create($userA, (int) $personalA['id'], [
            'name' => 'Quán bí mật',
            'address_detail' => '123 Đường A',
            'detailed_notes' => 'GHI CHÚ RIÊNG TƯ CỰC MẬT',
        ]);

        // A tạo Shared Workspace mời B vào và gắn địa điểm đó vào lịch trình chung
        $shared = $wsService->createSharedWorkspace($userA, ['name' => 'Nhóm đi chơi']);
        $inv = $invService->inviteToWorkspace($userA, (int) $shared['id'], 'p5sb@example.test', 'viewer');
        $invService->acceptByToken($inv['token'], $userB);

        $plan = $planService->createPlan($userA, (int) $shared['id'], ['title' => 'Lịch trình cuối tuần']);
        $planService->addItineraryItem($userA, $plan, ['day_number' => 1, 'place_public_id' => $privatePlace['public_id']]);

        // Snapshot trong lịch trình KHÔNG chứa ghi chú riêng tư
        $details = $planService->getPlanDetails((int) $plan['id']);
        $snap = (string) ($details['itinerary'][0]['place_snapshot_json'] ?? '');
        self::assertStringContainsString('Quán bí mật', $snap);
        self::assertStringNotContainsString('GHI CHÚ RIÊNG TƯ CỰC MẬT', $snap);

        // Và B tuyệt đối KHÔNG có quyền truy cập tài nguyên địa điểm gốc của A
        self::assertFalse($authz->canResource($userB, (int) $privatePlace['resource_id'], 'view'));
    }
}
