<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown when a Google Wallet save link exceeds the length browsers and Google
 * reliably accept. Insert the class/object through the REST API first
 * (GoogleWalletClient::createOrUpdatePass()) and link to the object IDs only
 * (GoogleSaveLinkGenerator::generateSaveLinkForObjectIds()).
 */
final class SaveLinkTooLongException extends \LengthException implements WalletKitException
{
    public function __construct(
        public readonly int $length,
        public readonly int $limit,
    ) {
        parent::__construct(\sprintf(
            'The Google Wallet save link is %d characters long, above the %d characters limit. Insert the class and object through GoogleWalletClient::createOrUpdatePass() first, then use GoogleSaveLinkGenerator::generateSaveLinkForObjectIds().',
            $length,
            $limit,
        ));
    }
}
