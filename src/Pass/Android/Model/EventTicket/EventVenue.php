<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;

/**
 * @phpstan-import-type LocalizedStringType from LocalizedString
 *
 * @phpstan-type EventVenueType array{name?: LocalizedStringType, address?: LocalizedStringType}
 */
class EventVenue
{
    public function __construct(
        public ?LocalizedString $name = null,
        public ?LocalizedString $address = null,
    ) {
    }
}
