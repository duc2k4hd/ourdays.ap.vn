<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Expansion\ExpansionService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class ExpansionModulesTest extends TestCase
{
    public function testInboxCaptureConvertHabitsGoalsTimelineInsightsAndModules(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-exp-1', 'exp1@example.test', 'Minh Khang');
        $app = $this->createApp();

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var ExpansionService $exp */
        $exp = $app->container()->get(ExpansionService::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        // 1. Lưu nhanh Inbox và chuyển trực tiếp thành Địa điểm
        $inboxPubId = $exp->captureInbox($user, $wsId, 'Quán bún cá cay Lê Lợi', 'place');
        $placePubId = $exp->convertInboxItem($user, $inboxPubId, 'place');
        self::assertNotEmpty($placePubId);
        self::assertCount(0, $exp->listInbox($auth['user_id']));

        // 2. Tạo thói quen, mục tiêu, cột mốc, ngày quan trọng, link, ý tưởng
        $habitId = $exp->createHabit($user, $wsId, 'Đọc sách 20 phút');
        $exp->logHabitToday($auth['user_id'], $habitId, '2026-12-17');
        $exp->createGoal($user, $wsId, ['title' => 'Hoàn thành dự án lớn']);
        $exp->createMilestone($user, $wsId, ['title' => 'Ra mắt nền tảng v1.0', 'milestone_date' => '2026-12-17']);
        $exp->createImportantDate($user, $wsId, ['title' => 'Gia hạn tên miền', 'event_date' => '2027-01-15']);
        $exp->createSavedLink($user, $wsId, 'Tài liệu PHP', 'https://www.php.net');
        $exp->createIdea($user, $wsId, 'Dã ngoại cuối tuần');

        // 3. Life Timeline & Personal Insights trả số liệu thật chính xác
        $timeline = $exp->buildLifeTimeline($auth['user_id'], $wsId);
        self::assertGreaterThanOrEqual(1, count($timeline));

        $insights = $exp->personalInsights($auth['user_id'], $wsId);
        self::assertSame(1, $insights['places_saved']);
        self::assertSame(1, $insights['goals_total']);
        self::assertSame(1, $insights['milestones_total']);

        // 4. Module Manager lưu cấu hình bật/tắt module
        $exp->saveEnabledModules($auth['user_id'], ['places', 'calendar', 'inbox']);
        self::assertSame(['places', 'calendar', 'inbox'], $exp->getEnabledModules($auth['user_id']));

        // 5. Render toàn bộ trang mở rộng trả 200
        foreach (['/inbox', '/habits', '/goals', '/milestones', '/important-dates', '/saved-links', '/ideas', '/timeline', '/insights', '/settings/modules'] as $url) {
            $appP = $this->createApp();
            self::assertSame(200, $this->request($appP, 'GET', $url, cookies: ['ourdays_session' => $auth['cookie']])->status(), "Trang {$url} phải trả về 200");
        }
    }
}
