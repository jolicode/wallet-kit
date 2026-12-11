<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\InvalidPendingOperationException;
use Jolicode\WalletKit\Exception\Api\InvalidSamsungCallbackUrlException;
use Jolicode\WalletKit\Exception\Api\InvalidSamsungCardStateException;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Queues Samsung Wallet API operations, processed by SamsungApiProcessor.
 *
 * Operations sent to the Samsung Server APIs (push, cancel, send notification) are
 * validated before anything is queued: the "callback" URL must be on $allowedCallbackHosts
 * (it comes from the unsigned Send Card State body and receives signed calls).
 * Invalid input throws InvalidPendingOperationException, InvalidSamsungServerEndpointException
 * (InvalidSamsungCallbackUrlException for a callback URL) or InvalidSamsungCardStateException
 * (all \InvalidArgumentException implementing WalletKitException).
 */
final class ThrottledSamsungDispatcher
{
    /**
     * @param list<string> $allowedCallbackHosts see SamsungServerEndpoint::callback()
     */
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly PendingOperationRepositoryInterface $pendingOperationRepository,
        private readonly NormalizerInterface $normalizer,
        private readonly array $allowedCallbackHosts = SamsungServerEndpoint::DEFAULT_ALLOWED_HOSTS,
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
     * "state" is one of SamsungWalletClient::UPDATE_NOTIFICATION_STATES except MIGRATED (which
     * needs "atwLink" and "oldRefId": call SamsungWalletClient::updateNotification() directly).
     *
     * @param list<array{cardId: string, cardType: CardTypeEnum|string, refId: string, state: CardStateEnum|string, fields?: list<string>, cc2?: string, callback?: string}> $updates
     *
     * @throws InvalidPendingOperationException|InvalidSamsungCallbackUrlException|InvalidSamsungCardStateException when an update is invalid (nothing is queued)
     */
    public function dispatchBulkPush(array $updates): string
    {
        self::assertNotEmpty($updates, 'update');

        $payloads = [];
        foreach ($updates as $index => $update) {
            self::assertKeys($update, ['cardId', 'cardType', 'refId', 'state'], 'push', $index);
            $this->assertServerEndpoint($update, 'push', $index);

            $update['cardType'] = self::cardType($update['cardType'], 'push', $index);
            $update['state'] = $update['state'] instanceof CardStateEnum ? $update['state']->value : (string) $update['state'];
            self::assertPushState($update['state'], \sprintf('Samsung "push" operation #%s', $index));

            $payloads[] = ['operationType' => 'push'] + $update;
        }

        return $this->enqueue($payloads);
    }

