<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

/**
 * Reacts to Samsung "Send Card State" calls
 * (POST {partnerUrl}/cards/{cardId}/{refId}?cc2=XX&event=…).
 */
interface SamsungCallbackHandlerInterface
{
    /**
     * @param string      $cardId      the Samsung card (template) id
     * @param string      $refId       your reference id for the issued card
     * @param string      $event       ADDED, UPDATED, DELETED or PROVISIONED
     * @param string      $countryCode the "cc2" query parameter (ISO 3166-1 alpha-2)
     * @param string|null $callbackUrl Samsung server URL to use for follow-up calls (body "callback")
     */
    public function onCardStateChanged(string $cardId, string $refId, string $event, string $countryCode, ?string $callbackUrl): void;
}
