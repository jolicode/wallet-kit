<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Apple;

/**
 * Optional companion of {@see ApplePassProviderInterface}: implement it on the
 * same service to ship localized strings (.lproj/pass.strings) in passes served
 * by the Apple Web Service. Localized images are returned by getPassImages(),
 * under "{locale}.lproj/{image}.png" keys or through ApplePassImages::add(…, locale: 'fr').
 * Strings with non-ASCII characters are written as UTF-16, as Apple asks.
 */
interface ApplePassLocalizationProviderInterface
{
    /**
     * @return array<string, array<string, string>> locale => [key => localized value]
     */
    public function getPassLocalizations(string $passTypeIdentifier, string $serialNumber): array;
}
