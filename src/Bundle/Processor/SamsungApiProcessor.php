<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Processor;

use Jolicode\WalletKit\Api\Samsung\SamsungApiResponse;
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\ApiResponseException;
use Jolicode\WalletKit\Exception\Api\InvalidPendingOperationException;
use Jolicode\WalletKit\Exception\Api\PermanentOperationFailureException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Exception\Api\UnknownOperationTypeException;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Processes queued Samsung operations. A "callback" URL outside $allowedCallbackHosts
 * (InvalidSamsungCallbackUrlException) and a push state Update Notification does not
 * accept (InvalidSamsungCardStateException) are permanent failures: nothing is sent.
 */
final class SamsungApiProcessor implements PendingOperationProcessorInterface
{
    private readonly LoggerInterface $logger;

    /**
     * @param list<string> $allowedCallbackHosts see SamsungServerEndpoint::callback()
     */
    public function __construct(
        private readonly SamsungWalletClient $client,
        private readonly DenormalizerInterface $denormalizer,
        ?LoggerInterface $logger = null,
        private readonly array $allowedCallbackHosts = SamsungServerEndpoint::DEFAULT_ALLOWED_HOSTS,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function supports(): WalletPlatformEnum
    {
        return WalletPlatformEnum::SAMSUNG;
    }

    public function process(array $operations): ProcessResult
    {
        $result = new ProcessResult();

        $operations = array_values($operations);

        foreach ($operations as $index => $operation) {
            try {
                $this->processOperation($operation);
                $result->addSuccess($operation);
            } catch (RateLimitException $e) {
                // The platform throttles the whole account: this operation and every
                // one not sent yet go back to the queue, while the operations already
                // sent keep their outcome (they are never replayed).
                foreach (\array_slice($operations, $index) as $remaining) {
                    $result->addRateLimited($remaining, $e->retryAfterSeconds);
                }

                break;
            } catch (\Throwable $e) {
                // Poison pills stay visible: corrupt payloads / typo'd operation
                // types are recorded as failures, never silently dropped. Those
                // that can never succeed are failed at once instead of retried.
                $permanent = self::isPermanent($e);

                $this->logger->error('Samsung operation processing failed.', [
                    'operation_id' => $operation->id,
                    'permanent' => $permanent,
                    'exception' => $e,
                ]);
                $result->addFailure($operation, $e->getMessage(), $permanent);
            }
        }

        return $result;
    }

    /**
     * Whether retrying the operation can never help: Samsung refused the request
     * itself (400 invalid request, 404 unknown card) or the payload / operation
     * type is corrupt (including a callback URL outside the allowed hosts and a
     * state Update Notification refuses: both \InvalidArgumentException).
     * Authentication (401/403), server (5xx) and transport errors stay retryable.
     */
    private static function isPermanent(\Throwable $e): bool
    {
        if ($e instanceof RateLimitException) {
            return false;
        }

        if ($e instanceof ApiResponseException) {
            return \in_array($e->statusCode, [400, 404], true);
        }

        return $e instanceof PermanentOperationFailureException
            || $e instanceof UnknownOperationTypeException
            || $e instanceof \InvalidArgumentException
            || $e instanceof \ValueError
            || $e instanceof SerializerExceptionInterface;
    }

    private function processOperation(PendingOperation $operation): void
    {
        $payload = $operation->payload;

        if (!\array_key_exists('operationType', $payload)) {
            throw new InvalidPendingOperationException('Missing "operationType" in Samsung operation payload.');
        }

        $operationType = (string) $payload['operationType'];

        match ($operationType) {
            'create' => $this->require($payload, ['cardTemplate'], $operationType, fn (array $payload): mixed => $this->client->createCardTemplate($this->denormalizeTemplate($payload['cardTemplate']))),
            'update' => $this->require($payload, ['cardTemplate', 'cardId'], $operationType, fn (array $payload): mixed => $this->client->updateCardTemplate($this->denormalizeTemplate($payload['cardTemplate']), (string) $payload['cardId'])),
            'push' => $this->require($payload, ['cardId', 'cardType', 'refId', 'state'], $operationType, fn (array $payload): mixed => $this->client->updateNotification(
                $this->serverEndpoint($payload, $operationType),
                (string) $payload['cardId'],
                CardTypeEnum::from((string) $payload['cardType']),
                [self::updateEntry($payload)],
            )),
            'add_card_for_user' => $this->require($payload, ['cardId', 'cardData'], $operationType, fn (array $payload): mixed => $this->client->addCardForUser(
                (string) $payload['cardId'],
                self::arrayPayload($payload['cardData'], 'cardData'),
                \array_key_exists('account', $payload) && null !== $payload['account'] ? self::arrayPayload($payload['account'], 'account') : null,
            )),
            'update_card_for_user' => $this->require($payload, ['cardId', 'cardData'], $operationType, fn (array $payload): mixed => $this->client->updateCardForUser(
                (string) $payload['cardId'],
                self::arrayPayload($payload['cardData'], 'cardData'),
            )),
            'cancel' => $this->require($payload, ['cardId', 'cardType', 'entries'], $operationType, fn (array $payload): mixed => $this->client->cancelNotification(
                $this->serverEndpoint($payload, $operationType),
                (string) $payload['cardId'],
                CardTypeEnum::from((string) $payload['cardType']),
                self::listPayload($payload['entries'], 'entries'),
            )),
            'send_notification' => $this->require($payload, ['cardId', 'templateId', 'refIds'], $operationType, fn (array $payload): mixed => $this->client->sendNotification(
                $this->serverEndpoint($payload, $operationType),
                (string) $payload['cardId'],
                (string) $payload['templateId'],
                array_map('strval', self::listPayload($payload['refIds'], 'refIds')),
                \array_key_exists('variables', $payload) && null !== $payload['variables'] ? self::arrayPayload($payload['variables'], 'variables') : [],
            )),
            default => throw new UnknownOperationTypeException($operationType),
        };
    }

    /**
     * @param array<string, mixed>                  $payload
     * @param list<string>                          $requiredKeys
     * @param callable(array<string, mixed>): mixed $fn
     */
    private function require(array $payload, array $requiredKeys, string $operationType, callable $fn): void
    {
        foreach ($requiredKeys as $key) {
            if (!\array_key_exists($key, $payload)) {
                throw new InvalidPendingOperationException(\sprintf('Missing "%s" in Samsung "%s" operation payload.', $key, $operationType));
            }
        }

        $response = $fn($payload);

        // A refused call must not be recorded as a success.
        if ($response instanceof SamsungApiResponse && !$response->isSuccessful()) {
            $resultCode = $response->getResultCode();

            throw new ApiResponseException($response->getStatusCode(), $response->getRawBody(), \sprintf('Samsung Wallet API rejected the "%s" operation (HTTP %d%s).', $operationType, $response->getStatusCode(), null !== $resultCode ? \sprintf(', resultCode %s', $resultCode) : ''));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function arrayPayload(mixed $value, string $key): array
    {
        if (!\is_array($value)) {
            throw new InvalidPendingOperationException(\sprintf('"%s" must be an array in Samsung operation payload.', $key));
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private static function listPayload(mixed $value, string $key): array
    {
        if (!\is_array($value) || [] === $value || !array_is_list($value)) {
            throw new InvalidPendingOperationException(\sprintf('"%s" must be a non-empty list in Samsung operation payload.', $key));
        }

        return $value;
    }

    /**
     * Private domain ("callback" from Send Card State) when given, else the public domain with "cc2".
     *
     * @param array<string, mixed> $payload
     */
    private function serverEndpoint(array $payload, string $operationType): SamsungServerEndpoint
    {
        if (\array_key_exists('callback', $payload) && null !== $payload['callback']) {
            return SamsungServerEndpoint::callback((string) $payload['callback'], $this->allowedCallbackHosts);
        }

        if (!\array_key_exists('cc2', $payload) || null === $payload['cc2']) {
            throw new InvalidPendingOperationException(\sprintf('Missing "cc2" or "callback" in Samsung "%s" operation payload.', $operationType));
        }

        return SamsungServerEndpoint::publicDomain((string) $payload['cc2']);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{refId: string, state: string, fields?: string}
     */
    private static function updateEntry(array $payload): array
    {
        ThrottledSamsungDispatcher::assertPushState((string) $payload['state'], 'Samsung "push" operation');

        $entry = ['refId' => (string) $payload['refId'], 'state' => (string) $payload['state']];

        if (\array_key_exists('fields', $payload) && \is_array($payload['fields']) && [] !== $payload['fields']) {
            $entry['fields'] = implode(',', array_map('strval', $payload['fields']));
        }

        return $entry;
    }

    private function denormalizeTemplate(mixed $templatePayload): CardTemplate
    {
        /** @var CardTemplate $template */
        $template = $this->denormalizer->denormalize($templatePayload, CardTemplate::class);

        return $template;
    }
}