    /**
     * Checks the state of a queued Update Notification: one Update Notification accepts,
     * except MIGRATED (a queued push carries no "atwLink" / "oldRefId").
     *
     * @internal shared with SamsungApiProcessor
     *
     * @throws InvalidSamsungCardStateException
     */
    public static function assertPushState(string $state, string $context): void
    {
        $pushable = array_filter(SamsungWalletClient::UPDATE_NOTIFICATION_STATES, static fn (CardStateEnum $s): bool => CardStateEnum::MIGRATED !== $s);

        if (!\in_array(CardStateEnum::tryFrom($state), $pushable, true)) {
            throw new InvalidSamsungCardStateException(\sprintf('%s: state "%s" cannot be pushed (expected one of %s; MIGRATED needs "atwLink" and "oldRefId", send it with SamsungWalletClient::updateNotification()).', $context, $state, implode(', ', array_map(static fn (CardStateEnum $s): string => $s->value, $pushable))));
        }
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
     * Server-initiated update of cards already in users' wallets (Pushed Updating Wallet Card,
     * see SamsungWalletClient::updateCardForUser()), matched by the data[].refId of "cardData".
     *
     * "cardData" is the normalized {"card": …} envelope or the bare "card" object.
     *
     * Shape of each update: array{cardId: string, cardData: array<string, mixed>} (checked at runtime).
     *
     * @param list<array<string, mixed>> $updates
     *
     * @throws InvalidPendingOperationException when an update misses a required key (nothing is queued)
     */
    public function dispatchBulkUpdateCardForUser(array $updates): string
    {
        self::assertNotEmpty($updates, 'card update');

        $payloads = [];
        foreach ($updates as $index => $update) {
            self::assertKeys($update, ['cardId', 'cardData'], 'update_card_for_user', $index);

            if (!\is_array($update['cardData'])) {
                throw new InvalidPendingOperationException(\sprintf('The "cardData" of Samsung card update #%d must be an array.', $index));
            }

            $payloads[] = [
                'operationType' => 'update_card_for_user',
                'cardId' => (string) $update['cardId'],
                'cardData' => $update['cardData'],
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
     * @throws InvalidPendingOperationException|InvalidSamsungCallbackUrlException when a cancellation is invalid (nothing is queued)
     */
    public function dispatchBulkCancel(array $cancellations): string
    {
        self::assertNotEmpty($cancellations, 'cancellation');

        $payloads = [];
        foreach ($cancellations as $index => $cancellation) {
            self::assertKeys($cancellation, ['cardId', 'cardType', 'entries'], 'cancel', $index);
            $this->assertServerEndpoint($cancellation, 'cancel', $index);

            if (!\is_array($cancellation['entries']) || [] === $cancellation['entries'] || !array_is_list($cancellation['entries'])) {
                throw new InvalidPendingOperationException(\sprintf('The "entries" of Samsung cancellation #%d must be a non-empty list.', $index));
            }

            $entries = [];
            foreach ($cancellation['entries'] as $entry) {
                if (!\is_array($entry)) {
                    throw new InvalidPendingOperationException(\sprintf('Each entry of Samsung cancellation #%d must be an array.', $index));
                }

                if (\array_key_exists('state', $entry) && $entry['state'] instanceof CardStateEnum) {
                    $entry['state'] = $entry['state']->value;
                }

                $entries[] = $entry;
            }

            $payloads[] = [
                'operationType' => 'cancel',
                'cardId' => (string) $cancellation['cardId'],
                'cardType' => self::cardType($cancellation['cardType'], 'cancel', $index),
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
     * @throws InvalidPendingOperationException|InvalidSamsungCallbackUrlException when a notification is invalid (nothing is queued)
     */
    public function dispatchBulkSendNotification(array $notifications): string
    {
        self::assertNotEmpty($notifications, 'notification');

        $payloads = [];
        foreach ($notifications as $index => $notification) {
            self::assertKeys($notification, ['cardId', 'templateId', 'refIds'], 'send_notification', $index);
            $this->assertServerEndpoint($notification, 'send_notification', $index);

            if (!\is_array($notification['refIds']) || [] === $notification['refIds']) {
                throw new InvalidPendingOperationException(\sprintf('The "refIds" of Samsung notification #%d must be a non-empty list.', $index));
            }

            $variables = \array_key_exists('variables', $notification) ? $notification['variables'] : [];

            if (!\is_array($variables)) {
                throw new InvalidPendingOperationException(\sprintf('The "variables" of Samsung notification #%d must be an array.', $index));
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
            throw new InvalidPendingOperationException(\sprintf('At least one Samsung %s is required.', $what));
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
                throw new InvalidPendingOperationException(\sprintf('Missing "%s" in Samsung "%s" operation #%s.', $key, $operationType, $index));
            }
        }
    }

    /**
     * Requires "cc2" or "callback", and checks them as SamsungApiProcessor will: a callback
     * URL outside the allowed hosts is rejected before anything is queued.
     *
     * @param array<string, mixed> $item
     */
    private function assertServerEndpoint(array $item, string $operationType, int|string $index): void
    {
        $keys = self::serverEndpointKeys($item);

        if ([] === $keys) {
            throw new InvalidPendingOperationException(\sprintf('Samsung "%s" operation #%s needs "cc2" or "callback" (from Send Card State).', $operationType, $index));
        }

        if (\array_key_exists('callback', $keys)) {
            SamsungServerEndpoint::callback($keys['callback'], $this->allowedCallbackHosts);

            return;
        }

        SamsungServerEndpoint::publicDomain($keys['cc2']);
    }

    private static function cardType(mixed $cardType, string $operationType, int|string $index): string
    {
        if ($cardType instanceof CardTypeEnum) {
            return $cardType->value;
        }

        if (!\is_string($cardType) || null === CardTypeEnum::tryFrom($cardType)) {
            throw new InvalidPendingOperationException(\sprintf('Samsung "%s" operation #%s: unknown card type "%s".', $operationType, $index, \is_string($cardType) ? $cardType : get_debug_type($cardType)));
        }

        return $cardType;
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
