<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Search\SearchService;
use App\Modules\Trash\TrashService;
use App\Modules\User\DataExportService;
use App\Modules\Workspace\AuthorizationException;
use Throwable;

final class SystemFeaturesController
{
    public function __construct(
        private readonly SearchService $search,
        private readonly TrashService $trash,
        private readonly DataExportService $exporter,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    private function filterWorkspaceId(Request $request): ?int
    {
        $isAll = (bool) $request->attribute('is_all_workspaces', false);
        $active = $request->attribute('active_workspace');
        return (!$isAll && is_array($active)) ? (int) $active['id'] : null;
    }

    public function searchPage(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $q = trim((string) $request->query('q', ''));
        $results = $q !== '' ? $this->search->search((int) $user['id'], $q, $this->filterWorkspaceId($request)) : [];

        $html = $this->view->render('pages/search/index', [
            'pageTitle' => 'Tìm kiếm',
            'activeNav' => 'search',
            'breadcrumbs' => [['label' => 'Tìm kiếm', 'url' => null]],
            'q' => $q,
            'results' => $results,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function apiSearch(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $q = trim((string) $request->query('q', ''));
        $wsId = $request->query('workspace_id') !== null ? (int) $request->query('workspace_id') : null;
        $results = $q !== '' ? $this->search->search((int) $user['id'], $q, $wsId, 20) : [];

        return Response::api(
            success: true,
            message: 'OK',
            data: $results,
            requestId: (string) ($request->attribute('request_id') ?? '')
        );
    }

    public function trashPage(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $html = $this->view->render('pages/trash/index', [
            'pageTitle' => 'Thùng rác',
            'activeNav' => 'trash',
            'breadcrumbs' => [['label' => 'Thùng rác', 'url' => null]],
            'items' => $this->trash->listTrashed($user, $this->filterWorkspaceId($request)),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function restoreTrash(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->trash->restore($user, (string) ($params['id'] ?? ''), $request);
            $this->session->flash('success', 'Đã khôi phục tài nguyên từ thùng rác.');
        } catch (AuthorizationException $e) {
            return Response::html($e->getMessage(), 403);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/trash');
    }

    public function forceDeleteTrash(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        try {
            $this->trash->forceDelete($user, (string) ($params['id'] ?? ''), $request);
            $this->session->flash('success', 'Đã xóa vĩnh viễn tài nguyên.');
        } catch (AuthorizationException $e) {
            if ($request->expectsJson()) {
                return Response::api(false, $e->getMessage(), status: 403, requestId: (string) ($request->attribute('request_id') ?? ''));
            }
            return Response::html($e->getMessage(), 403);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect('/trash');
    }

    public function dataSettings(Request $request): Response
    {
        $html = $this->view->render('pages/settings/data', [
            'pageTitle' => 'Dữ liệu cá nhân',
            'activeNav' => 'settings',
            'activeTab' => 'data',
            'breadcrumbs' => [
                ['label' => 'Cài đặt', 'url' => '/settings/profile'],
                ['label' => 'Dữ liệu cá nhân', 'url' => null],
            ],
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ], 'layouts/app');
        return Response::html($html);
    }

    public function exportData(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $data = $this->exporter->exportPersonalData($user, $request);
        $json = (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return new Response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="personal-data-' . date('Ymd') . '.json"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
