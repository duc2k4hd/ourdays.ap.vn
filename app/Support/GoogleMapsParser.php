<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Trích xuất chính xác Vĩ độ (Latitude) & Kinh độ (Longitude) từ mọi dạng link Google Maps,
 * bao gồm cả link rút gọn từ app điện thoại (maps.app.goo.gl, goo.gl/maps, g.co).
 * Có allowlist tên miền Google nghiêm ngặt chống SSRF.
 */
final class GoogleMapsParser
{
    private const ALLOWED_HOSTS = [
        'maps.app.goo.gl',
        'goo.gl',
        'g.co',
        'maps.google.com',
        'www.google.com',
        'google.com',
        'www.google.com.vn',
        'google.com.vn',
    ];

    /**
     * @return array{latitude: float, longitude: float, resolved_url: string}|null
     */
    public static function extractCoordinates(string $rawUrl, bool $resolveShortLinks = true): ?array
    {
        $url = trim($rawUrl);
        if ($url === '' || (!str_starts_with($url, 'https://') && !str_starts_with($url, 'http://'))) {
            return null;
        }

        // 1. Thử trích xuất trực tiếp từ URL gốc
        $coords = self::parseFromUrlString($url);
        if ($coords !== null) {
            return [
                'latitude' => $coords[0],
                'longitude' => $coords[1],
                'resolved_url' => $url,
            ];
        }

        if (!$resolveShortLinks || !self::isAllowedGoogleHost($url)) {
            return null;
        }

        // 2. Giải mã link rút gọn (maps.app.goo.gl / goo.gl / g.co) theo từng hop có kiểm soát SSRF
        $resolved = self::resolveGoogleRedirects($url);
        if ($resolved === null) {
            return null;
        }

        $coords = self::parseFromUrlString($resolved);
        if ($coords !== null) {
            return [
                'latitude' => $coords[0],
                'longitude' => $coords[1],
                'resolved_url' => $resolved,
            ];
        }

        return null;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    public static function parseFromUrlString(string $url): ?array
    {
        $decoded = urldecode($url);

        // Ưu tiên 1: !3dLAT!4dLNG (tọa độ ghim chính xác của địa điểm trên Google Maps)
        if (preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $decoded, $m) === 1) {
            $pair = self::validatePair((float) $m[1], (float) $m[2]);
            if ($pair !== null) {
                return $pair;
            }
        }

        // Ưu tiên 2: tham số ?q=LAT,LNG / &query= / &ll= / &center= / &daddr=
        if (preg_match('/[?&](?:q|query|ll|center|daddr)=(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/i', $decoded, $m) === 1) {
            $pair = self::validatePair((float) $m[1], (float) $m[2]);
            if ($pair !== null) {
                return $pair;
            }
        }

        // Ưu tiên 3: /maps/search/LAT,+LNG hoặc /maps/place/LAT,LNG
        if (preg_match('#/maps/(?:search|place)/(-?\d{1,2}\.\d+),\s*\+?(-?\d{1,3}\.\d+)#i', $decoded, $m) === 1) {
            $pair = self::validatePair((float) $m[1], (float) $m[2]);
            if ($pair !== null) {
                return $pair;
            }
        }

        // Ưu tiên 4: @LAT,LNG,17z (tâm khung bản đồ)
        if (preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $decoded, $m) === 1) {
            $pair = self::validatePair((float) $m[1], (float) $m[2]);
            if ($pair !== null) {
                return $pair;
            }
        }

        return null;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private static function validatePair(float $lat, float $lng): ?array
    {
        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return null;
        }
        return [round($lat, 7), round($lng, 7)];
    }

    private static function isAllowedGoogleHost(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true)) {
            return false;
        }
        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    private static function resolveGoogleRedirects(string $startUrl): ?string
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $current = $startUrl;
        for ($hop = 0; $hop < 5; $hop++) {
            if (!self::isAllowedGoogleHost($current)) {
                return null;
            }

            $ch = curl_init($current);
            if ($ch === false) {
                return null;
            }

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_NOBODY => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; OurDaysMapResolver/1.0)',
            ]);

            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (!is_string($response) || $status < 300 || $status >= 400) {
                return $current;
            }

            if (preg_match('/^location:\s*(\S+)/im', $response, $m) !== 1) {
                return $current;
            }

            $next = trim($m[1]);
            if (str_starts_with($next, '/')) {
                $parts = parse_url($current);
                $next = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? 'www.google.com') . $next;
            }

            $current = $next;
            if (self::parseFromUrlString($current) !== null) {
                return $current;
            }
        }

        return $current;
    }
}
