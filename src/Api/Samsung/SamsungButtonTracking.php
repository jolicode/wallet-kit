<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

use Jolicode\WalletKit\Exception\InvalidIssuanceArgumentException;

/**
 * Partner code and tracking URLs of the "Add to Samsung Wallet" entry point, all
 * from the Samsung Wallet Partners Portal. Samsung requires partners to send both
 * impression and click events.
 *
 * @see https://developer.samsung.com/wallet/AddCardsToSamsungWallet/ImplementTheAddToSamsungWalletEntryPoint.html
 */
final readonly class SamsungButtonTracking
{
    public function __construct(
        public string $partnerCode,
        public string $rdClickUrl,
        public string $rdImpressionUrl,
    ) {
        if ('' === trim($partnerCode)) {
            throw new InvalidIssuanceArgumentException('The Samsung partner code must not be empty.');
        }

        foreach (['click' => $rdClickUrl, 'impression' => $rdImpressionUrl] as $kind => $url) {
            if (!str_starts_with($url, 'https://') || \strlen($url) <= \strlen('https://')) {
                throw new InvalidIssuanceArgumentException(\sprintf('The Samsung %s tracking URL must be an HTTPS URL.', $kind));
            }
        }
    }
}
