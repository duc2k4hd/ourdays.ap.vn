<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Calendar\CalendarService;
use App\Modules\Life\LifeService;
use App\Modules\Notification\NotificationScheduler;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class Phase4LifeModulesTest extends TestCase
{
    public function testContactsBirthdaysAnniversariesCalendarAndIcsExport(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-p4-1', 'p4@example.test', 'Hoàng Lan');
        $app = $this->createApp();

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var LifeService $life */
        $life = $app->container()->get(LifeService::class);
        /** @var CalendarService $cal */
        $cal = $app->container()->get(CalendarService::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        $life->createContact($user, $wsId, ['full_name' => 'Nguyễn Minh Khôi', 'relationship_group' => 'best_friend']);
        $life->createBirthday($user, $wsId, [
            'person_name' => 'Mẹ',
            'birth_day' => 15,
            'birth_month' => 8,
            'calendar_type' => 'lunar',
        ]);
        $life->createAnniversary($user, $wsId, [
            'title' => 'Ngày tốt nghiệp',
            'start_date' => '2024-06-20',
            'count_mode' => 'one_based',
        ]);
        $cal->createEvent($user, $wsId, [
            'title' => 'Họp mặt gia đình',
            'start_date' => date('Y') . '-06-25',
        ]);

        // Lịch tổng hợp bao gồm cả sự kiện, kỷ niệm và xuất ICS hợp lệ
        $events = $cal->aggregateEvents($auth['user_id'], date('Y') . '-06-01', date('Y') . '-06-30', $wsId);
        self::assertGreaterThanOrEqual(2, count($events));

        $appIcs = $this->createApp();
        $icsRes = $this->request($appIcs, 'GET', '/calendar/export.ics', cookies: ['ourdays_session' => $auth['cookie']]);
        self::assertSame(200, $icsRes->status());
        self::assertStringContainsString('BEGIN:VCALENDAR', $icsRes->content());
        self::assertStringContainsString('Họp mặt gia đình', $icsRes->content());

        // Kiểm tra render 5 trang giao diện Phase 4
        foreach (['/contacts', '/birthdays', '/anniversaries', '/calendar', '/notifications'] as $url) {
            $appPage = $this->createApp();
            $res = $this->request($appPage, 'GET', $url, cookies: ['ourdays_session' => $auth['cookie']]);
            self::assertSame(200, $res->status(), "Trang {$url} phải trả về 200");
        }
    }

    public function testNotificationSchedulerIsIdempotentAndDoesNotDuplicate(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-p4-sched', 'sched@example.test', 'Minh Tú');
        $app = $this->createApp();

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var LifeService $life */
        $life = $app->container()->get(LifeService::class);
        /** @var NotificationScheduler $scheduler */
        $scheduler = $app->container()->get(NotificationScheduler::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        $life->createBirthday($user, $wsId, [
            'person_name' => 'Bạn Thân',
            'birth_day' => (int) date('j'),
            'birth_month' => (int) date('n'),
            'calendar_type' => 'solar',
            'reminder_offsets' => [0],
        ]);

        // Đặt next_trigger_at về quá khứ 1 phút để kích hoạt ngay
        $past = gmdate('Y-m-d H:i:s', time() - 60);
        $this->db->execute('UPDATE reminders SET next_trigger_at = :t', ['t' => $past]);

        $queued1 = $scheduler->enqueueDueReminders();
        self::assertSame(1, $queued1);

        // Nếu vì lý do nào đó đặt lại cùng ngày và chạy lại scheduler -> idempotency_key chặn trùng tuyệt đối
        $this->db->execute('UPDATE reminders SET next_trigger_at = :t', ['t' => $past]);
        $queued2 = $scheduler->enqueueDueReminders();
        self::assertSame(0, $queued2);

        $stats = $scheduler->processPendingJobs();
        self::assertSame(1, $stats['sent']);
        self::assertCount(1, $scheduler->listForUser($auth['user_id']));
    }
}
