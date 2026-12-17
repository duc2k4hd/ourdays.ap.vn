<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DateMath;
use App\Support\LunarCalendar;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class LunarAndDateMathTest extends TestCase
{
    public function testVietnameseLunarCalendarConversionAccuracy(): void
    {
        // Mùng 1 Tết Ất Tỵ 2025 là ngày 29/01/2025 dương lịch
        $tet2025 = LunarCalendar::lunarToSolar(1, 1, 2025, false);
        self::assertSame(['day' => 29, 'month' => 1, 'year' => 2025], $tet2025);

        $back2025 = LunarCalendar::solarToLunar(29, 1, 2025);
        self::assertSame(['day' => 1, 'month' => 1, 'year' => 2025, 'leap' => false], $back2025);

        // Mùng 1 Tết Bính Ngọ 2026 là ngày 17/02/2026 dương lịch
        $tet2026 = LunarCalendar::lunarToSolar(1, 1, 2026, false);
        self::assertSame(['day' => 17, 'month' => 2, 'year' => 2026], $tet2026);
    }

    public function testLeapDayBirthdayPolicyAndUnknownBirthYear(): void
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $today = new DateTimeImmutable('2025-02-01', $tz); // 2025 là năm không nhuận

        $feb28 = DateMath::nextBirthday(29, 2, null, 'solar', false, 'feb_28', $today);
        self::assertSame('2025-02-28', $feb28['next_date']);
        self::assertNull($feb28['turning_age'], 'Không được hiển thị tuổi khi không biết năm sinh.');

        $mar01 = DateMath::nextBirthday(29, 2, 2000, 'solar', false, 'mar_01', $today);
        self::assertSame('2025-03-01', $mar01['next_date']);
        self::assertSame(25, $mar01['turning_age']);
    }

    public function testAnniversaryCountingModesAndMilestones(): void
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $today = new DateTimeImmutable('2026-01-10', $tz);

        $oneBased = DateMath::anniversaryStats('2026-01-01', 'one_based', [30, 100], $today);
        self::assertSame(10, $oneBased['days_elapsed']);
        self::assertSame(30, $oneBased['next_milestone']['days']);
        self::assertSame('2026-01-30', $oneBased['next_milestone']['date']);

        $zeroBased = DateMath::anniversaryStats('2026-01-01', 'zero_based', [30, 100], $today);
        self::assertSame(9, $zeroBased['days_elapsed']);
        self::assertSame('2026-01-31', $zeroBased['next_milestone']['date']);
    }
}
