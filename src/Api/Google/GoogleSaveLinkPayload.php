<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Google;

use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * Contents of a Google Wallet save link ("payload" claim of the savetowallet JWT).
 *
 * A single link can carry several passes, across verticals, in three forms:
 *  - full class + full object (nothing needs to exist on Google's side yet);
 *  - full object only (the class already exists on Google's side);
 *  - object reference, i.e. {"id": …} only (the object was inserted through the
 *    REST API first, a.k.a. "skinny JWT" — the way to stay under the URL length limit).
 *
 * @see https://developers.google.com/wallet/reference/rest/v1/Jwt
 */
final class GoogleSaveLinkPayload
{
    /**
     * @var array<string, list<object|array{id: string}>>
     */
    private array $entries = [];

    public function addClass(GoogleVerticalEnum $vertical, object $class): self
    {
        $this->entries[self::classesPayloadKey($vertical)][] = $class;

        return $this;
    }

    /**
     * Adds a full object; its class must already exist on Google's side or be added with addClass().
     */
    public function addObject(GoogleVerticalEnum $vertical, object $object): self
    {
        $this->entries[self::objectsPayloadKey($vertical)][] = $object;

        return $this;
    }

    /**
     * Adds a reference to an object already inserted through the REST API.
     */
    public function addObjectReference(GoogleVerticalEnum $vertical, string $objectId): self
    {
        if ('' === $objectId) {
            throw new InvalidPayloadException('Google Wallet object IDs must not be empty.');
        }

        $this->entries[self::objectsPayloadKey($vertical)][] = ['id' => $objectId];

        return $this;
    }

    public function addPair(GoogleWalletPair $pair, bool $includeClass = true): self
    {
        if ($includeClass) {
            $this->addClass($pair->vertical, $pair->issuerClass);
        }

        return $this->addObject($pair->vertical, $pair->passObject);
    }

    public function isEmpty(): bool
    {
        return [] === $this->entries;
    }

    /**
     * @internal used by GoogleSaveLinkGenerator
     *
     * @return array<string, list<object|array{id: string}>> keyed by payload key (e.g. "genericObjects")
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    private static function objectsPayloadKey(GoogleVerticalEnum $vertical): string
    {
        return match ($vertical) {
            GoogleVerticalEnum::FLIGHT => 'flightObjects',
            GoogleVerticalEnum::EVENT_TICKET => 'eventTicketObjects',
            GoogleVerticalEnum::GENERIC => 'genericObjects',
            GoogleVerticalEnum::GIFT_CARD => 'giftCardObjects',
            GoogleVerticalEnum::LOYALTY => 'loyaltyObjects',
            GoogleVerticalEnum::OFFER => 'offerObjects',
            GoogleVerticalEnum::TRANSIT => 'transitObjects',
        };
    }

    private static function classesPayloadKey(GoogleVerticalEnum $vertical): string
    {
        return match ($vertical) {
            GoogleVerticalEnum::FLIGHT => 'flightClasses',
            GoogleVerticalEnum::EVENT_TICKET => 'eventTicketClasses',
            GoogleVerticalEnum::GENERIC => 'genericClasses',
            GoogleVerticalEnum::GIFT_CARD => 'giftCardClasses',
            GoogleVerticalEnum::LOYALTY => 'loyaltyClasses',
            GoogleVerticalEnum::OFFER => 'offerClasses',
            GoogleVerticalEnum::TRANSIT => 'transitClasses',
        };
    }
}
