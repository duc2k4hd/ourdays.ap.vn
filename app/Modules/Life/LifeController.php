<?php

declare(strict_types=1);

namespace App\Modules\Life;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use App\Modules\Calendar\CalendarService;
use App\Modules\Media\MediaService;
use App\Modules\Notification\NotificationScheduler;
use Throwable;

final class LifeController
{
    public function __construct(
        private readonly LifeService $life,
        private readonly CalendarService $calendar,
        private readonly NotificationScheduler $notifications,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config,
        private readonly ?MediaService $media = null
    ) {
    }

    private function resolveTargetWorkspaceId(Request $request): int
    {
        $active = $request->attribute('active_workspace');
        if (is_array($active) && isset($active['id'])) {
            return (int) $active['id'];
        }
        $list = (array) $request->attribute('workspaces', []);
        return isset($list[0]['id']) ? (int) $list[0]['id'] : 0;
    }

    private function resolveFilterWorkspaceId(Request $request): ?int
    {
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $active = $request->attribute('active_workspace');
        return (!$isAll && is_array($active)) ? (int) $active['id'] : null;
    }

    // ==================== CONTACTS ====================

    public function contacts(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $wsId = $this->resolveFilterWorkspaceId($request);
        $group = is_string($request->query('group')) ? $request->query('group') : null;
        $q = is_string($request->query('q')) ? $request->query('q') : null;

        $html = $this->view->render('pages/contacts/index', [
            'pageTitle' => 'Mọi người',
            'activeNav' => 'contacts',
            'breadcrumbs' => [['label' => 'Mọi người', 'url' => null]],
            'contacts' => $this->life->listContacts((int) $user['id'], $wsId, $group, $q),
            'groups' => LifeService::RELATIONSHIP_GROUPS,
            'currentGroup' => $group,
            'q' => $q,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function storeContact(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'full_name' => ['required', 'string', 'min:1', 'max:150'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'relationship_group' => ['nullable', 'string', 'max:48'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:191'],
            'hobbies' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', array_values($validator->errors())[0][0] ?? 'Dữ liệu liên hệ không hợp lệ.');
            return Response::redirect('/contacts');
        }

        try {
            $this->life->createContact($user, $this->resolveTargetWorkspaceId($request), $validator->validated(), $request);
            $this->session->flash('success', 'Đã thêm liên hệ mới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/contacts');
    }

    // ==================== BIRTHDAYS ====================

    public function birthdays(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');

        $html = $this->view->render('pages/birthdays/index', [
            'pageTitle' => 'Sinh nhật',
            'activeNav' => 'birthdays',
            'breadcrumbs' => [['label' => 'Sinh nhật', 'url' => null]],
            'birthdays' => $this->life->listBirthdays((int) $user['id'], $this->resolveFilterWorkspaceId($request), $tz),
            'groups' => LifeService::RELATIONSHIP_GROUPS,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function storeBirthday(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'person_name' => ['required', 'string', 'min:1', 'max:150'],
            'nickname' => ['nullable', 'string', 'max:100'],
            'birth_day' => ['required', 'int'],
            'birth_month' => ['required', 'int'],
            'birth_year' => ['nullable', 'int'],
            'calendar_type' => ['required', 'in:solar,lunar'],
            'is_lunar_leap_month' => ['nullable', 'bool'],
            'leap_day_policy' => ['nullable', 'in:feb_28,mar_01'],
            'relationship_group' => ['nullable', 'string', 'max:48'],
            'phone' => ['nullable', 'string', 'max:40'],
            'gift_ideas_text' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', array_values($validator->errors())[0][0] ?? 'Thông tin sinh nhật không hợp lệ.');
            return Response::redirect('/birthdays');
        }

        try {
            $wsId = $this->resolveTargetWorkspaceId($request);
            $created = $this->life->createBirthday($user, $wsId, $validator->validated(), $request);

            // Lưu ảnh đại diện 1:1 (nếu người dùng có tải lên)
            $files = $request->files();
            if ($this->media !== null && !empty($files['avatar']) && is_array($files['avatar']) && ($files['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $uploaded = $this->media->uploadImageForResource($user, $wsId, (int) $created['resource_id'], $files['avatar'], 'avatar', $request);
                $this->life->setBirthdayAvatar((int) $created['id'], (int) $uploaded['id']);
            }

            $this->session->flash('success', 'Đã lưu sinh nhật và thiết lập lịch nhắc tự động.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/birthdays');
    }

    // ==================== ANNIVERSARIES ====================

    public function anniversaries(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');

        $html = $this->view->render('pages/anniversaries/index', [
            'pageTitle' => 'Ngày kỷ niệm',
            'activeNav' => 'anniversaries',
            'breadcrumbs' => [['label' => 'Ngày kỷ niệm', 'url' => null]],
            'anniversaries' => $this->life->listAnniversaries((int) $user['id'], $this->resolveFilterWorkspaceId($request), $tz),
            'categories' => LifeService::ANNIVERSARY_CATEGORIES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function storeAnniversary(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'start_date' => ['required', 'string', 'max:16'],
            'category' => ['nullable', 'string', 'max:48'],
            'count_mode' => ['nullable', 'in:zero_based,one_based'],
            'related_people' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', array_values($validator->errors())[0][0] ?? 'Thông tin ngày kỷ niệm không hợp lệ.');
            return Response::redirect('/anniversaries');
        }

        try {
            $this->life->createAnniversary($user, $this->resolveTargetWorkspaceId($request), $validator->validated(), $request);
            $this->session->flash('success', 'Đã lưu ngày kỷ niệm.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/anniversaries');
    }

    // ==================== CALENDAR ====================

    public function calendar(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
        $monthParam = (string) $request->query('month', date('Y-m'));
        if (preg_match('/^\d{4}-\d{2}$/', $monthParam) !== 1) {
            $monthParam = date('Y-m');
        }

        $from = $monthParam . '-01';
        $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
        $events = $this->calendar->aggregateEvents((int) $user['id'], $from, $to, $this->resolveFilterWorkspaceId($request), $tz);

        $html = $this->view->render('pages/calendar/index', [
            'pageTitle' => 'Lịch',
            'activeNav' => 'calendar',
            'breadcrumbs' => [['label' => 'Lịch', 'url' => null]],
            'month' => $monthParam,
            'events' => $events,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function storeEvent(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'start_date' => ['required', 'string', 'max:16'],
            'end_date' => ['nullable', 'string', 'max:16'],
            'color' => ['nullable', 'string', 'max:16'],
            'location_text' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tiêu đề và ngày bắt đầu sự kiện.');
            return Response::redirect('/calendar');
        }

        try {
            $this->calendar->createEvent($user, $this->resolveTargetWorkspaceId($request), $validator->validated(), $request);
            $this->session->flash('success', 'Đã thêm sự kiện vào lịch.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/calendar');
    }

    public function exportIcs(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
        $from = date('Y-01-01');
        $to = date('Y-12-31');

        $events = $this->calendar->aggregateEvents((int) $user['id'], $from, $to, $this->resolveFilterWorkspaceId($request), $tz);
        $ics = $this->calendar->exportIcs($events, (string) $this->config->get('app.name', 'My Space'));

        return new Response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="calendar-' . date('Y') . '.ics"',
            'Cache-Control' => 'no-store',
        ]);
    }

    // ==================== NOTIFICATIONS ====================

    public function notifications(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/notifications/index', [
            'pageTitle' => 'Thông báo',
            'activeNav' => 'notifications',
            'breadcrumbs' => [['label' => 'Thông báo', 'url' => null]],
            'items' => $this->notifications->listForUser((int) $user['id']),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function markAllNotificationsRead(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $this->notifications->markAllRead((int) $user['id']);
        $this->session->flash('success', 'Đã đánh dấu đọc tất cả thông báo.');
        return Response::redirect('/notifications');
    }
}
