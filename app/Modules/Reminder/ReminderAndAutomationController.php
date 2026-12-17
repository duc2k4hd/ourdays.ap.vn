<?php

declare(strict_types=1);

namespace App\Modules\Reminder;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use App\Modules\Automation\AutomationService;
use App\Modules\Calendar\CalendarService;
use App\Modules\Life\LifeService;
use App\Modules\Task\TaskService;
use Throwable;

/**
 * Điều phối các trang Today Center (/today), Upcoming (/upcoming),
 * Smart Reminders (/reminders), Automations (/automations) và Email Preferences (/settings/notifications).
 */
final class ReminderAndAutomationController
{
    public function __construct(
        private readonly Database $db,
        private readonly SmartReminderService $reminders,
        private readonly AutomationService $automations,
        private readonly CalendarService $calendar,
        private readonly LifeService $life,
        private readonly TaskService $tasks,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    private function targetWorkspaceId(Request $request): int
    {
        $active = $request->attribute('active_workspace');
        if (is_array($active) && isset($active['id'])) {
            return (int) $active['id'];
        }
        $list = (array) $request->attribute('workspaces', []);
        return isset($list[0]['id']) ? (int) $list[0]['id'] : 0;
    }

    public function today(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $uid = (int) $user['id'];
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
        $todayYmd = (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');

        $html = $this->view->render('pages/today/index', [
            'pageTitle' => 'Hôm nay',
            'activeNav' => 'today',
            'breadcrumbs' => [['label' => 'Hôm nay', 'url' => null]],
            'todayYmd' => $todayYmd,
            'events' => $this->calendar->aggregateEvents($uid, $todayYmd, $todayYmd, null, $tz),
            'tasks' => $this->tasks->listTasks($uid, null, 'open'),
            'overdueReminders' => $this->reminders->listForUser($uid, 'overdue'),
            'upcomingReminders' => array_slice($this->reminders->listForUser($uid, 'upcoming'), 0, 5),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function upcoming(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $uid = (int) $user['id'];
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
        $now = new \DateTimeImmutable('now', new \DateTimeZone($tz));
        $from = $now->format('Y-m-d');
        $to = $now->modify('+30 days')->format('Y-m-d');

        $html = $this->view->render('pages/upcoming/index', [
            'pageTitle' => 'Sắp tới (30 ngày)',
            'activeNav' => 'upcoming',
            'breadcrumbs' => [['label' => 'Sắp tới', 'url' => null]],
            'events' => $this->calendar->aggregateEvents($uid, $from, $to, null, $tz),
            'birthdays' => array_values(array_filter(
                $this->life->listBirthdays($uid, null, $tz),
                static fn (array $b): bool => (int) $b['days_until'] <= 30
            )),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function reminders(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $bucket = is_string($request->query('bucket')) ? $request->query('bucket') : null;

        $html = $this->view->render('pages/reminders/index', [
            'pageTitle' => 'Lời nhắc thông minh',
            'activeNav' => 'reminders',
            'breadcrumbs' => [['label' => 'Lời nhắc', 'url' => null]],
            'reminders' => $this->reminders->listForUser((int) $user['id'], $bucket),
            'recurrenceTypes' => SmartReminderService::RECURRENCE_TYPES,
            'bucket' => $bucket,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function storeReminder(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'remind_at' => ['required', 'string', 'max:32'],
            'recurrence_type' => ['nullable', 'in:once,daily,weekdays,weekly,monthly,yearly'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tiêu đề và thời điểm nhắc hợp lệ.');
            return Response::redirect('/reminders');
        }
        try {
            $data = $v->validated();
            $data['remind_at'] = str_replace('T', ' ', (string) $data['remind_at']);
            if (strlen($data['remind_at']) === 16) {
                $data['remind_at'] .= ':00';
            }
            $this->reminders->create($user, $this->targetWorkspaceId($request), $data);
            $this->session->flash('success', 'Đã tạo lời nhắc mới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/reminders');
    }

    public function snoozeReminder(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $minutes = max(10, (int) $request->input('minutes', 30));
        $this->reminders->snooze((int) $user['id'], (string) ($params['id'] ?? ''), $minutes);
        $this->session->flash('success', "Đã hoãn lời nhắc thêm {$minutes} phút.");
        return Response::redirect('/reminders');
    }

    public function doneReminder(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $this->reminders->markDone((int) $user['id'], (string) ($params['id'] ?? ''));
        $this->session->flash('success', 'Đã hoàn thành lời nhắc.');
        return Response::redirect('/reminders');
    }

    public function automations(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $rules = $this->db->fetchAll('SELECT * FROM automation_rules WHERE owner_id = :uid ORDER BY id DESC', ['uid' => (int) $user['id']]);
        $html = $this->view->render('pages/automations/index', [
            'pageTitle' => 'Quy tắc tự động hóa (Automations)',
            'activeNav' => 'automations',
            'breadcrumbs' => [['label' => 'Tự động hóa', 'url' => null]],
            'rules' => $rules,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeAutomation(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $v = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'module' => ['required', 'in:birthdays,anniversaries,plans,tasks,places,reminders'],
            'event_type' => ['required', 'string', 'max:80'],
            'template_key' => ['required', 'string', 'max:80'],
            'cooldown_minutes' => ['nullable', 'int'],
        ]);
        if ($v->fails()) {
            $this->session->flash('error', 'Dữ liệu quy tắc tự động hóa không hợp lệ.');
            return Response::redirect('/automations');
        }
        try {
            $this->automations->createRule((int) $user['id'], $this->targetWorkspaceId($request), $v->validated());
            $this->session->flash('success', 'Đã tạo quy tắc tự động hóa mới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/automations');
    }

    public function notificationPreferences(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $pref = $this->db->fetchOne('SELECT * FROM email_preferences WHERE user_id = :uid LIMIT 1', ['uid' => (int) $user['id']]);
        $html = $this->view->render('pages/settings/notifications', [
            'pageTitle' => 'Cài đặt Thông báo & Email',
            'activeNav' => 'settings',
            'activeTab' => 'notifications',
            'breadcrumbs' => [
                ['label' => 'Cài đặt', 'url' => '/settings/profile'],
                ['label' => 'Thông báo & Email', 'url' => null],
            ],
            'pref' => $pref ?: [
                'email_enabled' => 1,
                'daily_digest_enabled' => 1,
                'daily_digest_time' => '07:00',
                'daily_digest_always' => 0,
                'weekly_digest_enabled' => 1,
                'weekend_planner_enabled' => 1,
                'monthly_digest_enabled' => 0,
                'quiet_hours_start' => '',
                'quiet_hours_end' => '',
            ],
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function updateNotificationPreferences(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $uid = (int) $user['id'];
        $in = $request->allInput();
        $now = gmdate('Y-m-d H:i:s');

        $cats = json_encode([
            'reminder' => !empty($in['cat_reminder']),
            'digest' => !empty($in['daily_digest_enabled']),
            'workspace' => !empty($in['cat_workspace']),
        ]);

        $exists = $this->db->fetchOne('SELECT user_id FROM email_preferences WHERE user_id = :u', ['u' => $uid]);
        $params = [
            'en' => !empty($in['email_enabled']) ? 1 : 0,
            'cats' => $cats,
            'dd' => !empty($in['daily_digest_enabled']) ? 1 : 0,
            'dt' => preg_match('/^\d{2}:\d{2}$/', (string) ($in['daily_digest_time'] ?? '')) === 1 ? (string) $in['daily_digest_time'] : '07:00',
            'da' => !empty($in['daily_digest_always']) ? 1 : 0,
            'wd' => !empty($in['weekly_digest_enabled']) ? 1 : 0,
            'wp' => !empty($in['weekend_planner_enabled']) ? 1 : 0,
            'md' => !empty($in['monthly_digest_enabled']) ? 1 : 0,
            'qs' => !empty($in['quiet_hours_start']) ? (string) $in['quiet_hours_start'] : null,
            'qe' => !empty($in['quiet_hours_end']) ? (string) $in['quiet_hours_end'] : null,
            'now' => $now,
            'uid' => $uid,
        ];

        if ($exists !== null) {
            $this->db->execute(
                'UPDATE email_preferences SET email_enabled = :en, categories_json = :cats, daily_digest_enabled = :dd, daily_digest_time = :dt, daily_digest_always = :da, weekly_digest_enabled = :wd, weekend_planner_enabled = :wp, monthly_digest_enabled = :md, quiet_hours_start = :qs, quiet_hours_end = :qe, updated_at = :now WHERE user_id = :uid',
                $params
            );
        } else {
            $this->db->execute(
                'INSERT INTO email_preferences (user_id, email_enabled, categories_json, daily_digest_enabled, daily_digest_time, daily_digest_always, weekly_digest_enabled, weekend_planner_enabled, monthly_digest_enabled, quiet_hours_start, quiet_hours_end, updated_at)
                 VALUES (:uid, :en, :cats, :dd, :dt, :da, :wd, :wp, :md, :qs, :qe, :now)',
                $params
            );
        }

        $this->session->flash('success', 'Đã lưu cấu hình thông báo & email.');
        return Response::redirect('/settings/notifications');
    }
}
