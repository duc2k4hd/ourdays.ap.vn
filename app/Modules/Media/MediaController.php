<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Request;
use App\Core\Response;
use App\Support\Ulid;

/**
 * Phục vụ tệp ảnh riêng tư sau khi đã xác thực phiên và kiểm tra quyền tài nguyên cha.
 */
final class MediaController
{
    public function __construct(private readonly MediaService $media)
    {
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

        $bytes = (string) file_get_contents($resolved['path']);
        return new Response($bytes, 200, [
            'Content-Type' => $resolved['mime_type'],
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
