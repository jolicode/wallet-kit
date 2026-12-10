<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class ThrottledGoogleDispatcher
{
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
     * Adds the same message to many objects (or classes), notifying their holders.
     *
     * @param string[] $resourceIds object IDs (or class IDs when $target is "class")
     * @param string   $target      "object" (default) or "class"
     */
    public function dispatchBulkMessage(GoogleVerticalEnum $vertical, array $resourceIds, Message $message, string $target = 'object'): string
    {
        if ('object' !== $target && 'class' !== $target) {
            throw new \InvalidArgumentException(\sprintf('Invalid message target "%s", expected "object" or "class".', $target));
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
     * @param list<string>|null  $fields        top-level fields to send, required by patch_class / patch_object
     */
    public function dispatchBulkOperation(array $pairs, string $operationType, ?array $fields = null): string
    {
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
     * @param list<array<string, mixed>> $payloads
     */
    private function enqueue(array $payloads): string
    {
        $batchGroupId = bin2hex(random_bytes(16));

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
