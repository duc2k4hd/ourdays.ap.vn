<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Calendar\CalendarService;
use App\Modules\Content\ContentService;
use App\Modules\Life\LifeService;
use App\Modules\Place\PlaceRepository;
use App\Modules\Plan\PlanService;
use App\Modules\Task\TaskService;

final class HomeController
{
    public function __construct(
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config,
        private readonly PlaceRepository $places,
        private readonly LifeService $life,
        private readonly CalendarService $calendar,
        private readonly PlanService $plans,
        private readonly TaskService $tasks,
        private readonly ContentService $content
    ) {
    }

    public function index(Request $request): Response
    {
        if ($this->session->userId() !== null) {
            return Response::redirect('/dashboard');
        }
        return Response::redirect('/login');
    }

    public function dashboard(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $userId = (int) $user['id'];
        $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $activeWs = $request->attribute('active_workspace');
        $wsId = (!$isAll && is_array($activeWs)) ? (int) $activeWs['id'] : null;
        $wsLabel = $isAll ? 'Tất cả không gian' : (string) ($activeWs['name'] ?? 'Không gian cá nhân');

        $todayYmd = (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
        $todayEvents = $this->calendar->aggregateEvents($userId, $todayYmd, $todayYmd, $wsId, $tz);
        $openTasks = $this->tasks->listTasks($userId, $wsId, 'open');
        $upcomingBirthdays = array_values(array_filter(
            $this->life->listBirthdays($userId, $wsId, $tz),
            static fn (array $b): bool => (int) $b['days_until'] <= 30
        ));
        $recentPlans = array_slice($this->plans->listPlans($userId, $wsId), 0, 3);
        $recentPlaces = $this->places->searchForUser($userId, ['workspace_id' => $wsId, 'sort' => 'created_desc'], 1, 5)['items'];
        $onThisDay = $this->content->listMemories($userId, $wsId, true, $todayYmd);

        $html = $this->view->render('pages/dashboard', [
            'pageTitle' => 'Tổng quan',
            'activeNav' => 'dashboard',
            'breadcrumbs' => [
                ['label' => $wsLabel, 'url' => '/dashboard'],
                ['label' => 'Tổng quan', 'url' => null],
            ],
            'user' => $user,
            'wsLabel' => $wsLabel,
            'todayEvents' => $todayEvents,
            'openTasks' => array_slice($openTasks, 0, 5),
            'openTasksCount' => count($openTasks),
            'upcomingBirthdays' => array_slice($upcomingBirthdays, 0, 5),
            'recentPlans' => $recentPlans,
            'recentPlaces' => $recentPlaces,
            'onThisDay' => $onThisDay,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function privacy(Request $request): Response
    {
        $html = $this->view->render('pages/legal/privacy', [
            'pageTitle' => 'Chính sách quyền riêng tư',
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function terms(Request $request): Response
    {
        $html = $this->view->render('pages/legal/terms', [
            'pageTitle' => 'Điều khoản sử dụng',
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/auth');

        return Response::html($html);
    }

    public function health(Request $request): Response
    {
        return Response::api(
            success: true,
            message: 'ok',
            data: ['status' => 'healthy'],
            requestId: (string) ($request->attribute('request_id') ?? '')
        );
    }
}
