<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;

/**
 * Turns a template image into the public HTTPS URL Google Wallet and Samsung Wallet
 * download it from (Apple Wallet reads the PNG files from the .pkpass instead),
 * e.g. by uploading it to a CDN or object storage.
 */
interface ImageUrlResolverInterface
{
    /**
     * @param string $path local path of the image's largest version (@3x, then @2x, then @1x), without locale
     *
     * @return string|null the public URL, or null to leave the image out of the Google and Samsung payloads
     */
    public function resolve(ApplePassImageEnum $image, string $path): ?string;
}
