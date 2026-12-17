<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Request;
use App\Core\Response;
use App\Http\Requests\Validator;
use App\Modules\Permission\AuthorizationService;
use Throwable;

final class ApiWorkspaceController
{
    public function __construct(
        private readonly WorkspaceRepository $repo,
        private readonly WorkspaceService $service,
        private readonly InvitationService $invitations,
        private readonly AuthorizationService $authz
    ) {
    }

    public function index(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        return Response::api(
            success: true,
            message: 'OK',
            data: $this->repo->listForUser((int) $user['id']),
            requestId: (string) ($request->attribute('request_id') ?? '')
        );
    }

    public function store(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');

        $validator = Validator::make($request->allInput(), [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);

        if ($validator->fails()) {
            return Response::api(false, 'Dữ liệu không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $reqId);
        }

        $created = $this->service->createSharedWorkspace($user, $validator->validated(), $request);
        return Response::api(true, 'Đã tạo không gian chia sẻ.', data: $created, status: 201, requestId: $reqId);
    }

    public function invite(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));

        if ($ws === null) {
            return Response::api(false, 'Không tìm thấy không gian làm việc.', status: 404, requestId: $reqId);
        }

        $validator = Validator::make($request->allInput(), [
            'email' => ['required', 'email', 'max:191'],
            'role' => ['required', 'in:manager,editor,contributor,viewer'],
        ]);
        if ($validator->fails()) {
            return Response::api(false, 'Dữ liệu lời mời không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $reqId);
        }

        try {
            $data = $validator->validated();
            $inv = $this->invitations->inviteToWorkspace($user, (int) $ws['id'], (string) $data['email'], (string) $data['role'], $request);
            return Response::api(true, 'Đã tạo lời mời.', data: ['public_id' => $inv['public_id'], 'expires_at' => $inv['expires_at']], status: 201, requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        } catch (Throwable $e) {
            return Response::api(false, $e->getMessage(), status: 400, requestId: $reqId);
        }
    }

    public function updateMemberRole(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));
        $targetUserId = (int) ($params['memberId'] ?? 0);

        if ($ws === null || $targetUserId <= 0) {
            return Response::api(false, 'Không tìm thấy không gian hoặc thành viên.', status: 404, requestId: $reqId);
        }

        $validator = Validator::make($request->allInput(), [
            'role' => ['required', 'in:owner,manager,editor,contributor,viewer'],
        ]);
        if ($validator->fails()) {
            return Response::api(false, 'Vai trò không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $reqId);
        }

        try {
            $this->service->updateMemberRole($user, (int) $ws['id'], $targetUserId, (string) $validator->validated()['role'], $request);
            return Response::api(true, 'Đã cập nhật vai trò thành viên.', requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        } catch (Throwable $e) {
            return Response::api(false, $e->getMessage(), status: 400, requestId: $reqId);
        }
    }

    public function removeMember(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $reqId = (string) ($request->attribute('request_id') ?? '');
        $ws = $this->repo->findByPublicId((string) ($params['id'] ?? ''));
        $targetUserId = (int) ($params['memberId'] ?? 0);

        if ($ws === null || $targetUserId <= 0) {
            return Response::api(false, 'Không tìm thấy không gian hoặc thành viên.', status: 404, requestId: $reqId);
        }

        try {
            $this->service->removeMember($user, (int) $ws['id'], $targetUserId, $request);
            return Response::api(true, 'Đã xóa thành viên khỏi không gian.', requestId: $reqId);
        } catch (AuthorizationException $e) {
            return Response::api(false, $e->getMessage(), status: 403, requestId: $reqId);
        } catch (Throwable $e) {
            return Response::api(false, $e->getMessage(), status: 400, requestId: $reqId);
        }
    }
}
