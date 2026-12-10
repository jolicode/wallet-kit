<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * One entry of the "locations" attribute (encoded as a JSON string, at most 10 entries / 1024 characters).
 *
 * @phpstan-type SamsungLocationType array{address: string, name: string, lat?: float, lng?: float}
 */
class Location
{
    public function __construct(
        public string $address,
        public string $name,
        public ?float $lat = null,
        public ?float $lng = null,
        public ?string $geofenceType = null,
        public ?string $message = null,
    ) {
    }
}
