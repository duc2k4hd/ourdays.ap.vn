<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Mã hóa đối xứng chuẩn AES-256-GCM cho bí mật lưu CSDL (như SMTP Password / API Key).
 * Encryption key đọc từ biến môi trường APP_KEY (độc lập với cơ sở dữ liệu).
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';

    public static function encrypt(string $plaintext, string $appKey): string
    {
        if ($plaintext === '') {
            return '';
        }
        $key = self::deriveKey($appKey);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new RuntimeException('Không thể mã hóa dữ liệu nhạy cảm.');
        }
        return 'enc:v1:' . base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(string $payload, string $appKey): string
    {
        if ($payload === '') {
            return '';
        }
        if (!str_starts_with($payload, 'enc:v1:')) {
            return $payload;
        }
        $raw = base64_decode(substr($payload, 7), true);
        if (!is_string($raw) || strlen($raw) < 28) {
            throw new RuntimeException('Dữ liệu mã hóa không hợp lệ.');
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $plain = openssl_decrypt($ciphertext, self::CIPHER, self::deriveKey($appKey), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new RuntimeException('Không thể giải mã bí mật (APP_KEY không khớp hoặc dữ liệu bị thay đổi).');
        }
        return $plain;
    }

    private static function deriveKey(string $appKey): string
    {
        $source = $appKey !== '' ? $appKey : 'testing-fallback-key-do-not-use-in-production';
        return hash('sha256', $source, true);
    }
}
