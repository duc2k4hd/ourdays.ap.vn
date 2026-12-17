<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Xử lý tính toán tiền tệ chính xác theo đơn vị nhỏ nhất dạng số nguyên (minor units).
 * Tuyệt đối không dùng số thực dấu phẩy động (float) cho cộng/trừ/chia tiền.
 * Với VND: scale = 0 (đơn vị 1₫) hoặc chuẩn hóa 2 chữ số thập phân (scale = 2, minor = 100) cho đa tiền tệ.
 */
final class Money
{
    /**
     * Chuyển chuỗi DECIMAL (ví dụ "100000.00" hoặc "100000") sang số nguyên đơn vị nhỏ nhất (scale = 2 -> 10000000).
     */
    public static function toMinorUnits(string|int $amount): int
    {
        $str = trim((string) $amount);
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $str)) {
            throw new InvalidArgumentException("Số tiền không hợp lệ: {$str}");
        }

        $negative = str_starts_with($str, '-');
        if ($negative) {
            $str = substr($str, 1);
        }

        [$whole, $frac] = array_pad(explode('.', $str, 2), 2, '00');
        $frac = str_pad(substr($frac, 0, 2), 2, '0');
        $minor = ((int) $whole) * 100 + (int) $frac;
        return $negative ? -$minor : $minor;
    }

    public static function fromMinorUnits(int $minor): string
    {
        $negative = $minor < 0;
        $abs = abs($minor);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;
        return ($negative ? '-' : '') . sprintf('%d.%02d', $whole, $frac);
    }

    /**
     * Chia đều tổng số tiền (minor units) cho danh sách userId.
     * Phần dư được phân bổ từng đơn vị nhỏ nhất từ đầu danh sách -> Tổng luôn bằng chính xác $totalMinor.
     *
     * @param list<int> $userIds
     * @return array<int, int> map userId => minor units
     */
    public static function splitEqual(int $totalMinor, array $userIds): array
    {
        $count = count($userIds);
        if ($count === 0) {
            throw new InvalidArgumentException('Danh sách người chia chi phí không được rỗng.');
        }

        $base = intdiv($totalMinor, $count);
        $remainder = $totalMinor - ($base * $count);

        $result = [];
        foreach (array_values($userIds) as $idx => $uid) {
            $extra = $idx < $remainder ? 1 : 0;
            $result[$uid] = $base + $extra;
        }
        return $result;
    }

    /**
     * Chia theo trọng số (dùng chung cho chia theo số phần 'shares' hoặc tỷ lệ 'percentage').
     * Dùng phương pháp phần dư lớn nhất (Largest Remainder Method) để tổng các phần luôn bằng chính xác $totalMinor.
     *
     * @param array<int, int|float|string> $weights map userId => weight (> 0)
     * @return array<int, int> map userId => minor units
     */
    public static function splitByWeights(int $totalMinor, array $weights): array
    {
        if ($weights === []) {
            throw new InvalidArgumentException('Trọng số chia chi phí không được rỗng.');
        }

        // Quy trọng số về số nguyên (nhân 10000 để giữ tối đa 4 chữ số thập phân)
        $scaled = [];
        $sumWeight = 0;
        foreach ($weights as $uid => $w) {
            $val = (int) round(((float) $w) * 10000);
            if ($val <= 0) {
                throw new InvalidArgumentException('Trọng số chia phải lớn hơn 0.');
            }
            $scaled[$uid] = $val;
            $sumWeight += $val;
        }

        $allocations = [];
        $remainders = [];
        $allocatedSum = 0;

        foreach ($scaled as $uid => $w) {
            // Dùng bcmath để tránh tràn số nguyên khi tổng tiền lớn
            $numerator = bcmul((string) $totalMinor, (string) $w, 0);
            $quotient = (int) bcdiv($numerator, (string) $sumWeight, 0);
            $rem = (int) bcmod($numerator, (string) $sumWeight);

            $allocations[$uid] = $quotient;
            $remainders[$uid] = $rem;
            $allocatedSum += $quotient;
        }

        $diff = $totalMinor - $allocatedSum;
        arsort($remainders, SORT_NUMERIC);
        foreach (array_keys($remainders) as $uid) {
            if ($diff <= 0) {
                break;
            }
            $allocations[$uid]++;
            $diff--;
        }

        return $allocations;
    }

    /**
     * Xác minh chia theo số tiền chính xác: tổng các phần phải khớp tuyệt đối với tổng khoản chi.
     *
     * @param array<int, string|int> $exactAmounts map userId => decimal amount
     * @return array<int, int> map userId => minor units
     */
    public static function splitExact(int $totalMinor, array $exactAmounts): array
    {
        $result = [];
        $sum = 0;
        foreach ($exactAmounts as $uid => $amt) {
            $m = self::toMinorUnits($amt);
            if ($m < 0) {
                throw new InvalidArgumentException('Số tiền chia không được âm.');
            }
            $result[$uid] = $m;
            $sum += $m;
        }

        if ($sum !== $totalMinor) {
            throw new InvalidArgumentException(sprintf(
                'Tổng các phần chia (%s) không khớp tổng khoản chi (%s).',
                self::fromMinorUnits($sum),
                self::fromMinorUnits($totalMinor)
            ));
        }

        return $result;
    }
}
