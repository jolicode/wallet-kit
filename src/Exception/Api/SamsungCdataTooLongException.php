<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown when a Samsung "cdata" token exceeds the 2048 characters an "Add to Samsung
 * Wallet" Data Transmit Link accepts. Use a Data Fetch Link
 * (IssuanceHelper::samsungDataFetchUrl()) or provision the card server-side
 * (SamsungWalletClient::addCardForUser()) instead.
 */
final class SamsungCdataTooLongException extends \LengthException implements WalletKitException
{
    public function __construct(
        public readonly int $length,
        public readonly int $limit,
    ) {
        parent::__construct(\sprintf(
            'The Samsung "cdata" token is %d characters long, above the %d characters limit. Use IssuanceHelper::samsungDataFetchUrl() or SamsungWalletClient::addCardForUser() instead.',
            $length,
            $limit,
        ));
    }
}
