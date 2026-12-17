<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use App\Http\Requests\Validator;
use App\Support\Str;
use App\Support\Ulid;
use PHPUnit\Framework\TestCase;

final class CoreComponentsTest extends TestCase
{
    public function testRouterPrioritizesStaticRouteOverDynamicRoute(): void
    {
        $router = new Router();
        $router->get('/places/{id}', 'dynamic_handler');
        $router->get('/places/create', 'static_handler');

        $staticMatch = $router->match('GET', '/places/create');
        self::assertNotNull($staticMatch);
        self::assertSame('static_handler', $staticMatch['handler']);

        $dynamicMatch = $router->match('GET', '/places/01JFV3K8M2P9Q4R5S6T7U8V9W0');
        self::assertNotNull($dynamicMatch);
        self::assertSame('dynamic_handler', $dynamicMatch['handler']);
        self::assertSame('01JFV3K8M2P9Q4R5S6T7U8V9W0', $dynamicMatch['params']['id']);
    }

    public function testValidatorEnforcesRulesAndBlocksMassAssignment(): void
    {
        $v = Validator::make(
            [
                'display_name' => '  Trần Thu Hà  ',
                'locale' => 'vi',
                'is_admin' => 1,
                'role' => 'owner',
            ],
            [
                'display_name' => ['required', 'string', 'min:2', 'max:50'],
                'locale' => ['required', 'in:vi,en'],
            ]
        );

        self::assertFalse($v->fails());
        $validated = $v->validated();
        self::assertSame('Trần Thu Hà', $validated['display_name']);
        self::assertArrayNotHasKey('is_admin', $validated);
        self::assertArrayNotHasKey('role', $validated);
    }

    public function testVietnameseNormalizationAndUlid(): void
    {
        self::assertSame('bai bien do son hai phong', Str::normalizeVietnamese('Bãi biển Đồ Sơn, Hải Phòng'));
        self::assertSame('quan-ca-phe-ven-ho', Str::slug('Quán cà phê ven hồ'));

        $ulid = Ulid::generate();
        self::assertTrue(Ulid::isValid($ulid));
        self::assertSame(26, strlen($ulid));
    }
}
