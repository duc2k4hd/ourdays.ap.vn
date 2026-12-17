<?php

declare(strict_types=1);

namespace App\Contracts;

interface MapProviderInterface
{
    public function providerName(): string;

    /**
     * Cấu hình bản đồ an toàn truyền xuống frontend (không chứa bí mật server).
     *
     * @return array<string, mixed>
     */
    public function clientConfig(): array;

    public function externalDirectionsUrl(float $latitude, float $longitude, ?string $label = null): string;
}
