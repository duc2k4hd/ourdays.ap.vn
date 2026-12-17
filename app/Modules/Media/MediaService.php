<?php

declare(strict_types=1);

namespace App\Modules\Media;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Support\Ulid;
use RuntimeException;

/**
 * Xử lý tải lên và lưu trữ ảnh riêng tư an toàn:
 * - Allowlist extension & xác minh MIME thực tế bằng finfo + getimagesize
 * - Giới hạn dung lượng (10MB) & tổng pixel (25MP chống decompression bomb)
 * - Tái mã hóa bằng GD để loại bỏ hoàn toàn EXIF/GPS và payload ẩn
 * - Lưu ngoài public/ tại storage/private/ với tên ngẫu nhiên ULID
 */
final class MediaService
{
    private const MAX_BYTES = 10485760; // 10 MB cho ảnh
    private const MAX_VIDEO_BYTES = 52428800; // 50 MB cho video
    private const MAX_PIXELS = 25000000; // 25 MP
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    private const ALLOWED_VIDEO_MIMES = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly AuditLogger $audit,
        private readonly string $privateRoot
    ) {
    }

    /**
     * Tải lên nhiều ảnh và/hoặc video cùng lúc (chuẩn hóa mảng $_FILES dạng multiple hoặc single).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $filesInput
     * @return array{uploaded: list<array<string, mixed>>, errors: list<string>}
     */
    public function uploadMultipleForResource(
        array $actor,
        int $workspaceId,
        int $resourceId,
        array $filesInput,
        string $role = 'gallery',
        ?Request $request = null
    ): array {
        $normalized = $this->normalizeUploadedFiles($filesInput);
        $uploaded = [];
        $errors = [];

        foreach ($normalized as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                $uploaded[] = $this->uploadMediaForResource($actor, $workspaceId, $resourceId, $file, $role, $request);
            } catch (\Throwable $e) {
                $name = basename((string) ($file['name'] ?? 'tệp'));
                $errors[] = "{$name}: " . $e->getMessage();
            }
        }

        return ['uploaded' => $uploaded, 'errors' => $errors];
    }

    /**
     * Tải lên 1 tệp ảnh hoặc video an toàn cho tài nguyên.
     *
     * @param array<string, mixed> $actor
     * @param array{tmp_name: string, name: string, size: int, error: int} $file
     * @return array<string, mixed>
     */
    public function uploadMediaForResource(
        array $actor,
        int $workspaceId,
        int $resourceId,
        array $file,
        string $role = 'gallery',
        ?Request $request = null
    ): array {
        $origName = basename((string) ($file['name'] ?? 'media'));
        $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (in_array($origExt, ['mp4', 'webm', 'mov'], true)) {
            return $this->uploadVideoForResource($actor, $workspaceId, $resourceId, $file, $role, $request);
        }

        return $this->uploadImageForResource($actor, $workspaceId, $resourceId, $file, $role, $request);
    }

    /**
     * Tải lên video riêng tư an toàn (MP4, WebM, MOV, tối đa 50MB).
     *
     * @param array<string, mixed> $actor
     * @param array{tmp_name: string, name: string, size: int, error: int} $file
     * @return array<string, mixed>
     */
    public function uploadVideoForResource(
        array $actor,
        int $workspaceId,
        int $resourceId,
        array $file,
        string $role = 'video',
        ?Request $request = null
    ): array {
        if (!$this->authz->canResource($actor, $resourceId, 'update')) {
            throw new AuthorizationException('Bạn không có quyền tải video lên tài nguyên này.');
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Tải video lên thất bại (kiểm tra giới hạn upload_max_filesize trên server).');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Tệp video tải lên không hợp lệ.');
        }

        $size = (int) filesize($tmpPath);
        if ($size <= 0 || $size > self::MAX_VIDEO_BYTES) {
            throw new RuntimeException('Dung lượng video phải lớn hơn 0 và không vượt quá 50MB.');
        }

        $origName = basename((string) ($file['name'] ?? 'video.mp4'));
        $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($origExt, ['mp4', 'webm', 'mov'], true)) {
            throw new RuntimeException('Chỉ chấp nhận định dạng video MP4, WebM hoặc MOV.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!isset(self::ALLOWED_VIDEO_MIMES[$detectedMime])) {
            throw new RuntimeException('Nội dung tệp không phải video hợp lệ (MIME: ' . $detectedMime . ').');
        }

        $publicId = Ulid::generate();
        $subDir = gmdate('Y/m');
        $targetDir = rtrim($this->privateRoot, '/\\') . '/' . $subDir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0750, true);
        }

        $ext = self::ALLOWED_VIDEO_MIMES[$detectedMime];
        $relPath = $subDir . '/' . $publicId . '.' . $ext;
        $absPath = rtrim($this->privateRoot, '/\\') . '/' . $relPath;

        if (!@move_uploaded_file($tmpPath, $absPath) && !@copy($tmpPath, $absPath)) {
            throw new RuntimeException('Không thể lưu tệp video lên kho lưu trữ riêng tư.');
        }

        $finalSize = (int) filesize($absPath);
        $sha256 = (string) hash_file('sha256', $absPath);
        $now = gmdate('Y-m-d H:i:s');

        $mediaId = $this->db->transaction(function (Database $db) use (
            $publicId, $workspaceId, $actor, $relPath, $origName, $detectedMime, $ext, $finalSize, $sha256, $resourceId, $role, $now
        ): int {
            $db->execute(
                'INSERT INTO media_files (public_id, workspace_id, uploaded_by, disk, storage_path, thumbnail_path, original_name, mime_type, extension, size_bytes, width, height, sha256_hash, is_exif_stripped, created_at)
                 VALUES (:pub, :wid, :uid, :disk, :path, NULL, :orig, :mime, :ext, :size, NULL, NULL, :hash, 0, :now)',
                [
                    'pub' => $publicId,
                    'wid' => $workspaceId,
                    'uid' => (int) $actor['id'],
                    'disk' => 'private',
                    'path' => $relPath,
                    'orig' => mb_substr($origName, 0, 255, 'UTF-8'),
                    'mime' => $detectedMime,
                    'ext' => $ext,
                    'size' => $finalSize,
                    'hash' => $sha256,
                    'now' => $now,
                ]
            );
            $mid = $db->lastInsertId();

            $db->execute(
                'INSERT INTO media_attachments (media_id, resource_id, attachment_role, sort_order, created_at)
                 VALUES (:mid, :rid, :role, 0, :now)',
                ['mid' => $mid, 'rid' => $resourceId, 'role' => $role, 'now' => $now]
            );

            return $mid;
        });

        $this->audit->log((int) $actor['id'], 'media.video_uploaded', 'resource', $resourceId, $workspaceId, 'success', $request, [
            'media_id' => $mediaId,
            'mime' => $detectedMime,
            'size' => $finalSize,
        ]);

        return [
            'id' => $mediaId,
            'public_id' => $publicId,
            'mime_type' => $detectedMime,
            'width' => null,
            'height' => null,
            'size_bytes' => $finalSize,
            'is_video' => true,
        ];
    }

    /**
     * @param array<string, mixed> $filesInput
     * @return list<array{tmp_name: string, name: string, size: int, error: int}>
     */
    private function normalizeUploadedFiles(array $filesInput): array
    {
        if (!isset($filesInput['name'])) {
            return [];
        }

        if (!is_array($filesInput['name'])) {
            return [[
                'name' => (string) ($filesInput['name'] ?? ''),
                'tmp_name' => (string) ($filesInput['tmp_name'] ?? ''),
                'size' => (int) ($filesInput['size'] ?? 0),
                'error' => (int) ($filesInput['error'] ?? UPLOAD_ERR_NO_FILE),
            ]];
        }

        $result = [];
        $count = count($filesInput['name']);
        for ($i = 0; $i < $count; $i++) {
            $result[] = [
                'name' => (string) ($filesInput['name'][$i] ?? ''),
                'tmp_name' => (string) ($filesInput['tmp_name'][$i] ?? ''),
                'size' => (int) ($filesInput['size'][$i] ?? 0),
                'error' => (int) ($filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            ];
        }

        return $result;
    }

    /**
     * Tải lên và gắn ảnh vào một tài nguyên (có kiểm tra quyền update trên tài nguyên).
     *
     * @param array<string, mixed> $actor
     * @param array{tmp_name: string, name: string, size: int, error: int} $file
     * @return array<string, mixed>
     */
    public function uploadImageForResource(
        array $actor,
        int $workspaceId,
        int $resourceId,
        array $file,
        string $role = 'gallery',
        ?Request $request = null
    ): array {
        if (!$this->authz->canResource($actor, $resourceId, 'update')) {
            throw new AuthorizationException('Bạn không có quyền tải ảnh lên tài nguyên này.');
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Tải tệp lên thất bại. Vui lòng thử lại.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Tệp tải lên không hợp lệ.');
        }

        $size = (int) filesize($tmpPath);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new RuntimeException('Dung lượng ảnh phải lớn hơn 0 và không vượt quá 10MB.');
        }

        $origName = basename((string) ($file['name'] ?? 'image'));
        $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($origExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new RuntimeException('Chỉ chấp nhận định dạng ảnh JPG, PNG hoặc WebP.');
        }

        $rawBytes = @file_get_contents($tmpPath);
        if (!is_string($rawBytes) || $rawBytes === '') {
            throw new RuntimeException('Không thể đọc nội dung tệp tải lên.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBytes);
        if (!isset(self::ALLOWED_MIMES[$detectedMime])) {
            throw new RuntimeException('Nội dung tệp không phải hình ảnh hợp lệ (MIME bị từ chối).');
        }

        $imageInfo = @getimagesize($tmpPath);
        if (!is_array($imageInfo) || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw new RuntimeException('Không thể đọc kích thước ảnh.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        if (($width * $height) > self::MAX_PIXELS) {
            throw new RuntimeException('Độ phân giải ảnh quá lớn (tối đa 25 Megapixel).');
        }

        $gdImage = match ($detectedMime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png' => @imagecreatefrompng($tmpPath),
            'image/webp' => @imagecreatefromwebp($tmpPath),
            default => false,
        };
        if ($gdImage === false) {
            throw new RuntimeException('Không thể giải mã dữ liệu hình ảnh.');
        }

        $publicId = Ulid::generate();
        $subDir = gmdate('Y/m');
        $targetDir = rtrim($this->privateRoot, '/\\') . '/' . $subDir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0750, true);
        }

        $ext = self::ALLOWED_MIMES[$detectedMime];
        $relPath = $subDir . '/' . $publicId . '.' . $ext;
        $absPath = rtrim($this->privateRoot, '/\\') . '/' . $relPath;

        $thumbRelPath = $subDir . '/' . $publicId . '_thumb.' . $ext;
        $thumbAbsPath = rtrim($this->privateRoot, '/\\') . '/' . $thumbRelPath;

        try {
            // Tái mã hóa ảnh gốc -> xóa 100% EXIF/GPS & dữ liệu ẩn
            $this->saveGdImage($gdImage, $detectedMime, $absPath);

            // Tạo thumbnail kích thước gọn (tối đa 400px) cho List View nhanh
            $thumbImage = $this->createThumbnail($gdImage, $width, $height, 400);
            $this->saveGdImage($thumbImage, $detectedMime, $thumbAbsPath);
            imagedestroy($thumbImage);
        } finally {
            imagedestroy($gdImage);
        }

        $finalSize = (int) filesize($absPath);
        $sha256 = (string) hash_file('sha256', $absPath);
        $now = gmdate('Y-m-d H:i:s');

        $mediaId = $this->db->transaction(function (Database $db) use (
            $publicId, $workspaceId, $actor, $relPath, $thumbRelPath, $origName, $detectedMime, $ext, $finalSize, $width, $height, $sha256, $resourceId, $role, $now
        ): int {
            $db->execute(
                'INSERT INTO media_files (public_id, workspace_id, uploaded_by, disk, storage_path, thumbnail_path, original_name, mime_type, extension, size_bytes, width, height, sha256_hash, is_exif_stripped, created_at)
                 VALUES (:pub, :wid, :uid, :disk, :path, :thumb, :orig, :mime, :ext, :size, :w, :h, :hash, 1, :now)',
                [
                    'pub' => $publicId,
                    'wid' => $workspaceId,
                    'uid' => (int) $actor['id'],
                    'disk' => 'private',
                    'path' => $relPath,
                    'thumb' => $thumbRelPath,
                    'orig' => mb_substr($origName, 0, 255, 'UTF-8'),
                    'mime' => $detectedMime,
                    'ext' => $ext,
                    'size' => $finalSize,
                    'w' => $width,
                    'h' => $height,
                    'hash' => $sha256,
                    'now' => $now,
                ]
            );
            $mid = $db->lastInsertId();

            $db->execute(
                'INSERT INTO media_attachments (media_id, resource_id, attachment_role, sort_order, created_at)
                 VALUES (:mid, :rid, :role, 0, :now)',
                ['mid' => $mid, 'rid' => $resourceId, 'role' => $role, 'now' => $now]
            );

            return $mid;
        });

        $this->audit->log((int) $actor['id'], 'media.uploaded', 'resource', $resourceId, $workspaceId, 'success', $request, [
            'media_id' => $mediaId,
            'mime' => $detectedMime,
            'size' => $finalSize,
        ]);

        return [
            'id' => $mediaId,
            'public_id' => $publicId,
            'mime_type' => $detectedMime,
            'width' => $width,
            'height' => $height,
            'size_bytes' => $finalSize,
        ];
    }

    /**
     * Tìm tệp media và kiểm tra người dùng có quyền xem ít nhất một tài nguyên cha gắn với tệp đó.
     *
     * @param array<string, mixed> $actor
     * @return array{path: string, mime_type: string}|null
     */
    public function resolveAuthorizedFile(array $actor, string $publicId, bool $thumbnail = false): ?array
    {
        $media = $this->db->fetchOne(
            'SELECT id, storage_path, thumbnail_path, mime_type FROM media_files WHERE public_id = :pub AND deleted_at IS NULL LIMIT 1',
            ['pub' => $publicId]
        );
        if ($media === null) {
            return null;
        }

        $attachments = $this->db->fetchAll(
            'SELECT resource_id FROM media_attachments WHERE media_id = :mid',
            ['mid' => (int) $media['id']]
        );

        $allowed = false;
        foreach ($attachments as $att) {
            if ($this->authz->canResource($actor, (int) $att['resource_id'], 'view')) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            return null;
        }

        $rel = ($thumbnail && !empty($media['thumbnail_path'])) ? (string) $media['thumbnail_path'] : (string) $media['storage_path'];
        $cleanRel = str_replace(['..', '\\'], ['', '/'], ltrim($rel, '/'));
        $absPath = rtrim($this->privateRoot, '/\\') . '/' . $cleanRel;

        if (!is_file($absPath)) {
            return null;
        }

        return [
            'path' => $absPath,
            'mime_type' => (string) $media['mime_type'],
        ];
    }

    /**
     * Xóa vĩnh viễn ảnh/video khỏi CSDL VÀ xóa thẳng tệp gốc + thumbnail trên ổ đĩa cho nhẹ server.
     *
     * @param array<string, mixed> $actor
     */
    public function deleteMediaPermanently(array $actor, string $publicId, ?Request $request = null): void
    {
        $media = $this->db->fetchOne(
            'SELECT id, workspace_id, uploaded_by, storage_path, thumbnail_path, mime_type, size_bytes
             FROM media_files
             WHERE public_id = :pub
             LIMIT 1',
            ['pub' => $publicId]
        );
        if ($media === null) {
            throw new RuntimeException('Không tìm thấy ảnh/video cần xóa.');
        }

        $mediaId = (int) $media['id'];
        $attachments = $this->db->fetchAll(
            'SELECT resource_id FROM media_attachments WHERE media_id = :mid',
            ['mid' => $mediaId]
        );

        $allowed = ((int) $media['uploaded_by']) === ((int) $actor['id']);
        foreach ($attachments as $att) {
            $rid = (int) $att['resource_id'];
            if ($this->authz->canResource($actor, $rid, 'update') || $this->authz->canResource($actor, $rid, 'delete')) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            throw new AuthorizationException('Bạn không có quyền xóa ảnh/video này.');
        }

        $this->db->transaction(static function (Database $db) use ($mediaId): void {
            // Nếu ảnh đang làm ảnh bìa của địa điểm, gỡ khỏi cover_media_id trước
            $db->execute('UPDATE places SET cover_media_id = NULL WHERE cover_media_id = :mid', ['mid' => $mediaId]);
            $db->execute('DELETE FROM media_attachments WHERE media_id = :mid', ['mid' => $mediaId]);
            $db->execute('DELETE FROM media_files WHERE id = :mid', ['mid' => $mediaId]);
        });

        // Xóa tệp vật lý gốc + thumbnail khỏi storage/private/ để giải phóng dung lượng ngay
        foreach ([(string) ($media['storage_path'] ?? ''), (string) ($media['thumbnail_path'] ?? '')] as $rel) {
            if ($rel === '') {
                continue;
            }
            $cleanRel = str_replace(['..', '\\'], ['', '/'], ltrim($rel, '/'));
            $absPath = rtrim($this->privateRoot, '/\\') . '/' . $cleanRel;
            if (is_file($absPath)) {
                @unlink($absPath);
            }
        }

        $this->audit->log((int) $actor['id'], 'media.permanently_deleted', 'media', $mediaId, (int) $media['workspace_id'], 'success', $request, [
            'mime' => $media['mime_type'],
            'freed_bytes' => (int) ($media['size_bytes'] ?? 0),
        ]);
    }

    private function saveGdImage(\GdImage $image, string $mime, string $destPath): void
    {
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($image, $destPath, 86),
            'image/png' => imagepng($image, $destPath, 6),
            'image/webp' => imagewebp($image, $destPath, 84),
            default => false,
        };
        if (!$ok) {
            throw new RuntimeException('Không thể lưu ảnh đã xử lý.');
        }
    }

    private function createThumbnail(\GdImage $src, int $w, int $h, int $maxDim): \GdImage
    {
        if ($w <= $maxDim && $h <= $maxDim) {
            $dst = imagecreatetruecolor($w, $h);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
            return $dst;
        }

        $ratio = min($maxDim / $w, $maxDim / $h);
        $newW = max(1, (int) round($w * $ratio));
        $newH = max(1, (int) round($h * $ratio));

        $dst = imagecreatetruecolor($newW, $newH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
        return $dst;
    }
}
