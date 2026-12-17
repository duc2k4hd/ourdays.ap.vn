<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SafeMarkdown;
use PHPUnit\Framework\TestCase;

final class SafeMarkdownTest extends TestCase
{
    public function testBlocksHtmlAndJavascriptInjectionWhileRenderingSafeMarkdown(): void
    {
        $md = "# Tiêu đề\n- [x] **Hoàn thành**\n<script>alert(1)</script>\n[Bấm](javascript:alert(2))\n[An toàn](https://ourdays.ap.vn)";
        $html = SafeMarkdown::toHtml($md);

        self::assertStringContainsString('<h2>Tiêu đề</h2>', $html);
        self::assertStringContainsString('<strong>Hoàn thành</strong>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringContainsString('href="https://ourdays.ap.vn"', $html);
    }
}
