<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Expense\ExpenseService;
use App\Modules\Plan\PlanService;
use App\Modules\Task\TaskService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\InvitationService;
use App\Modules\Workspace\WorkspaceService;
use Tests\TestCase;

final class Phase5PlanningTest extends TestCase
{
    public function testPlanItineraryPollTasksAndExpenseBalances(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p5-a', 'p5a@example.test', 'An');
        $b = $this->loginAsFakeGoogleUser('sub-p5-b', 'p5b@example.test', 'Bình');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceService $wsService */
        $wsService = $app->container()->get(WorkspaceService::class);
        /** @var InvitationService $invService */
        $invService = $app->container()->get(InvitationService::class);
        /** @var PlanService $planService */
        $planService = $app->container()->get(PlanService::class);
        /** @var TaskService $taskService */
        $taskService = $app->container()->get(TaskService::class);
        /** @var ExpenseService $expService */
        $expService = $app->container()->get(ExpenseService::class);

        $userA = (array) $users->findById($a['user_id']);
        $userB = (array) $users->findById($b['user_id']);

        $ws = $wsService->createSharedWorkspace($userA, ['name' => 'Du lịch Cát Bà']);
        $wid = (int) $ws['id'];
        $inv = $invService->inviteToWorkspace($userA, $wid, 'p5b@example.test', 'editor');
        $invService->acceptByToken($inv['token'], $userB);

        // 1. Tạo kế hoạch + lịch trình + bình chọn
        $plan = $planService->createPlan($userA, $wid, ['title' => 'Cát Bà 2N1Đ', 'budget_amount' => '3000000']);
        $planService->addItineraryItem($userA, $plan, ['day_number' => 1, 'title' => 'Tắm biển Cát Cò']);
        $pollId = $planService->createPoll($userA, $plan, 'Chọn phương tiện?', ['Phà Gót', 'Cáp treo']);
        $details = $planService->getPlanDetails((int) $plan['id']);
        $optId = (int) $details['polls'][0]['options'][0]['id'];
        $planService->votePoll($userB, $plan, $pollId, $optId);

        // 2. Tạo & hoàn thành công việc
        $task = $taskService->createTask($userA, $wid, ['title' => 'Đặt phòng homestay']);
        self::assertTrue($taskService->toggleComplete($userB, $task['public_id']));

        // 3. Ghi nhận chi phí 300.000₫ do An trả, chia đều cho An & Bình -> An +150k, Bình -150k
        $expService->createExpense($userA, $wid, [
            'plan_id' => (int) $plan['id'],
            'title' => 'Bữa tối hải sản',
            'amount' => '300000',
            'paid_by_user_id' => $a['user_id'],
            'split_method' => 'equal',
            'participant_ids' => [$a['user_id'], $b['user_id']],
        ]);

        $balances = $expService->summarizeBalances($userA, $wid, (int) $plan['id']);
        self::assertSame('150000.00', $balances[$a['user_id']]['net']);
        self::assertSame('-150000.00', $balances[$b['user_id']]['net']);

        // 4. Render các trang giao diện Phase 5
        foreach (['/plans', '/plans/' . $plan['public_id'], '/tasks', '/expenses'] as $url) {
            $appPage = $this->createApp();
            $res = $this->request($appPage, 'GET', $url, cookies: ['ourdays_session' => $a['cookie']]);
            self::assertSame(200, $res->status(), "Trang {$url} phải trả về 200");
        }
    }
}
