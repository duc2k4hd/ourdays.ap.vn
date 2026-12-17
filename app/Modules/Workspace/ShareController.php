<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Place\PlaceService;
use App\Modules\Plan\PlanService;
use App\Support\Ulid;
use Throwable;

/**
 * Điều khiển tạo/xóa link công khai, đổi chế độ riêng tư, thêm/gỡ người xem riêng tư,
 * và phục vụ trang xem công khai /s/{token} không cần đăng nhập.
 */
final class ShareController
{
    public function __construct(
        private readonly PublicShareService $share,
        private readonly Session $session,
        private readonly View $view,
        private readonly Config $config
    ) {
    }

    public function createPublicLink(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $back = $this->safeRedirect($request);
        $res = $this->share->findResourceByPublicId((string) ($params['id'] ?? ''));
        if ($res === null) {
            $this->session->flash('error', 'Không tìm thấy tài nguyên.');
            return Response::redirect($back);
        }

        try {
            $link = $this->share->createOrGetPublicLink($user, (int) $res['id'], $request);
            $url = rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/') . '/s/' . $link['token'];
            $this->session->flash('success', 'Đã tạo link công khai: ' . $url);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    public function revokePublicLink(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $back = $this->safeRedirect($request);
        $res = $this->share->findResourceByPublicId((string) ($params['id'] ?? ''));
        if ($res === null) {
            return Response::redirect($back);
        }

        try {
            $this->share->revokePublicLink($user, (int) $res['id'], $request);
            $this->session->flash('success', 'Đã xóa link công khai. Link cũ không còn truy cập được nữa.');
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    public function updateVisibility(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $back = $this->safeRedirect($request);
        $res = $this->share->findResourceByPublicId((string) ($params['id'] ?? ''));
        if ($res === null) {
            return Response::redirect($back);
        }

        try {
            $vis = (string) $request->input('visibility', 'private');
            $this->share->setVisibility($user, (int) $res['id'], $vis, $request);
            $label = $vis === 'private'
                ? 'Đã chuyển sang chế độ Riêng tư (chỉ bạn và tài khoản được thêm mới xem được).'
                : 'Đã chuyển sang Không gian chung.';
            $this->session->flash('success', $label);
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    public function addUser(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $back = $this->safeRedirect($request);
        $res = $this->share->findResourceByPublicId((string) ($params['id'] ?? ''));
        if ($res === null) {
            return Response::redirect($back);
        }

        try {
            $email = (string) $request->input('email', '');
            $level = (string) $request->input('access_level', 'view');
            $this->share->grantByEmail($user, (int) $res['id'], $email, $level, $request);
            $this->session->flash('success', "Đã cấp quyền truy cập riêng tư cho {$email}.");
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    public function revokeUser(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $back = $this->safeRedirect($request);
        $res = $this->share->findResourceByPublicId((string) ($params['id'] ?? ''));
        if ($res === null) {
            return Response::redirect($back);
        }

        try {
            $targetUserId = (int) ($params['userId'] ?? 0);
            if ($targetUserId > 0) {
                $this->share->revokeUser($user, (int) $res['id'], $targetUserId, $request);
                $this->session->flash('success', 'Đã gỡ quyền truy cập của tài khoản.');
            }
        } catch (Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    /**
     * Trang công khai ai cũng xem được: GET /s/{token}
     */
    public function viewPublic(Request $request, array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        $data = $this->share->resolvePublicToken($token);
        if ($data === null) {
            return Response::html($this->view->render('errors/error', [
                'status' => 404,
                'title' => 'Link chia sẻ không tồn tại hoặc đã bị xóa',
                'message' => 'Chủ sở hữu có thể đã thu hồi link công khai này hoặc đường dẫn không hợp lệ.',
                'requestId' => (string) ($request->attribute('request_id') ?? ''),
            ]), 404);
        }

        $html = $this->view->render('pages/public/share', [
            'share' => $data,
            'priceRanges' => PlaceService::PRICE_RANGES,
            'visitStatuses' => PlaceService::VISIT_STATUSES,
            'planTypes' => PlanService::PLAN_TYPES,
            'planStatuses' => PlanService::STATUSES,
            'appUrl' => rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/'),
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ]);

        return Response::html($html);
    }

    /**
     * Phục vụ ảnh/video trên trang công khai: GET /s/{token}/media/{mediaId}
     */
    public function servePublicMedia(Request $request, array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        $mediaId = (string) ($params['mediaId'] ?? '');
        if (!Ulid::isValid($mediaId)) {
            return new Response('Not Found', 404);
        }

        $wantThumb = $request->query('size') === 'thumb';
        $resolved = $this->share->resolvePublicMedia($token, $mediaId, $wantThumb);
        if ($resolved === null) {
            return new Response('Not Found', 404);
        }

        $filePath = $resolved['path'];
        $fileSize = (int) filesize($filePath);
        $mime = $resolved['mime_type'];
        $rangeHeader = $request->header('Range');

        if (is_string($rangeHeader) && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $m) === 1 && $fileSize > 0) {
            $start = $m[1] !== '' ? (int) $m[1] : 0;
            $end = $m[2] !== '' ? min((int) $m[2], $fileSize - 1) : ($fileSize - 1);
            if ($start > $end || $start >= $fileSize) {
                return new Response('', 416, ['Content-Range' => "bytes */{$fileSize}"]);
            }
            $length = $end - $start + 1;
            $fp = fopen($filePath, 'rb');
            if ($fp === false) {
                return new Response('Internal Server Error', 500);
            }
            fseek($fp, $start);
            $chunk = (string) fread($fp, $length);
            fclose($fp);

            return new Response($chunk, 206, [
                'Content-Type' => $mime,
                'Content-Length' => (string) strlen($chunk),
                'Content-Range' => "bytes {$start}-{$end}/{$fileSize}",
                'Accept-Ranges' => 'bytes',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=600',
            ]);
        }

        $bytes = (string) file_get_contents($filePath);
        return new Response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=600',
        ]);
    }

    private function safeRedirect(Request $request): string
    {
        $raw = trim((string) $request->input('redirect_to', '/dashboard'));
        if ($raw === '' || !str_starts_with($raw, '/') || str_starts_with($raw, '//')) {
            return '/dashboard';
        }
        return $raw;
    }
}
