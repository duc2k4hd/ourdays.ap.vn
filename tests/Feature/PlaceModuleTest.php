<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Place\PlaceRepository;
use App\Modules\Place\PlaceService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class PlaceModuleTest extends TestCase
{
    public function testCreateFilterSearchVietnameseAndVisitHistory(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-pl-1', 'pl1@example.test', 'Tuấn Anh');
        $app = $this->createApp();

        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        $personalWs = (array) $wsRepo->findPersonalForUser($auth['user_id']);
        $wsId = (int) $personalWs['id'];

        // Tạo 2 địa điểm qua API
        $res1 = $this->request(
            $app,
            'POST',
            '/api/v1/places',
            body: [
                'workspace_id' => $wsId,
                'name' => 'Quán cà phê ven hồ Đồ Sơn',
                'address_detail' => 'Đường ven biển, Hải Phòng',
                'latitude' => '20.7200',
                'longitude' => '106.7900',
                'visit_status' => 'want_to_go',
            ],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(201, $res1->status());
        $place1 = json_decode($res1->content(), true)['data'];

        $app2 = $this->createApp();
        $res2 = $this->request(
            $app2,
            'POST',
            '/api/v1/places',
            body: [
                'workspace_id' => $wsId,
                'name' => 'Bảo tàng Hải Phòng',
                'visit_status' => 'visited',
            ],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(201, $res2->status());

        // Tìm kiếm không dấu tiếng Việt ("ca phe ven ho do son")
        $appSearch = $this->createApp();
        $searchRes = $this->request(
            $appSearch,
            'GET',
            '/api/v1/places',
            query: ['q' => 'ca phe ven ho do son'],
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(200, $searchRes->status());
        $items = json_decode($searchRes->content(), true)['data'];
        self::assertCount(1, $items);
        self::assertSame($place1['public_id'], $items[0]['public_id']);

        // Phát hiện trùng lặp theo tên
        $appDup = $this->createApp();
        $dupRes = $this->request(
            $appDup,
            'POST',
            '/api/v1/places/check-duplicates',
            body: ['workspace_id' => $wsId, 'name' => 'Quán cà phê ven hồ Đồ Sơn'],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(200, $dupRes->status());
        self::assertCount(1, json_decode($dupRes->content(), true)['data']);

        // Ghi nhận lịch sử ghé thăm -> tự động tăng visit_count & cập nhật last_visited_at
        /** @var PlaceService $placeService */
        $placeService = $app->container()->get(PlaceService::class);
        /** @var PlaceRepository $placeRepo */
        $placeRepo = $app->container()->get(PlaceRepository::class);
        /** @var UserRepository $userRepo */
        $userRepo = $app->container()->get(UserRepository::class);

        $user = (array) $userRepo->findById($auth['user_id']);
        $placeService->addVisit($user, $place1, [
            'visited_date' => '2026-12-10',
            'companions_text' => 'Gia đình',
            'rating' => 5,
            'review' => 'Gió mát, cảnh đẹp',
        ]);

        $fresh = (array) $placeRepo->findByPublicId($place1['public_id'], $auth['user_id']);
        self::assertSame(1, (int) $fresh['visit_count']);
        self::assertSame('2026-12-10', $fresh['last_visited_at']);
        self::assertSame('visited', $fresh['visit_status']);

        // Render các trang giao diện Địa điểm
        foreach (['/places', '/places/create', '/places/' . $place1['public_id'], '/places/' . $place1['public_id'] . '/edit'] as $url) {
            $appPage = $this->createApp();
            $pageRes = $this->request($appPage, 'GET', $url, cookies: ['ourdays_session' => $auth['cookie']]);
            self::assertSame(200, $pageRes->status(), "Trang {$url} phải trả về 200");
        }
    }

    public function testOptimisticLockingReturnsConflictOnStaleVersion(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-pl-lock', 'pllock@example.test', 'Ngọc Hà');
        $app = $this->createApp();

        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        $createRes = $this->request(
            $app,
            'POST',
            '/api/v1/places',
            body: ['workspace_id' => $wsId, 'name' => 'Tiệm bánh nhỏ'],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        $pubId = json_decode($createRes->content(), true)['data']['public_id'];

        // Cập nhật lần 1 thành công (version 1 -> 2)
        $app2 = $this->createApp();
        $okRes = $this->request(
            $app2,
            'PATCH',
            '/api/v1/places/' . $pubId,
            body: ['name' => 'Tiệm bánh nhỏ mới', 'version' => 1],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(200, $okRes->status());

        // Cập nhật lần 2 gửi version cũ (1) -> phải trả 409 Conflict
        $app3 = $this->createApp();
        $conflictRes = $this->request(
            $app3,
            'PATCH',
            '/api/v1/places/' . $pubId,
            body: ['name' => 'Ghi đè cũ', 'version' => 1],
            headers: ['x-csrf-token' => $auth['csrf'], 'accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(409, $conflictRes->status());
    }
}
