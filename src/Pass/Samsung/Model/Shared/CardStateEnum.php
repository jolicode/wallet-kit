<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Wallet card instance states (card.data[].state), used in Get Card Data responses
 * and in Update / Cancel Notification payloads.
 *
 * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
 *
 * @phpstan-type CardState 'ACTIVE'|'UPDATED'|'EXPIRED'|'REDEEMED'|'HELD'|'DELETED'|'CANCELED'|'PENDING'|'SUSPENDED'|'MIGRATED'
 */
enum CardStateEnum: string
{
    case ACTIVE = 'ACTIVE';
    case UPDATED = 'UPDATED';
    case EXPIRED = 'EXPIRED';
    case REDEEMED = 'REDEEMED';
    case HELD = 'HELD';
    case DELETED = 'DELETED';
    case CANCELED = 'CANCELED';
    case PENDING = 'PENDING';
    case SUSPENDED = 'SUSPENDED';
    case MIGRATED = 'MIGRATED';
}
