<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model;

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
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\TransitCard\TransitCardAttributes;

/**
 * @phpstan-import-type LocalizationType from Localization
 * @phpstan-import-type CardState from CardStateEnum
 *
 * @phpstan-type CardDataType array{refId: string, createdAt: int, updatedAt: int, language: string, attributes: array<string, mixed>, localization?: list<LocalizationType>, state?: CardState}
 */
class CardData
{
    /**
     * @param list<Localization>|null $localization
     */
    public function __construct(
        public string $refId,
        public int $createdAt,
        public int $updatedAt,
        public string $language,
        public BoardingPassAttributes|EventTicketAttributes|CouponAttributes|GiftCardAttributes|LoyaltyAttributes|GenericAttributes|DigitalIdAttributes|PayAsYouGoAttributes|DigitalKeyAttributes|ReservationAttributes|TransitCardAttributes|ClipAttributes $attributes,
        public ?array $localization = null,
        public ?CardStateEnum $state = null,
    ) {
    }
}
