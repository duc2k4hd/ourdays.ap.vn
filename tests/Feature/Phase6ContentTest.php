<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Content\ContentService;
use App\Modules\Place\ConflictException;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\WorkspaceRepository;
use Tests\TestCase;

final class Phase6ContentTest extends TestCase
{
    public function testMemoriesOnThisDayNoteVersioningWishlistToPlanAndPages(): void
    {
        $auth = $this->loginAsFakeGoogleUser('sub-p6-1', 'p6@example.test', 'Thu Trang');
        $app = $this->createApp();

        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        /** @var WorkspaceRepository $wsRepo */
        $wsRepo = $app->container()->get(WorkspaceRepository::class);
        /** @var ContentService $content */
        $content = $app->container()->get(ContentService::class);

        $user = (array) $users->findById($auth['user_id']);
        $wsId = (int) ((array) $wsRepo->findPersonalForUser($auth['user_id']))['id'];

        // 1. Kỷ niệm năm trước đúng ngày 17/12 -> xuất hiện trong On This Day
        $content->createMemory($user, $wsId, [
            'title' => 'Chuyến đi Đà Lạt 2024',
            'memory_date' => '2024-12-17',
            'visibility' => 'private',
        ]);
        $otd = $content->listMemories($auth['user_id'], $wsId, true, '2026-12-17');
        self::assertCount(1, $otd);
        self::assertSame('Chuyến đi Đà Lạt 2024', $otd[0]['title']);

        // 2. Ghi chú + Optimistic Locking + lịch sử phiên bản
        $note = $content->createNote($user, $wsId, ['title' => 'Nháp du lịch', 'content_markdown' => '- [ ] Mua vé']);
        $v2 = $content->updateNote($user, $note['public_id'], 'Nháp du lịch v2', '- [x] Đã mua vé', 1);
        self::assertSame(2, $v2);

        try {
            $content->updateNote($user, $note['public_id'], 'Ghi đè cũ', 'Cũ', 1);
            self::fail('Cập nhật với version cũ phải ném ConflictException.');
        } catch (ConflictException) {
            self::assertTrue(true);
        }

        // 3. Chuyển Wishlist thành Plan thực tế
        $wl = $content->createWishlistItem($user, $wsId, ['title' => 'Săn mây Tà Xùa', 'estimated_cost' => '2500000']);
        $plan = $content->convertWishlistToPlan($user, $wl['public_id']);
        self::assertSame('Săn mây Tà Xùa', $plan['title']);

        // 4. Render 5 trang giao diện Phase 6
        foreach (['/memories', '/notes', '/wishlists', '/gifts', '/collections'] as $url) {
            $appPage = $this->createApp();
            $res = $this->request($appPage, 'GET', $url, cookies: ['ourdays_session' => $auth['cookie']]);
            self::assertSame(200, $res->status(), "Trang {$url} phải trả về 200");
        }
    }
}
