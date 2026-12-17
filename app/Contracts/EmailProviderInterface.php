<?php

declare(strict_types=1);

namespace App\Contracts;

interface EmailProviderInterface
{
    public function name(): string;

    /**
     * Gửi email qua nhà cung cấp và trả về message ID của nhà cung cấp nếu được chấp nhận.
     *
     * @param array<string, mixed> $settings
     * @return array{accepted: bool, message_id: ?string, error_code: ?string, error_message: ?string}
     */
    public function send(
        array $settings,
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array;

    /**
     * Kiểm tra kết nối & xác thực với máy chủ email.
     *
     * @param array<string, mixed> $settings
     * @return array{ok: bool, message: string}
     */
    public function testConnection(array $settings): array;
}
