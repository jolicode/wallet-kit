<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Apple;

use Jolicode\WalletKit\Pass\Apple\Model\Personalization;

/**
 * Optional companion of {@see ApplePassProviderInterface}: implement it on the
 * same service to serve personalizable (reward enrollment) passes. The returned
 * personalization is packaged as personalization.json; the pass then needs an
 * NFC payload and a "personalizationLogo.png" image.
 */
interface ApplePassPersonalizationProviderInterface
{
    /**
     * Returns null once the pass has been personalized (or when it is not personalizable).
     */
    public function getPassPersonalization(string $passTypeIdentifier, string $serialNumber): ?Personalization;
}
