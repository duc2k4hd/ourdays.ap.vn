<?php

declare(strict_types=1);

namespace App\Modules\Place;

use App\Contracts\MapProviderInterface;

final class LeafletMapProvider implements MapProviderInterface
{
    public function providerName(): string
    {
        return 'leaflet_osm';
    }

    public function clientConfig(): array
    {
        return [
            'provider' => 'leaflet_osm',
            'tile_url' => 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            'attribution' => '&copy; OpenStreetMap contributors',
            'default_center' => [20.8449, 106.6881], // Hải Phòng mặc định
            'default_zoom' => 12,
        ];
    }

    public function externalDirectionsUrl(float $latitude, float $longitude, ?string $label = null): string
    {
        return sprintf('https://www.google.com/maps/search/?api=1&query=%F,%F', $latitude, $longitude);
    }
}
