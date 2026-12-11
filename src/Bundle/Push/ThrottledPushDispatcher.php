<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Push;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PushTokenLookupRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\MissingServiceException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues Apple pass update pushes, sent by the pending-operation handler in
 * throttled batches (pushBatchSize every pushBatchInterval seconds).
 *
 * A push only tells a device "something changed for this pass type": the device
 * then asks the web service for every serial number updated since its last sync.
 * So each device push token is pushed once per dispatch, however many of its
 * passes changed.
 *
 * Every dispatch*() method takes optional APNs delivery settings (expiration,
 * collapse ID), stored with each queued push and sent with it.
 */
final class ThrottledPushDispatcher
{
    /**
     * @param int $enqueueChunkSize how many operations are built and enqueued at a time
     */
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly PendingOperationRepositoryInterface $pendingOperationRepository,
        private readonly PassRegistrationRepositoryInterface $registrationRepository,
        private readonly int $enqueueChunkSize = 500,
    ) {
        if ($enqueueChunkSize < 1) {
            throw new \InvalidArgumentException(\sprintf('The enqueue chunk size must be positive, %d given.', $enqueueChunkSize));
        }
    }

    public function dispatchUpdateNotifications(string $passTypeId, string $serialNumber, ?ApnsPushOptions $options = null): int
    {
        return $this->dispatchForTokens($this->registrationRepository->findPushTokens($passTypeId, $serialNumber), $passTypeId, $serialNumber, $options);
    }

    /**
     * Pushes every device registered for any of these passes, each device once.
     *
     * @param list<string> $serialNumbers
     *
     * @return int the number of push operations queued (one per distinct push token)
     */
    public function dispatchUpdateNotificationsForSerialNumbers(string $passTypeId, array $serialNumbers, ?ApnsPushOptions $options = null): int
    {
        $serialNumbers = array_values(array_unique($serialNumbers));

        if ([] === $serialNumbers) {
            return 0;
        }

        if (1 === \count($serialNumbers)) {
            return $this->dispatchUpdateNotifications($passTypeId, $serialNumbers[0], $options);
        }

        if ($this->registrationRepository instanceof PushTokenLookupRepositoryInterface) {
            $pushTokens = $this->registrationRepository->findPushTokensForSerialNumbers($passTypeId, $serialNumbers);
        } else {
            $pushTokens = [];
            foreach ($serialNumbers as $serialNumber) {
                $pushTokens = [...$pushTokens, ...$this->registrationRepository->findPushTokens($passTypeId, $serialNumber)];
            }
        }

        // dispatchForTokens() drops the tokens shared by several passes.
        return $this->dispatchForTokens($pushTokens, $passTypeId, null, $options);
    }

    /**
     * Pushes every device registered for a pass of this type, each device once
     * (e.g. after a change shared by all passes). Tokens are read and queued in
     * chunks, so the whole registration table is never loaded at once.
     *
     * @return int the number of push operations queued (one per distinct push token)
     *
     * @throws MissingServiceException when the registration repository does not implement PushTokenLookupRepositoryInterface
     */
    public function dispatchUpdateNotificationsForPassType(string $passTypeId, ?ApnsPushOptions $options = null): int
    {
        if (!$this->registrationRepository instanceof PushTokenLookupRepositoryInterface) {
            throw new MissingServiceException(\sprintf('Pushing a whole pass type requires the pass registration repository ("%s") to implement "%s".', get_debug_type($this->registrationRepository), PushTokenLookupRepositoryInterface::class));
        }

        return $this->enqueue(
            $this->registrationRepository->iteratePushTokensForPassType($passTypeId, $this->enqueueChunkSize),
            $passTypeId,
            null,
            $options,
        );
    }

    /**
     * @param string[]    $pushTokens
     * @param string|null $serialNumber informational: the pass the push is about, null when it covers several passes
     */
    public function dispatchForTokens(array $pushTokens, string $passTypeId, ?string $serialNumber = null, ?ApnsPushOptions $options = null): int
    {
        $pushTokens = array_values(array_unique(array_map(strval(...), $pushTokens)));

        if ([] === $pushTokens) {
            return 0;
        }

        return $this->enqueue(array_chunk($pushTokens, $this->enqueueChunkSize), $passTypeId, $serialNumber, $options);
    }

    /**
     * All chunks share one batch group, so the handler throttles the whole dispatch
     * (pushBatchSize per pushBatchInterval) instead of firing one group per chunk.
     *
     * @param iterable<list<string>> $tokenChunks
     */
    private function enqueue(iterable $tokenChunks, string $passTypeId, ?string $serialNumber, ?ApnsPushOptions $options): int
    {
        $batchGroupId = bin2hex(random_bytes(16));
        $apnsOptions = $options?->toArray() ?? [];
        $count = 0;

        foreach ($tokenChunks as $pushTokens) {
            $operations = [];
            foreach ($pushTokens as $pushToken) {
                $payload = [
                    'pushToken' => $pushToken,
                    'passTypeId' => $passTypeId,
                ];

                if (null !== $serialNumber) {
                    $payload['serialNumber'] = $serialNumber;
                }

                if ([] !== $apnsOptions) {
                    $payload['apnsOptions'] = $apnsOptions;
                }

                $operations[] = new PendingOperation(WalletPlatformEnum::APPLE, $batchGroupId, $payload);
            }

            if ([] === $operations) {
                continue;
            }

            $this->pendingOperationRepository->enqueue($operations);
            $count += \count($operations);
        }

        if (0 === $count) {
            return 0;
        }

        $this->messageBus->dispatch(
            new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, $batchGroupId),
        );

        return $count;
    }
}
