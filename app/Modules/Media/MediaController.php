<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Support\Ulid;
use Throwable;

/**
 * Phục vụ tệp ảnh/video riêng tư và xóa vĩnh viễn tệp media sau khi xác thực quyền.
 */
final class MediaController
{
    public function __construct(
        private readonly MediaService $media,
        private readonly ?Session $session = null
    ) {
    }

    public function serve(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $publicId = (string) ($params['id'] ?? '');
        if (!Ulid::isValid($publicId)) {
            return new Response('Not Found', 404);
        }

        $wantThumb = $request->query('size') === 'thumb';
        $resolved = $this->media->resolveAuthorizedFile($user, $publicId, $wantThumb);
        if ($resolved === null) {
            return new Response('Forbidden', 403);
        }

        $filePath = $resolved['path'];
        $fileSize = (int) filesize($filePath);
        $mime = $resolved['mime_type'];
        $rangeHeader = $request->header('Range');

        // Hỗ trợ HTTP Range (206 Partial Content) cho tua video mượt trên mọi trình duyệt
        if (is_string($rangeHeader) && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $m) === 1 && $fileSize > 0) {
            $start = $m[1] !== '' ? (int) $m[1] : 0;
            $end = $m[2] !== '' ? min((int) $m[2], $fileSize - 1) : ($fileSize - 1);
            if ($start > $end || $start >= $fileSize) {
                return new Response('', 416, [
                    'Content-Range' => "bytes */{$fileSize}",
                ]);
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
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        $bytes = (string) file_get_contents($filePath);
        return new Response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function delete(Request $request, array $params): Response
    {
        $user = (array) $request->attribute('auth_user');
        $publicId = (string) ($params['id'] ?? '');
        $back = trim((string) $request->input('redirect_to', '/places'));
        if ($back === '' || !str_starts_with($back, '/') || str_starts_with($back, '//')) {
            $back = '/places';
        }

        if (!Ulid::isValid($publicId)) {
            $this->session?->flash('error', 'Mã ảnh/video không hợp lệ.');
            return Response::redirect($back);
        }

        try {
            $this->media->deleteMediaPermanently($user, $publicId, $request);
            $this->session?->flash('success', 'Đã xóa vĩnh viễn ảnh/video khỏi máy chủ.');
        } catch (Throwable $e) {
            $this->session?->flash('error', $e->getMessage());
        }

        return Response::redirect($back);
    }
}
