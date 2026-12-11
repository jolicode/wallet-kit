<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * Values of the "passengerCapabilities" semantic tag.
 *
 * @phpstan-type PassengerCapability 'PKPassengerCapabilityPreboarding'|'PKPassengerCapabilityPriorityBoarding'|'PKPassengerCapabilityCarryon'|'PKPassengerCapabilityPersonalItem'|'PKPassengerCapabilityLapInfant'
 */
enum PassengerCapabilityEnum: string
{
    case PREBOARDING = 'PKPassengerCapabilityPreboarding';
    case PRIORITY_BOARDING = 'PKPassengerCapabilityPriorityBoarding';
    case CARRYON = 'PKPassengerCapabilityCarryon';
    case PERSONAL_ITEM = 'PKPassengerCapabilityPersonalItem';
    case LAP_INFANT = 'PKPassengerCapabilityLapInfant';
}
