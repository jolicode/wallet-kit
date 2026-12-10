<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class ThrottledSamsungDispatcher
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly PendingOperationRepositoryInterface $pendingOperationRepository,
        private readonly NormalizerInterface $normalizer,
    ) {
    }

    /**
     * @param Card[] $cards
     */
    public function dispatchBulkCreate(array $cards): string
    {
        $payloads = [];
        foreach ($cards as $card) {
            $payloads[] = [
                'operationType' => 'create',
                'card' => $this->normalizer->normalize($card),
            ];
        }

        return $this->enqueue($payloads);
    }

    /**
     * @param array<string, Card> $cards cardId => Card
     */
    public function dispatchBulkUpdate(array $cards): string
    {
        $payloads = [];
        foreach ($cards as $cardId => $card) {
            $payloads[] = [
                'operationType' => 'update',
                'cardId' => $cardId,
                'card' => $this->normalizer->normalize($card),
            ];
        }

        return $this->enqueue($payloads);
    }

    /**
     * Notifies Samsung that cards changed so it fetches their data again (see SamsungWalletClient::pushCardUpdate()).
     *
     * @param list<array{cardId: string, eventId: string, type: string}> $updates
     */
    public function dispatchBulkPush(array $updates): string
    {
        $payloads = [];
        foreach ($updates as $update) {
            $payloads[] = [
                'operationType' => 'push',
                'cardId' => $update['cardId'],
                'eventId' => $update['eventId'],
                'type' => $update['type'],
            ];
        }

        return $this->enqueue($payloads);
    }

    /**
     * Server-initiated "Add to Samsung Wallet" for many users (see SamsungWalletClient::addCardForUser()).
     *
     * @param list<array{cardId: string, cardData: array<string, mixed>, account?: array<string, mixed>|null}> $additions
     */
    public function dispatchBulkAddCardForUser(array $additions): string
    {
        $payloads = [];
        foreach ($additions as $addition) {
            $payloads[] = [
                'operationType' => 'add_card_for_user',
                'cardId' => $addition['cardId'],
                'cardData' => $addition['cardData'],
                'account' => $addition['account'] ?? null,
            ];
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
            $operations[] = new PendingOperation(WalletPlatformEnum::SAMSUNG, $batchGroupId, $payload);
        }

        $this->pendingOperationRepository->enqueue($operations);

        $this->messageBus->dispatch(
            new ProcessPendingOperationsMessage(WalletPlatformEnum::SAMSUNG, $batchGroupId),
        );

        return $batchGroupId;
    }
}
