<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Place\PlaceService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class Phase7ExperienceTest extends TestCase
{
    public function testGlobalSearchTrashRestoreAndPersonalDataExport(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-p7-1', 'p7@example.test', 'Đức Anh');
        $app = $this->createApp();

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var PlaceService $places */
        $places = $app->container()->get(PlaceService::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        $place = $places->create($user, $wsId, ['name' => 'Đồi Thiên Văn Kiến An']);

        // 1. Global Search API hỗ trợ tiếng Việt không dấu
        $appSearch = $this->createApp();
        $searchRes = $this->request(
            $appSearch,
            'GET',
            '/api/v1/search',
            query: ['q' => 'doi thien van kien an'],
            headers: ['accept' => 'application/json'],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(200, $searchRes->status());
        $hits = json_decode($searchRes->content(), true)['data'];
        self::assertCount(1, $hits);
        self::assertSame('Đồi Thiên Văn Kiến An', $hits[0]['title']);

        // 2. Xóa mềm -> vào Thùng rác -> Khôi phục thành công
        $places->softDelete($user, $place);
        $appTrash = $this->createApp();
        $trashPage = $this->request($appTrash, 'GET', '/trash', cookies: ['ourdays_session' => $auth['cookie']]);
        self::assertSame(200, $trashPage->status());
        self::assertStringContainsString('Đồi Thiên Văn Kiến An', $trashPage->content());

        $appRestore = $this->createApp();
        $restoreRes = $this->request(
            $appRestore,
            'POST',
            '/trash/' . $place['public_id'] . '/restore',
            body: ['_csrf' => $auth['csrf']],
            cookies: ['ourdays_session' => $auth['cookie']]
        );
        self::assertSame(302, $restoreRes->status());

        // 3. Xuất dữ liệu cá nhân dạng JSON có Cache-Control: no-store
        $appExport = $this->createApp();
        $exportRes = $this->request($appExport, 'GET', '/settings/data/export', cookies: ['ourdays_session' => $auth['cookie']]);
        self::assertSame(200, $exportRes->status());
        self::assertStringContainsString('no-store', (string) $exportRes->header('Cache-Control'));
        $exported = json_decode($exportRes->content(), true);
        self::assertSame('Đức Anh', $exported['profile']['display_name']);
        self::assertCount(1, $exported['places']);

        // 4. Dashboard, Search & Data Settings render mượt
        foreach ([['/dashboard', []], ['/search', ['q' => 'thien']], ['/settings/data', []]] as [$url, $q]) {
            $appP = $this->createApp();
            $pRes = $this->request($appP, 'GET', $url, query: $q, cookies: ['ourdays_session' => $auth['cookie']]);
            self::assertSame(200, $pRes->status());
        }
    }
}
