<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Pass\Samsung\Model\Card;

/**
 * Answers Samsung "Get Card Data" calls (GET {partnerUrl}/cards/{cardId}/{refId}?fields=…).
 */
interface SamsungCardDataProviderInterface
{
    /**
     * @param list<string> $fields the requested fields, when Samsung restricts them
     *
     * @return Card|null null when the card is unknown (answered with 204)
     */
    public function getCardData(string $cardId, string $refId, array $fields): ?Card;
}
