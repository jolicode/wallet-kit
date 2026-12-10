<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Apple;

/**
 * Receives the sign-up data a user entered for a personalizable pass
 * (POST /v1/passes/{passTypeIdentifier}/{serialNumber}/personalize).
 *
 * Apple does not authenticate this request: treat the data as untrusted user
 * input. The usual flow is to store it, update the pass (removing its
 * personalization) and push the update to the device.
 */
interface ApplePersonalizationHandlerInterface
{
    /**
     * @param array{emailAddress?: string, familyName?: string, fullName?: string, givenName?: string, ISOCountryCode?: string, phoneNumber?: string, postalCode?: string} $requiredPersonalizationInfo
     */
    public function onPassPersonalized(string $passTypeIdentifier, string $serialNumber, array $requiredPersonalizationInfo): void;
}
