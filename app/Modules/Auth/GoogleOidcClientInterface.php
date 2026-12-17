<?php

declare(strict_types=1);

namespace App\Modules\Auth;

interface GoogleOidcClientInterface
{
    public function buildAuthorizationUrl(string $state, string $nonce, string $codeChallenge): string;

    /**
     * Đổi authorization code lấy ID Token, xác thực chữ ký RS256 + claims bắt buộc và trả về payload chuẩn hóa.
     *
     * @return array{sub: string, email: ?string, email_verified: bool, name: ?string, picture: ?string, locale: ?string}
     */
    public function exchangeAndVerifyCode(string $code, string $codeVerifier, string $expectedNonce): array;
}
