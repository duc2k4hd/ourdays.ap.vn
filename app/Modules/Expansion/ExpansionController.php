<?php

declare(strict_types=1);

namespace App\Modules\Expansion;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use Throwable;

final class ExpansionController
{
    public function __construct(
        private readonly ExpansionService $exp,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    private function targetWsId(Request $request): int
    {
        $active = $request->attribute('active_workspace');
        if (is_array($active) && isset($active['id'])) {
            return (int) $active['id'];
        }
        $list = (array) $request->attribute('workspaces', []);
        return isset($list[0]['id']) ? (int) $list[0]['id'] : 0;
    }

    private function filterWsId(Request $request): ?int
    {
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $active = $request->attribute('active_workspace');
        return (!$isAll && is_array($active)) ? (int) $active['id'] : null;
    }

    public function inbox(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        return Response::html($this->view->render('pages/expansion/inbox', [
            'pageTitle' => 'Lưu nhanh (Inbox)',
            'activeNav' => 'inbox',
            'breadcrumbs' => [['label' => 'Inbox', 'url' => null]],
            'items' => $this->exp->listInbox((int) $user['id']),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app'));
    }

    public function storeInbox(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $text = trim((string) $request->input('content', ''));
        if ($text === '') {
            $this->session->flash('error', 'Vui lòng nhập nội dung cần lưu nhanh.');
            return Response::redirect('/inbox');
        }
        try {
            $this->exp->captureInbox($user, $this->targetWsId($request), $text, (string) $request->input('item_kind', 'note'), is_string($request->input('url')) ? (string) $request->input('url') : null);
            $this->session->flash('success', 'Đã lưu vào Inbox.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/inbox');
    }

    public function convertInbox(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $target = (string) $request->input('target_type', 'task');
        try {
            $this->exp->convertInboxItem($user, (string) ($params['id'] ?? ''), $target);
            $this->session->flash('success', "Đã chuyển mục Inbox sang {$target}.");
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/inbox');
    }

    public function timeline(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        return Response::html($this->view->render('pages/expansion/timeline', [
            'pageTitle' => 'Dòng thời gian (Life Timeline)',
            'activeNav' => 'timeline',
            'breadcrumbs' => [['label' => 'Dòng thời gian', 'url' => null]],
            'entries' => $this->exp->buildLifeTimeline((int) $user['id'], $this->filterWsId($request)),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app'));
    }

    public function insights(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        return Response::html($this->view->render('pages/expansion/insights', [
            'pageTitle' => 'Thống kê cá nhân (Insights)',
            'activeNav' => 'insights',
            'breadcrumbs' => [['label' => 'Thống kê', 'url' => null]],
            'stats' => $this->exp->personalInsights((int) $user['id'], $this->filterWsId($request)),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app'));
    }

    public function modulesSettings(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        return Response::html($this->view->render('pages/expansion/modules', [
            'pageTitle' => 'Quản lý Module',
            'activeNav' => 'settings',
            'activeTab' => 'modules',
            'breadcrumbs' => [['label' => 'Cài đặt', 'url' => '/settings/profile'], ['label' => 'Modules', 'url' => null]],
            'allModules' => ExpansionService::OPTIONAL_MODULES,
            'enabledModules' => $this->exp->getEnabledModules((int) $user['id']),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app'));
    }

    public function updateModules(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $mods = $request->input('modules', []);
        $this->exp->saveEnabledModules((int) $user['id'], is_array($mods) ? array_map('strval', $mods) : [], (string) $request->input('default_home_route', '/dashboard'));
        $this->session->flash('success', 'Đã lưu cấu hình hiển thị module.');
        return Response::redirect('/settings/modules');
    }

    public function habits(Request $request): Response
    {
        return $this->renderSimpleModule($request, 'habits', 'Thói quen (Habits)', 'Theo dõi thói quen tích cực nhẹ nhàng, không áp lực', '/habits', false, false);
    }

    public function storeHabit(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $title = trim((string) $request->input('title', ''));
        if ($title !== '') {
            $this->exp->createHabit($user, $this->targetWsId($request), $title);
            $this->session->flash('success', 'Đã thêm thói quen mới.');
        }
        return Response::redirect('/habits');
    }

    public function goals(Request $request): Response
    {
        return $this->renderSimpleModule($request, 'goals', 'Mục tiêu (Goals)', 'Quản lý mục tiêu cá nhân và mục tiêu chung', '/goals', true, false);
    }

    public function storeGoal(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $title = trim((string) $request->input('title', ''));
        if ($title !== '') {
            $this->exp->createGoal($user, $this->targetWsId($request), ['title' => $title, 'target_date' => $request->input('item_date')]);
            $this->session->flash('success', 'Đã thêm mục tiêu mới.');
        }
        return Response::redirect('/goals');
    }

    public function milestones(Request $request): Response
    {
        return $this->renderSimpleModule($request, 'milestones', 'Cột mốc cuộc sống', 'Lưu lại thành tựu và những lần đầu tiên đáng nhớ', '/milestones', true, false);
    }

    public function storeMilestone(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $title = trim((string) $request->input('title', ''));
        if ($title !== '') {
            $this->exp->createMilestone($user, $this->targetWsId($request), ['title' => $title, 'milestone_date' => $request->input('item_date') ?: date('Y-m-d')]);
            $this->session->flash('success', 'Đã lưu cột mốc mới.');
        }
        return Response::redirect('/milestones');
    }

    public function importantDates(Request $request): Response
    {
        return $this->renderSimpleModule($request, 'important_dates', 'Ngày quan trọng', 'Nhắc ngày gia hạn, bảo dưỡng, lịch hẹn (không lưu số giấy tờ nhạy cảm)', '/important-dates', true, false);
    }

    public function storeImportantDate(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $title = trim((string) $request->input('title', ''));
        if ($title !== '') {
            $this->exp->createImportantDate($user, $this->targetWsId($request), ['title' => $title, 'event_date' => $request->input('item_date') ?: date('Y-m-d')]);
            $this->session->flash('success', 'Đã lưu ngày quan trọng.');
        }
        return Response::redirect('/important-dates');
    }

    public function savedLinks(Request $request): Response
    {
        return $this->renderSimpleModule($request, 'saved_links', 'Đường dẫn đã lưu', 'Lưu nhanh link bài viết, địa điểm, sản phẩm an toàn', '/saved-links', false, true);
    }

    public function storeSavedLink(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->exp->createSavedLink($user, $this->targetWsId($request), (string) $request->input('title', ''), (string) $request->input('url', ''));
            $this->session->flash('success', 'Đã lưu đường dẫn.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/saved-links');
    }

    public function ideas(Request $request): Response
    {
        return $this->renderSimpleModule($request, 'ideas', 'Kho ý tưởng (Ideas)', 'Lưu lại ý tưởng đi chơi, sự kiện, du lịch và cá nhân', '/ideas', false, false);
    }

    public function storeIdea(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $title = trim((string) $request->input('title', ''));
        if ($title !== '') {
            $this->exp->createIdea($user, $this->targetWsId($request), $title);
            $this->session->flash('success', 'Đã lưu ý tưởng mới.');
        }
        return Response::redirect('/ideas');
    }

    private function renderSimpleModule(Request $request, string $table, string $title, string $subtitle, string $postUrl, bool $hasDate, bool $hasUrl): Response
    {
        $user = (array) $request->attribute('auth_user');
        return Response::html($this->view->render('pages/expansion/simple_list', [
            'pageTitle' => $title,
            'subtitle' => $subtitle,
            'activeNav' => $table,
            'breadcrumbs' => [['label' => $title, 'url' => null]],
            'items' => $this->exp->listScoped($table, (int) $user['id'], $this->filterWsId($request)),
            'postUrl' => $postUrl,
            'hasDate' => $hasDate,
            'hasUrl' => $hasUrl,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app'));
    }
}
