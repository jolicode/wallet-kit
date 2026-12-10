<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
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
     * Queues card template creations (Partner "Template Management" API).
     *
     * @param CardTemplate[] $templates
     */
    public function dispatchBulkCreate(array $templates): string
    {
        $payloads = [];
        foreach ($templates as $template) {
            $payloads[] = [
                'operationType' => 'create',
                'cardTemplate' => $this->normalizer->normalize($template),
            ];
        }

        return $this->enqueue($payloads);
    }

    /**
     * Queues card template updates.
     *
     * @param array<string, CardTemplate> $templates cardId => CardTemplate
     */
    public function dispatchBulkUpdate(array $templates): string
    {
        $payloads = [];
        foreach ($templates as $cardId => $template) {
            $payloads[] = [
                'operationType' => 'update',
                'cardId' => (string) $cardId,
                'cardTemplate' => $this->normalizer->normalize($template),
            ];
        }

        return $this->enqueue($payloads);
    }

    /**
     * Notifies Samsung that cards changed so it fetches their data again (Update Notification,
     * see SamsungWalletClient::updateNotification()). Each update needs either the "cc2" or the
     * private "callback" domain received in Send Card State.
     *
     * @param list<array{cardId: string, cardType: string, refId: string, state: string, fields?: list<string>, cc2?: string, callback?: string}> $updates
     */
    public function dispatchBulkPush(array $updates): string
    {
        $payloads = [];
        foreach ($updates as $update) {
            $payloads[] = ['operationType' => 'push'] + $update;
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
