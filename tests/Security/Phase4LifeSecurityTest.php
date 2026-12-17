<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Calendar\CalendarService;
use App\Modules\Life\LifeService;
use App\Modules\Notification\NotificationScheduler;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class Phase4LifeSecurityTest extends TestCase
{
    public function testPrivateContactsBirthdaysAndCalendarAreIsolatedBetweenUsers(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p4sec-a', 'p4a@example.test', 'User A');
        $b = $this->loginAsFakeGoogleUser('sub-p4sec-b', 'p4b@example.test', 'User B');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var LifeService $life */
        $life = $app->container()->get(LifeService::class);
        /** @var CalendarService $cal */
        $cal = $app->container()->get(CalendarService::class);

        $userA = (array) $users->findById($a['user_id']);
        $wsA = (int) ((array) $wsRepo->findPersonalForUser($a['user_id']))['id'];

        $life->createContact($userA, $wsA, ['full_name' => 'Người liên hệ bí mật của A']);
        $life->createBirthday($userA, $wsA, ['person_name' => 'Sinh nhật bí mật của A', 'birth_day' => 10, 'birth_month' => 5, 'calendar_type' => 'solar']);
        $cal->createEvent($userA, $wsA, ['title' => 'Sự kiện riêng tư của A', 'start_date' => '2026-05-10']);

        // User B không được nhìn thấy bất kỳ dữ liệu nào của A
        self::assertCount(0, $life->listContacts($b['user_id']));
        self::assertCount(0, $life->listBirthdays($b['user_id']));
        self::assertCount(0, $cal->aggregateEvents($b['user_id'], '2026-05-01', '2026-05-31'));
    }

    public function testNotificationWorkerCancelsJobWhenResourceIsDeletedBeforeDelivery(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p4sec-notif', 'p4n@example.test', 'User Notif');
        $app = $this->createApp();

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var LifeService $life */
        $life = $app->container()->get(LifeService::class);
        /** @var NotificationScheduler $scheduler */
        $scheduler = $app->container()->get(NotificationScheduler::class);

        $userA = (array) $users->findById($a['user_id']);
        $wsA = (int) ((array) $wsRepo->findPersonalForUser($a['user_id']))['id'];

        $bday = $life->createBirthday($userA, $wsA, [
            'person_name' => 'Người đã xóa',
            'birth_day' => 1,
            'birth_month' => 1,
            'calendar_type' => 'solar',
            'reminder_offsets' => [0],
        ]);

        // Đưa job vào hàng đợi trước khi xóa mềm tài nguyên
        $past = gmdate('Y-m-d H:i:s', time() - 60);
        $this->db->execute('UPDATE reminders SET next_trigger_at = :t', ['t' => $past]);
        self::assertSame(1, $scheduler->enqueueDueReminders());

        // Xóa mềm tài nguyên trước khi worker chạy
        $this->db->execute('UPDATE resources SET deleted_at = :now WHERE id = :id', ['now' => gmdate('Y-m-d H:i:s'), 'id' => $bday['resource_id']]);

        // Worker kiểm tra lại quyền -> phải HỦY job, KHÔNG gửi thông báo rò rỉ
        $stats = $scheduler->processPendingJobs();
        self::assertSame(0, $stats['sent']);
        self::assertSame(1, $stats['cancelled']);
        self::assertCount(0, $scheduler->listForUser($a['user_id']));
    }
}
