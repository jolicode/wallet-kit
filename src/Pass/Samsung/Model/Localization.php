<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Clip\ClipAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalId\DigitalIdAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\GiftCard\GiftCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo\PayAsYouGoAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Reservation\ReservationAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\TransitCard\TransitCardAttributes;

/**
 * A translation of a card's data (`localization[]`).
 *
 * Samsung localizations usually carry only the translated attributes: pass them as
 * an array of Samsung attribute keys (`['title' => 'Adhésion', 'logoImage.darkUrl' => '…']`),
 * sent as is. A full attributes object is still accepted and normalized like the
 * card's own attributes.
 *
 * @phpstan-type LocalizationAttributesType array<string, scalar|null>
 * @phpstan-type LocalizationType array{language: string, attributes: array<string, mixed>}
 */
class Localization
{
    /**
     * @param LocalizationAttributesType|BoardingPassAttributes|EventTicketAttributes|CouponAttributes|GiftCardAttributes|LoyaltyAttributes|GenericAttributes|DigitalIdAttributes|PayAsYouGoAttributes|DigitalKeyAttributes|ReservationAttributes|TransitCardAttributes|ClipAttributes $attributes
     */
    public function __construct(
        public string $language,
        public array|BoardingPassAttributes|EventTicketAttributes|CouponAttributes|GiftCardAttributes|LoyaltyAttributes|GenericAttributes|DigitalIdAttributes|PayAsYouGoAttributes|DigitalKeyAttributes|ReservationAttributes|TransitCardAttributes|ClipAttributes $attributes,
    ) {
        if (\is_array($attributes)) {
            self::assertPartialAttributes($language, $attributes);
        }
    }

    /**
     * Checked at runtime too: the attributes are sent as is.
     *
     * @param array<mixed> $attributes
     */
    private static function assertPartialAttributes(string $language, array $attributes): void
    {
        if ([] === $attributes) {
            throw new InvalidPayloadException(\sprintf('The Samsung "%s" localization needs at least one attribute.', $language));
        }

        foreach ($attributes as $key => $value) {
            if (!\is_string($key) || '' === $key) {
                throw new InvalidPayloadException(\sprintf('The Samsung "%s" localization attributes must be keyed by Samsung attribute names.', $language));
            }

            if (null !== $value && !\is_scalar($value)) {
                throw new InvalidPayloadException(\sprintf('The Samsung "%s" localization attribute "%s" must be a scalar, %s given.', $language, $key, get_debug_type($value)));
            }
        }
    }
}
