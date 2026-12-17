<?php

declare(strict_types=1);

namespace App\Modules\Life;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Http\Requests\Validator;
use Throwable;

final class WeddingController
{
    public function __construct(
        private readonly WeddingService $weddings,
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

    private function filterWorkspaceId(Request $request): ?int
    {
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $active = $request->attribute('active_workspace');
        return (!$isAll && is_array($active)) ? (int) $active['id'] : null;
    }

    public function index(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $wsId = $this->filterWorkspaceId($request);
        $tab = (string) $request->query('tab', 'invited_me');
        if (!isset(WeddingService::ENTRY_TYPES[$tab])) {
            $tab = 'invited_me';
        }
        $q = is_string($request->query('q')) ? trim((string) $request->query('q')) : '';

        $html = $this->view->render('pages/weddings/index', [
            'pageTitle' => 'Sổ Đám cưới',
            'activeNav' => 'weddings',
            'breadcrumbs' => [['label' => 'Đám cưới', 'url' => null]],
            'activeTab' => $tab,
            'q' => $q,
            'entries' => $this->weddings->listEntries((int) $user['id'], $wsId, $tab, $q !== '' ? $q : null),
            'stats' => $this->weddings->summaryStats((int) $user['id'], $wsId),
            'groups' => WeddingService::GROUPS,
            'invitedMeStatuses' => WeddingService::INVITED_ME_STATUSES,
            'willInviteStatuses' => WeddingService::WILL_INVITE_STATUSES,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function store(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tab = (string) $request->input('entry_type', 'invited_me');
        if (!isset(WeddingService::ENTRY_TYPES[$tab])) {
            $tab = 'invited_me';
        }

        $v = Validator::make($request->allInput(), [
            'entry_type' => ['required', 'in:invited_me,will_invite'],
            'person_name' => ['required', 'string', 'min:1', 'max:150'],
            'relationship_group' => ['nullable', 'string', 'max:48'],
            'phone' => ['nullable', 'string', 'max:40'],
            'wedding_date' => ['nullable', 'string', 'max:16'],
            'location_text' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'string', 'max:32'],
            'gift_amount' => ['nullable', 'string', 'max:20'],
            'guest_count' => ['nullable', 'int'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($v->fails()) {
            $this->session->flash('error', 'Vui lòng nhập tên người mời / khách mời.');
            return Response::redirect('/weddings?tab=' . $tab);
        }

        try {
            $this->weddings->createEntry($user, $this->targetWorkspaceId($request), $v->validated(), $request);
            $this->session->flash('success', $tab === 'will_invite' ? 'Đã thêm vào danh sách sẽ mời cưới.' : 'Đã lưu vào danh sách đã mời cưới mình.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/weddings?tab=' . $tab);
    }

    public function updateStatus(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tab = (string) $request->input('tab', 'invited_me');
        try {
            $this->weddings->updateStatus(
                $user,
                (string) ($params['id'] ?? ''),
                (string) $request->input('status', ''),
                is_string($request->input('gift_amount')) ? (string) $request->input('gift_amount') : null,
                $request
            );
            $this->session->flash('success', 'Đã cập nhật trạng thái.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/weddings?tab=' . urlencode($tab));
    }

    public function copyToWillInvite(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->weddings->copyToWillInvite($user, (string) ($params['id'] ?? ''), $request);
            $this->session->flash('success', 'Đã thêm vào danh sách "Sẽ mời đám cưới mình" để không bị sót!');
            return Response::redirect('/weddings?tab=will_invite');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/weddings?tab=invited_me');
        }
    }

    public function delete(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $tab = (string) $request->input('tab', 'invited_me');
        try {
            $this->weddings->deleteEntry($user, (string) ($params['id'] ?? ''), $request);
            $this->session->flash('success', 'Đã xóa mục khỏi sổ đám cưới.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/weddings?tab=' . urlencode($tab));
    }
}
