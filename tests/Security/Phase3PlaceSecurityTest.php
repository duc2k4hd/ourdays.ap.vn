<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Modules\Media\MediaService;
use App\Modules\Place\PlaceService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\ResourceSharingService;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class Phase3PlaceSecurityTest extends TestCase
{
    public function testPrivatePlaceIsolationAndBulkUpdateAuthorization(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-p3-a', 'p3a@example.test', 'User A');
        $b = $this->loginAsFakeGoogleUser('sub-p3-b', 'p3b@example.test', 'User B');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var PlaceService $placeService */
        $placeService = $app->container()->get(PlaceService::class);
        /** @var ResourceSharingService $sharing */
        $sharing = $app->container()->get(ResourceSharingService::class);

        $userA = (array) $users->findById($a['user_id']);
        $userB = (array) $users->findById($b['user_id']);
        $wsA = (array) $wsRepo->findPersonalForUser($a['user_id']);
        $wsB = (array) $wsRepo->findPersonalForUser($b['user_id']);

        // A tạo 2 địa điểm riêng tư, chỉ chia sẻ địa điểm 1 (chỉ xem) cho B
        $pA1 = $placeService->create($userA, (int) $wsA['id'], ['name' => 'Bí mật A1']);
        $pA2 = $placeService->create($userA, (int) $wsA['id'], ['name' => 'Bí mật A2']);
        $pB1 = $placeService->create($userB, (int) $wsB['id'], ['name' => 'Của B']);

        $sharing->grantToUser($userA, (int) $pA1['resource_id'], $b['user_id'], ['view']);

        // Search API của B chỉ thấy pA1 và pB1, KHÔNG bao giờ thấy pA2
        $appSearch = $this->createApp();
        $searchRes = $this->request(
            $appSearch,
            'GET',
            '/api/v1/places',
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $b['cookie']]
        );
        self::assertSame(200, $searchRes->status());
        $names = array_column(json_decode($searchRes->content(), true)['data'], 'name');
        self::assertContains('Bí mật A1', $names);
        self::assertContains('Của B', $names);
        self::assertNotContains('Bí mật A2', $names);

        // B không thể sửa pA1 (chỉ có quyền view) kể cả khi trộn chung với pB1 trong Bulk Update
        $appBulk = $this->createApp();
        $bulkRes = $this->request(
            $appBulk,
            'POST',
            '/api/v1/places/bulk',
            body: [
                'ids' => [$pB1['public_id'], $pA1['public_id']],
                'changes' => ['visit_status' => 'visited'],
            ],
            headers: ['x-csrf-token' => $b['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $b['cookie']]
        );
        self::assertSame(403, $bulkRes->status());
    }

    public function testPrivateMediaDeliveryBlocksUnauthorizedAccessAndMaliciousUploads(): void
    {
        $a = $this->loginAsFakeGoogleUser('sub-med-a', 'meda@example.test', 'Owner Media');
        $b = $this->loginAsFakeGoogleUser('sub-med-b', 'medb@example.test', 'Stranger');

        $app = $this->createApp();
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var PlaceService $placeService */
        $placeService = $app->container()->get(PlaceService::class);
        /** @var MediaService $mediaService */
        $mediaService = $app->container()->get(MediaService::class);

        $userA = (array) $users->findById($a['user_id']);
        $wsA = (array) $wsRepo->findPersonalForUser($a['user_id']);
        $placeA = $placeService->create($userA, (int) $wsA['id'], ['name' => 'Địa điểm có ảnh riêng']);

        // 1. Tạo tệp ảnh PNG hợp lệ tạm bằng GD để test upload & tải qua /media/{id}
        $tmpPng = sys_get_temp_dir() . '/test_place_' . uniqid() . '.png';
        $im = imagecreatetruecolor(40, 40);
        imagepng($im, $tmpPng);
        imagedestroy($im);

        $uploaded = $mediaService->uploadImageForResource($userA, (int) $wsA['id'], (int) $placeA['resource_id'], [
            'tmp_name' => $tmpPng,
            'name' => 'anh-rieng.png',
            'size' => (int) filesize($tmpPng),
            'error' => UPLOAD_ERR_OK,
        ]);
        @unlink($tmpPng);

        // Owner A tải được ảnh (200) kèm X-Content-Type-Options: nosniff
        $appA = $this->createApp();
        $resA = $this->request($appA, 'GET', '/media/' . $uploaded['public_id'], cookies: ['ourdays_session' => $a['cookie']]);
        self::assertSame(200, $resA->status());
        self::assertSame('image/png', $resA->header('Content-Type'));
        self::assertSame('nosniff', $resA->header('X-Content-Type-Options'));

        // Stranger B bị từ chối 403 khi cố tải trực tiếp ảnh riêng tư của A
        $appB = $this->createApp();
        $resB = $this->request($appB, 'GET', '/media/' . $uploaded['public_id'], cookies: ['ourdays_session' => $b['cookie']]);
        self::assertSame(403, $resB->status());

        // 2. Chặn tệp PHP giả mạo đuôi .jpg
        $tmpPhp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fake_php_' . uniqid() . '.jpg';
        file_put_contents($tmpPhp, "<?php echo 'not-an-image'; ?>");
        try {
            $mediaService->uploadImageForResource($userA, (int) $wsA['id'], (int) $placeA['resource_id'], [
                'tmp_name' => $tmpPhp,
                'name' => 'evil.jpg',
                'size' => (int) filesize($tmpPhp),
                'error' => UPLOAD_ERR_OK,
            ]);
            self::fail('Tệp PHP giả mạo ảnh phải bị từ chối.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        } finally {
            @unlink($tmpPhp);
        }

        // Dọn tệp media vừa tạo trong storage/private của test
        $row = $this->db->fetchOne('SELECT storage_path, thumbnail_path FROM media_files WHERE id = :id', ['id' => $uploaded['id']]);
        if ($row !== null) {
            @unlink($this->rootDir . '/storage/private/' . $row['storage_path']);
            if (!empty($row['thumbnail_path'])) {
                @unlink($this->rootDir . '/storage/private/' . $row['thumbnail_path']);
            }
        }
    }
}
