<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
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
     * "cardData" is the normalized {"card": …} envelope or the bare "card" object; "account" is
     * {type, value} with a SamsungAccountTypeEnum value as type.
     *
     * @param list<array{cardId: string, cardData: array<string, mixed>, account?: array{type: string, value: string}|null}> $additions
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
     * Expires card instances (Cancel Notification, see SamsungWalletClient::cancelNotification()):
     * each entry matches instances by "eventId" (ticket) or "vehicleNumber" (boarding pass),
     * "state" defaults to CANCELED. Each cancellation needs either "cc2" or the private
     * "callback" domain received in Send Card State.
     *
     * Shape of each cancellation: array{cardId: string, cardType: CardTypeEnum|string,
     * entries: list<array{state?: CardStateEnum|string, eventId?: string, vehicleNumber?: string, estimatedOrActualStartDate?: int}>,
     * cc2?: string, callback?: string} (checked at runtime).
     *
     * @param list<array<string, mixed>> $cancellations
     *
     * @throws \InvalidArgumentException when a cancellation misses a required key (nothing is queued)
     */
    public function dispatchBulkCancel(array $cancellations): string
    {
        self::assertNotEmpty($cancellations, 'cancellation');

        $payloads = [];
        foreach ($cancellations as $index => $cancellation) {
            self::assertKeys($cancellation, ['cardId', 'cardType', 'entries'], 'cancel', $index);
            self::assertServerEndpoint($cancellation, 'cancel', $index);

            if (!\is_array($cancellation['entries']) || [] === $cancellation['entries'] || !array_is_list($cancellation['entries'])) {
                throw new \InvalidArgumentException(\sprintf('The "entries" of Samsung cancellation #%d must be a non-empty list.', $index));
            }

            $entries = [];
            foreach ($cancellation['entries'] as $entry) {
                if (!\is_array($entry)) {
                    throw new \InvalidArgumentException(\sprintf('Each entry of Samsung cancellation #%d must be an array.', $index));
                }

                if (\array_key_exists('state', $entry) && $entry['state'] instanceof CardStateEnum) {
                    $entry['state'] = $entry['state']->value;
                }

                $entries[] = $entry;
            }

            $payloads[] = [
                'operationType' => 'cancel',
                'cardId' => (string) $cancellation['cardId'],
                'cardType' => $cancellation['cardType'] instanceof CardTypeEnum ? $cancellation['cardType']->value : (string) $cancellation['cardType'],
                'entries' => $entries,
            ] + self::serverEndpointKeys($cancellation);
        }

        return $this->enqueue($payloads);
    }

    /**
     * Sends a notification template to card holders (Send Notification, see
     * SamsungWalletClient::sendNotification()). Each notification needs either "cc2"
     * or the private "callback" domain received in Send Card State.
     *
     * Shape of each notification: array{cardId: string, templateId: string, refIds: list<string>,
     * variables?: array<string, mixed>, cc2?: string, callback?: string} (checked at runtime).
     *
     * @param list<array<string, mixed>> $notifications
     *
     * @throws \InvalidArgumentException when a notification misses a required key (nothing is queued)
     */
    public function dispatchBulkSendNotification(array $notifications): string
    {
        self::assertNotEmpty($notifications, 'notification');

        $payloads = [];
        foreach ($notifications as $index => $notification) {
            self::assertKeys($notification, ['cardId', 'templateId', 'refIds'], 'send_notification', $index);
            self::assertServerEndpoint($notification, 'send_notification', $index);

            if (!\is_array($notification['refIds']) || [] === $notification['refIds']) {
                throw new \InvalidArgumentException(\sprintf('The "refIds" of Samsung notification #%d must be a non-empty list.', $index));
            }

            $variables = \array_key_exists('variables', $notification) ? $notification['variables'] : [];

            if (!\is_array($variables)) {
                throw new \InvalidArgumentException(\sprintf('The "variables" of Samsung notification #%d must be an array.', $index));
            }

            $payloads[] = [
                'operationType' => 'send_notification',
                'cardId' => (string) $notification['cardId'],
                'templateId' => (string) $notification['templateId'],
                'refIds' => array_values(array_map('strval', $notification['refIds'])),
                'variables' => $variables,
            ] + self::serverEndpointKeys($notification);
        }

        return $this->enqueue($payloads);
    }

    /**
     * @param array<mixed> $items
     */
    private static function assertNotEmpty(array $items, string $what): void
    {
        if ([] === $items) {
            throw new \InvalidArgumentException(\sprintf('At least one Samsung %s is required.', $what));
        }
    }

    /**
     * @param array<string, mixed> $item
     * @param list<string>         $keys
     */
    private static function assertKeys(array $item, array $keys, string $operationType, int|string $index): void
    {
        foreach ($keys as $key) {
            if (!\array_key_exists($key, $item) || null === $item[$key] || '' === $item[$key]) {
                throw new \InvalidArgumentException(\sprintf('Missing "%s" in Samsung "%s" operation #%s.', $key, $operationType, $index));
            }
        }
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function assertServerEndpoint(array $item, string $operationType, int|string $index): void
    {
        if ([] === self::serverEndpointKeys($item)) {
            throw new \InvalidArgumentException(\sprintf('Samsung "%s" operation #%s needs "cc2" or "callback" (from Send Card State).', $operationType, $index));
        }
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array{cc2?: string, callback?: string}
     */
    private static function serverEndpointKeys(array $item): array
    {
        $keys = [];

        foreach (['cc2', 'callback'] as $key) {
            if (\array_key_exists($key, $item) && null !== $item[$key] && '' !== $item[$key]) {
                $keys[$key] = (string) $item[$key];
            }
        }

        return $keys;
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
