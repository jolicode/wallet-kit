<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

/**
 * Samsung Wallet identifiers and defaults. appLink* are required by most card types (not generic);
 * providerName falls back to the Apple organization name, then the Google issuer name.
 */
final class SamsungWalletContext
{
    public function __construct(
        public readonly string $refId,
        public readonly string $language = 'en',
        public readonly ?string $appLinkLogo = null,
        public readonly ?string $appLinkName = null,
        public readonly ?string $appLinkData = null,
        public readonly ?string $providerName = null,
    ) {
    }
}
