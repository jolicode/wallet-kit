<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * A quick action Wallet shows on the pass (iOS 27+), e.g. a membership-benefits
 * page or an event's bag policy.
 *
 * @phpstan-type FeaturedActionType array{identifier: string, type: string, url?: string}
 */
class FeaturedAction
{
    /**
     * @param string $identifier unique within the pass
     * @param string $type       the action kind, e.g. "membershipBenefits" or "viewMembership"
     */
    public function __construct(
        public string $identifier,
        public string $type,
        public ?string $url = null,
    ) {
    }
}
