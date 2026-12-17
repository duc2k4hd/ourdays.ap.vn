<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Các phép tính ngày thuần theo quy tắc lịch và múi giờ (không chia mili giây cho 86400000).
 */
final class DateMath
{
    public const DEFAULT_MILESTONES = [30, 100, 365, 500, 1000, 1500, 2000, 3650];

    /**
     * Tính ngày sinh nhật tiếp theo (Dương lịch hoặc Âm lịch Việt Nam) và số ngày đếm ngược.
     *
     * @return array{next_date: string, days_until: int, turning_age: ?int}
     */
    public static function nextBirthday(
        int $day,
        int $month,
        ?int $birthYear,
        string $calendarType = 'solar',
        bool $isLunarLeap = false,
        string $leapDayPolicy = 'feb_28',
        ?DateTimeImmutable $today = null,
        string $timezone = 'Asia/Ho_Chi_Minh'
    ): array {
        $tz = new DateTimeZone($timezone);
        $now = ($today ?? new DateTimeImmutable('now', $tz))->setTimezone($tz)->setTime(0, 0, 0);
        $currentYear = (int) $now->format('Y');

        if ($calendarType === 'lunar') {
            $nextSolar = null;
            for ($ly = $currentYear - 1; $ly <= $currentYear + 2; $ly++) {
                $solar = LunarCalendar::lunarToSolar($day, $month, $ly, $isLunarLeap);
                // Nếu năm đó không có tháng nhuận tương ứng, fallback về tháng thường cùng số
                if ($solar === null && $isLunarLeap) {
                    $solar = LunarCalendar::lunarToSolar($day, $month, $ly, false);
                }
                if ($solar === null) {
                    continue;
                }
                $cand = DateTimeImmutable::createFromFormat('!Y-n-j', "{$solar['year']}-{$solar['month']}-{$solar['day']}", $tz);
                if ($cand !== false && $cand >= $now) {
                    $nextSolar = $cand;
                    break;
                }
            }
            $nextDate = $nextSolar ?? $now;
        } else {
            $cand = self::resolveSolarBirthdayInYear($day, $month, $currentYear, $leapDayPolicy, $tz);
            if ($cand < $now) {
                $cand = self::resolveSolarBirthdayInYear($day, $month, $currentYear + 1, $leapDayPolicy, $tz);
            }
            $nextDate = $cand;
        }

        $daysUntil = (int) $now->diff($nextDate)->days;
        $turningAge = $birthYear !== null ? ((int) $nextDate->format('Y') - $birthYear) : null;

        return [
            'next_date' => $nextDate->format('Y-m-d'),
            'days_until' => $daysUntil,
            'turning_age' => $turningAge,
        ];
    }

    /**
     * Tính thông số ngày kỷ niệm (đếm ngày đã qua, năm/tháng/ngày, mốc sắp tới).
     *
     * @param list<int> $milestones
     * @return array{days_elapsed: int, years: int, months: int, days: int, next_milestone: ?array{days: int, date: string, days_remaining: int}}
     */
    public static function anniversaryStats(
        string $startDateYmd,
        string $countMode = 'one_based',
        array $milestones = self::DEFAULT_MILESTONES,
        ?DateTimeImmutable $today = null,
        string $timezone = 'Asia/Ho_Chi_Minh'
    ): array {
        $tz = new DateTimeZone($timezone);
        $now = ($today ?? new DateTimeImmutable('now', $tz))->setTimezone($tz)->setTime(0, 0, 0);
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDateYmd, $tz);
        if ($start === false) {
            return ['days_elapsed' => 0, 'years' => 0, 'months' => 0, 'days' => 0, 'next_milestone' => null];
        }

        $diff = $start->diff($now);
        $rawDays = (int) $diff->days;
        if ($start > $now) {
            $elapsed = -$rawDays;
        } else {
            $elapsed = $countMode === 'one_based' ? ($rawDays + 1) : $rawDays;
        }

        $nextMilestone = null;
        sort($milestones, SORT_NUMERIC);
        foreach ($milestones as $m) {
            if ($m > $elapsed) {
                $offset = $countMode === 'one_based' ? ($m - 1) : $m;
                $targetDate = $start->modify("+{$offset} days");
                $remaining = (int) $now->diff($targetDate)->days;
                $nextMilestone = [
                    'days' => $m,
                    'date' => $targetDate->format('Y-m-d'),
                    'days_remaining' => $remaining,
                ];
                break;
            }
        }

        return [
            'days_elapsed' => $elapsed,
            'years' => $start <= $now ? $diff->y : 0,
            'months' => $start <= $now ? $diff->m : 0,
            'days' => $start <= $now ? $diff->d : 0,
            'next_milestone' => $nextMilestone,
        ];
    }

    private static function resolveSolarBirthdayInYear(int $day, int $month, int $year, string $leapDayPolicy, DateTimeZone $tz): DateTimeImmutable
    {
        if ($month === 2 && $day === 29 && !checkdate(2, 29, $year)) {
            if ($leapDayPolicy === 'mar_01') {
                return DateTimeImmutable::createFromFormat('!Y-n-j', "{$year}-3-1", $tz);
            }
            return DateTimeImmutable::createFromFormat('!Y-n-j', "{$year}-2-28", $tz);
        }
        $safeDay = min($day, (int) cal_days_in_month(CAL_GREGORIAN, $month, $year));
        return DateTimeImmutable::createFromFormat('!Y-n-j', "{$year}-{$month}-{$safeDay}", $tz);
    }
}
