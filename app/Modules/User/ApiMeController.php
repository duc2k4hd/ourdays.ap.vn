<?php

declare(strict_types=1);

namespace App\Modules\User;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Http\Requests\Validator;

final class ApiMeController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Session $session
    ) {
    }

    public function me(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $requestId = (string) ($request->attribute('request_id') ?? '');

        return Response::api(
            success: true,
            message: 'OK',
            data: [
                'id' => $user['public_id'],
                'display_name' => $user['display_name'],
                'email' => $user['email'],
                'google_avatar_url' => $user['google_avatar_url'],
                'locale' => $user['locale'],
                'timezone' => $user['timezone'],
                'theme' => $user['theme'],
                'settings' => [
                    'place_default_view' => $user['place_default_view'] ?? 'list',
                    'sidebar_collapsed' => (bool) ($user['sidebar_collapsed'] ?? false),
                ],
            ],
            requestId: $requestId
        );
    }

    public function updateProfile(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $requestId = (string) ($request->attribute('request_id') ?? '');

        $validator = Validator::make($request->allInput(), [
            'display_name' => ['nullable', 'string', 'min:2', 'max:120'],
            'locale' => ['nullable', 'in:vi,en'],
            'timezone' => ['nullable', 'timezone'],
            'theme' => ['nullable', 'in:light,dark,system'],
        ]);

        if ($validator->fails()) {
            return Response::api(false, 'Dữ liệu không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $requestId);
        }

        $data = array_filter($validator->validated(), static fn (mixed $v): bool => $v !== null);
        if (isset($data['display_name'])) {
            $data['is_display_name_custom'] = 1;
        }

        if ($data !== []) {
            $this->users->updateProfile((int) $user['id'], $data);
        }

        return Response::api(true, 'Đã cập nhật hồ sơ.', data: $data, requestId: $requestId);
    }

    public function updateSettings(Request $request): Response
    {
        $user = (array) $request->attribute('auth_user');
        $requestId = (string) ($request->attribute('request_id') ?? '');

        $validator = Validator::make($request->allInput(), [
            'sidebar_collapsed' => ['nullable', 'bool'],
            'place_default_view' => ['nullable', 'in:list,compact,table,gallery,map'],
        ]);

        if ($validator->fails()) {
            return Response::api(false, 'Cấu hình không hợp lệ.', errors: $validator->errors(), status: 422, requestId: $requestId);
        }

        $data = [];
        $validated = $validator->validated();
        if (array_key_exists('sidebar_collapsed', $validated) && $validated['sidebar_collapsed'] !== null) {
            $data['sidebar_collapsed'] = filter_var($validated['sidebar_collapsed'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if (isset($validated['place_default_view'])) {
            $data['place_default_view'] = $validated['place_default_view'];
        }

        if ($data !== []) {
            $this->users->updateSettings((int) $user['id'], $data);
        }

        return Response::api(true, 'Đã lưu cấu hình.', data: $data, requestId: $requestId);
    }

    public function revokeSession(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $requestId = (string) ($request->attribute('request_id') ?? '');
        $sessionHash = (string) ($params['id'] ?? '');

        if (preg_match('/^[a-f0-9]{64}$/', $sessionHash) !== 1) {
            return Response::api(false, 'Mã phiên không hợp lệ.', status: 400, requestId: $requestId);
        }

        $ok = $this->users->revokeSession((int) $user['id'], $sessionHash);
        if (!$ok) {
            return Response::api(false, 'Không tìm thấy phiên đăng nhập.', status: 404, requestId: $requestId);
        }

        if ($sessionHash === $this->session->currentHash()) {
            $this->session->invalidate();
        }

        return Response::api(true, 'Đã thu hồi phiên đăng nhập.', requestId: $requestId);
    }
}
