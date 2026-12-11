<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

/**
 * Optional companion of {@see PassRegistrationRepositoryInterface}: bulk push token
 * lookups used by ThrottledPushDispatcher to push many passes at once. Implement it
 * on the same service; DoctrinePassRegistrationRepository does.
 */
interface PushTokenLookupRepositoryInterface
{
    /**
     * @param list<string> $serialNumbers
     *
     * @return list<string> distinct push tokens of the devices registered for any of these passes
     */
    public function findPushTokensForSerialNumbers(string $passTypeId, array $serialNumbers): array;

    /**
     * Distinct push tokens of every device registered for a pass of this type,
     * in chunks of at most $batchSize tokens (each token appears once overall).
     *
     * @param int $batchSize at least 1
     *
     * @return iterable<list<string>>
     */
    public function iteratePushTokensForPassType(string $passTypeId, int $batchSize = 1000): iterable;
}
