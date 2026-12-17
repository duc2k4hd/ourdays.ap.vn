<?php

declare(strict_types=1);

namespace App\Modules\Plan;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use App\Modules\Expense\ExpenseService;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\PlaceRepository;
use App\Modules\Place\PlaceService;
use App\Modules\Task\TaskService;
use App\Modules\Workspace\PublicShareService;
use App\Modules\Workspace\WorkspaceRepository;
use Throwable;

final class PlanningController
{
    public function __construct(
        private readonly PlanService $plans,
        private readonly TaskService $tasks,
        private readonly ExpenseService $expenses,
        private readonly WorkspaceRepository $workspaces,
        private readonly AuthorizationService $authz,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config,
        private readonly ?PlaceRepository $placeRepo = null,
        private readonly ?PublicShareService $publicShare = null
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

    private function filterWorkspaceId(Request $request): ?int
    {
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $active = $request->attribute('active_workspace');
        return (!$isAll && is_array($active)) ? (int) $active['id'] : null;
    }

    // ==================== PLANS ====================

    public function plans(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $targetWsId = $this->targetWorkspaceId($request);
        $html = $this->view->render('pages/plans/index', [
            'pageTitle' => 'Kế hoạch đi chơi',
            'activeNav' => 'plans',
            'breadcrumbs' => [['label' => 'Kế hoạch', 'url' => null]],
            'plans' => $this->plans->listPlans((int) $user['id'], $this->filterWorkspaceId($request)),
            'workspaceMembers' => $targetWsId > 0 ? $this->workspaces->listMembers($targetWsId) : [],
            'planTypes' => PlanService::PLAN_TYPES,
            'statuses' => PlanService::STATUSES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storePlan(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $raw = $request->allInput();
        $validator = Validator::make($raw, [
            'title' => ['required', 'string', 'min:2', 'max:180'],
            'plan_type' => ['nullable', 'in:solo,group'],
            'description' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'string', 'max:16'],
            'start_time' => ['nullable', 'string', 'max:10'],
            'end_date' => ['nullable', 'string', 'max:16'],
            'remind_before_days' => ['nullable', 'int'],
            'remind_at_start' => ['nullable', 'int'],
            'budget_amount' => ['nullable', 'string', 'max:20'],
            'transport_notes' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:32'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tên kế hoạch hợp lệ.');
            return Response::redirect('/plans');
        }

        try {
            $data = $validator->validated();
            $data['member_user_ids'] = isset($raw['member_user_ids']) && is_array($raw['member_user_ids']) ? $raw['member_user_ids'] : [];
            $data['remind_at_start'] = !empty($raw['remind_at_start']) ? 1 : 0;
            $created = $this->plans->createPlan($user, $this->targetWorkspaceId($request), $data, $request);
            $this->session->flash('success', 'Đã tạo kế hoạch mới (thông báo email tự động qua Cron).');
            return Response::redirect('/plans/' . $created['public_id']);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/plans');
        }
    }

    public function showPlan(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $plan = $this->plans->findByPublicId((string) ($params['id'] ?? ''));

        if ($plan === null || !$this->authz->canResource($user, (int) $plan['resource_id'], 'view')) {
            return Response::html($this->view->render('errors/error', [
                'status' => 404,
                'title' => 'Không tìm thấy kế hoạch',
                'message' => 'Kế hoạch không tồn tại hoặc bạn không có quyền xem.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 404);
        }

        $wsId = (int) $plan['workspace_id'];
        $details = $this->plans->getPlanDetails((int) $plan['id']);
        $availablePlaces = $this->placeRepo !== null
            ? $this->placeRepo->searchForUser((int) $user['id'], ['workspace_id' => $wsId], 1, 100)['items']
            : [];

        $resourceId = (int) $plan['resource_id'];
        $canShare = ((int) ($plan['owner_id'] ?? $plan['organizer_id'] ?? 0) === (int) $user['id'])
            || $this->authz->canResource($user, $resourceId, 'share');

        $html = $this->view->render('pages/plans/show', [
            'pageTitle' => (string) $plan['title'],
            'activeNav' => 'plans',
            'breadcrumbs' => [
                ['label' => 'Kế hoạch', 'url' => '/plans'],
                ['label' => (string) $plan['title'], 'url' => null],
            ],
            'plan' => $plan,
            'details' => $details,
            'durationDays' => PlanService::durationDays($plan),
            'durationLabel' => PlanService::durationLabel($plan),
            'planTypes' => PlanService::PLAN_TYPES,
            'workspaceMembers' => $this->workspaces->listMembers($wsId),
            'availablePlaces' => $availablePlaces,
            'categories' => $this->placeRepo !== null ? $this->placeRepo->listCategories($wsId) : [],
            'provinces' => $this->placeRepo !== null ? $this->placeRepo->listRegions($wsId, 'province') : [],
            'areas' => $this->placeRepo !== null ? $this->placeRepo->listRegions($wsId, 'familiar_area') : [],
            'priceRanges' => PlaceService::PRICE_RANGES,
            'statuses' => PlanService::STATUSES,
            'rsvpStatuses' => PlanService::RSVP_STATUSES,
            'canUpdate' => $this->authz->canResource($user, $resourceId, 'update'),
            'canShare' => $canShare,
            'publicShareLink' => $canShare && $this->publicShare !== null ? $this->publicShare->getActiveLink($resourceId) : null,
            'sharedUsers' => $canShare && $this->publicShare !== null ? $this->publicShare->listSharedUsers($resourceId) : [],
            'appUrl' => rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/'),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function addItinerary(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $plan = $this->plans->findByPublicId((string) ($params['id'] ?? ''));
        if ($plan === null) {
            return Response::redirect('/plans');
        }

        try {
            $this->plans->addItineraryItem($user, $plan, $request->allInput(), $request);
            $msg = ((string) $request->input('place_mode', '')) === 'new'
                ? 'Đã tạo địa điểm mới vào hệ thống và thêm vào lịch trình.'
                : 'Đã thêm mốc vào lịch trình.';
            $this->session->flash('success', $msg);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/plans/' . $plan['public_id']);
    }

    public function addMember(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $plan = $this->plans->findByPublicId((string) ($params['id'] ?? ''));
        if ($plan === null) {
            return Response::redirect('/plans');
        }

        try {
            $memberId = (int) $request->input('user_id', 0);
            if ($memberId <= 0) {
                throw new \RuntimeException('Vui lòng chọn thành viên hợp lệ.');
            }
            $this->plans->addMember($user, $plan, $memberId);
            $this->session->flash('success', 'Đã thêm thành viên vào nhóm đi chơi (sẽ tự động nhận email nhắc lịch qua Cron).');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/plans/' . $plan['public_id']);
    }

    public function updateRsvp(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $plan = $this->plans->findByPublicId((string) ($params['id'] ?? ''));
        if ($plan === null) {
            return Response::redirect('/plans');
        }

        try {
            $this->plans->setRsvp($user, $plan, (string) $request->input('rsvp_status', 'accepted'));
            $this->session->flash('success', 'Đã cập nhật trạng thái tham gia.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/plans/' . $plan['public_id']);
    }

    // ==================== TASKS ====================

    public function tasks(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $filter = is_string($request->query('filter')) ? $request->query('filter') : null;
        $html = $this->view->render('pages/tasks/index', [
            'pageTitle' => 'Công việc',
            'activeNav' => 'tasks',
            'breadcrumbs' => [['label' => 'Công việc', 'url' => null]],
            'tasks' => $this->tasks->listTasks((int) $user['id'], $this->filterWorkspaceId($request), $filter),
            'currentFilter' => $filter,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeTask(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'due_date' => ['nullable', 'string', 'max:16'],
            'priority' => ['nullable', 'int'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tiêu đề công việc.');
            return Response::redirect('/tasks');
        }

        try {
            $this->tasks->createTask($user, $this->targetWorkspaceId($request), $validator->validated(), $request);
            $this->session->flash('success', 'Đã thêm công việc mới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/tasks');
    }

    public function toggleTask(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->tasks->toggleComplete($user, (string) ($params['id'] ?? ''));
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/tasks');
    }

    // ==================== EXPENSES ====================

    public function expenses(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $wsId = $this->filterWorkspaceId($request);
        $targetWsId = $this->targetWorkspaceId($request);

        $html = $this->view->render('pages/expenses/index', [
            'pageTitle' => 'Chi phí chung',
            'activeNav' => 'expenses',
            'breadcrumbs' => [['label' => 'Chi phí', 'url' => null]],
            'expenses' => $this->expenses->listExpenses((int) $user['id'], $wsId),
            'balances' => $targetWsId > 0 ? $this->expenses->summarizeBalances($user, $targetWsId) : [],
            'members' => $targetWsId > 0 ? $this->workspaces->listMembers($targetWsId) : [],
            'categories' => ExpenseService::CATEGORIES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function storeExpense(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $validator = Validator::make($request->allInput(), [
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'amount' => ['required', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:48'],
            'split_method' => ['nullable', 'in:equal,exact,percentage,shares'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tên khoản chi và số tiền hợp lệ.');
            return Response::redirect('/expenses');
        }

        $wsId = $this->targetWorkspaceId($request);
        $members = $this->workspaces->listMembers($wsId);
        $participantIds = array_map(static fn (array $m): int => (int) $m['user_id'], $members);

        try {
            $data = $validator->validated();
            $data['participant_ids'] = $participantIds !== [] ? $participantIds : [(int) $user['id']];
            $this->expenses->createExpense($user, $wsId, $data, $request);
            $this->session->flash('success', 'Đã ghi nhận khoản chi và tự động chia đều chính xác.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/expenses');
    }
}
