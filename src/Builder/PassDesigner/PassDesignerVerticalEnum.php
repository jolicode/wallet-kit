<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner;

use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\TransitTypeEnum;

/**
 * The WalletKit builder a Pass Designer template turns into.
 */
enum PassDesignerVerticalEnum: string
{
    case GENERIC = 'generic';
    case LOYALTY = 'loyalty';
    case GIFT_CARD = 'giftCard';
    case OFFER = 'offer';
    case EVENT_TICKET = 'eventTicket';
    case FLIGHT = 'flight';
    case TRANSIT = 'transit';

    /**
     * Default vertical of a pass style: generic and poster generic → generic, store card → loyalty,
     * coupon → offer, event ticket → event ticket, air boarding pass → flight, other boarding passes → transit.
     */
    public static function forPass(Pass $pass): self
    {
        return match ($pass->passType) {
            PassTypeEnum::GENERIC, PassTypeEnum::POSTER_GENERIC => self::GENERIC,
            PassTypeEnum::STORE_CARD => self::LOYALTY,
            PassTypeEnum::COUPON => self::OFFER,
            PassTypeEnum::EVENT_TICKET => self::EVENT_TICKET,
            PassTypeEnum::BOARDING_PASS => TransitTypeEnum::AIR === $pass->structure->transitType ? self::FLIGHT : self::TRANSIT,
        };
    }
}
