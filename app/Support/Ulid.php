<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Sinh mã ULID (26 ký tự Crockford Base32, sắp xếp được theo thời gian).
 * Lưu ý: ULID chỉ dùng làm định danh công khai, KHÔNG thay thế kiểm tra phân quyền.
 */
final class Ulid
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(): string
    {
        $timeMs = (int) floor(microtime(true) * 1000);
        $timeChars = '';
        for ($i = 9; $i >= 0; $i--) {
            $mod = $timeMs % 32;
            $timeChars = self::ALPHABET[$mod] . $timeChars;
            $timeMs = intdiv($timeMs, 32);
        }

        $randBytes = random_bytes(10);
        $randChars = '';
        $buffer = 0;
        $bits = 0;
        for ($i = 0; $i < 10; $i++) {
            $buffer = ($buffer << 8) | ord($randBytes[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $randChars .= self::ALPHABET[($buffer >> $bits) & 31];
            }
        }

        return $timeChars . substr($randChars, 0, 16);
    }

    public static function isValid(string $value): bool
    {
        return (bool) preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value);
    }
}
