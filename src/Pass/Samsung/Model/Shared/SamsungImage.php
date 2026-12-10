<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Normalized to flat keys: "logoImage" (url), "logoImage.darkUrl", "logoImage.lightUrl".
 *
 * @phpstan-type SamsungImageType array{url?: string, darkUrl?: string, lightUrl?: string}
 */
class SamsungImage
{
    public function __construct(
        public ?string $darkUrl = null,
        public ?string $lightUrl = null,
        public ?string $url = null,
    ) {
    }
}
