<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\InvalidPendingOperationException;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class ThrottledGoogleDispatcher
{
    /** Operation types accepted by dispatchBulkOperation(). */
    public const OPERATION_TYPES = ['create_or_update', 'create_class', 'update_class', 'patch_class', 'create_object', 'update_object', 'patch_object'];

    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly PendingOperationRepositoryInterface $pendingOperationRepository,
        private readonly NormalizerInterface $normalizer,
    ) {
    }

    /**
     * @param GoogleWalletPair[] $pairs
     */
    public function dispatchBulkCreateOrUpdate(array $pairs): string
    {
        return $this->dispatchBulkOperation($pairs, 'create_or_update');
    }

    /**
     * Adds the same message to many objects (or classes), notifying their holders. An empty
     * $resourceIds list queues and dispatches nothing.
     *
     * @param string[] $resourceIds object IDs (or class IDs when $target is "class")
     * @param string   $target      "object" (default) or "class"
     */
    public function dispatchBulkMessage(GoogleVerticalEnum $vertical, array $resourceIds, Message $message, string $target = 'object'): string
    {
        if ('object' !== $target && 'class' !== $target) {
            throw new InvalidPendingOperationException(\sprintf('Invalid message target "%s", expected "object" or "class".', $target));
        }

        $normalizedMessage = $this->normalizer->normalize($message);

        $payloads = [];
        foreach ($resourceIds as $resourceId) {
            $payloads[] = [
                'operationType' => 'add_message',
                'vertical' => $vertical->value,
                'target' => $target,
                'resourceId' => $resourceId,
                'message' => $normalizedMessage,
            ];
        }

        return $this->enqueue($payloads);
    }

    /**
     * @param GoogleWalletPair[] $pairs
     * @param string             $operationType create_or_update|create_class|update_class|patch_class|create_object|update_object|patch_object
     * @param list<string>|null  $fields        top-level fields to send, required by patch_class / patch_object (and only accepted there)
     *
     * @throws InvalidPendingOperationException when the operation could never be processed (nothing is queued)
     */
    public function dispatchBulkOperation(array $pairs, string $operationType, ?array $fields = null): string
    {
        self::assertValidOperation($pairs, $operationType, $fields);

        $payloads = [];
        foreach ($pairs as $pair) {
            $payload = [
                'operationType' => $operationType,
                'pair' => $this->normalizer->normalize($pair),
            ];

            if (null !== $fields) {
                $payload['fields'] = $fields;
            }

            $payloads[] = $payload;
        }

        return $this->enqueue($payloads);
    }

    /**
     * Rejects at queue time what the processor would reject for every operation.
     *
     * @param GoogleWalletPair[] $pairs
     * @param list<mixed>|null   $fields
     */
    private static function assertValidOperation(array $pairs, string $operationType, ?array $fields): void
    {
        if (!\in_array($operationType, self::OPERATION_TYPES, true)) {
            throw new InvalidPendingOperationException(\sprintf('Unknown Google operation type "%s", expected one of "%s".', $operationType, implode('", "', self::OPERATION_TYPES)));
        }

        $isPatch = str_starts_with($operationType, 'patch_');

        if (!$isPatch && null !== $fields) {
            throw new InvalidPendingOperationException(\sprintf('The "fields" list only applies to patch_class and patch_object, not to "%s".', $operationType));
        }

        if ($isPatch) {
            if (null === $fields || [] === $fields) {
                throw new InvalidPendingOperationException(\sprintf('The "%s" operation requires a non-empty list of top-level "fields" to send.', $operationType));
            }

            foreach ($fields as $field) {
                if (!\is_string($field) || '' === $field) {
                    throw new InvalidPendingOperationException(\sprintf('The "fields" of the "%s" operation must be non-empty strings.', $operationType));
                }
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $payloads
     */
    private function enqueue(array $payloads): string
    {
        $batchGroupId = bin2hex(random_bytes(16));

        if ([] === $payloads) {
            // Nothing to do: no rows, no processing message (the id matches nothing).
            return $batchGroupId;
        }

        $operations = [];
        foreach ($payloads as $payload) {
            $operations[] = new PendingOperation(WalletPlatformEnum::GOOGLE, $batchGroupId, $payload);
        }

        $this->pendingOperationRepository->enqueue($operations);

        $this->messageBus->dispatch(
            new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, $batchGroupId),
        );

        return $batchGroupId;
    }
}
