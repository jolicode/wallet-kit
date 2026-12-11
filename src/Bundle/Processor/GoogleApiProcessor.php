<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Processor;

use Jolicode\WalletKit\Api\Google\GoogleApiResponse;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\NormalizedGoogleWalletPair;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\ApiResponseException;
use Jolicode\WalletKit\Exception\Api\InvalidPendingOperationException;
use Jolicode\WalletKit\Exception\Api\PermanentOperationFailureException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Exception\Api\UnknownOperationTypeException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class GoogleApiProcessor implements PendingOperationProcessorInterface
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly GoogleWalletClient $client,
        private readonly DenormalizerInterface $denormalizer,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function supports(): WalletPlatformEnum
    {
        return WalletPlatformEnum::GOOGLE;
    }

    public function process(array $operations): ProcessResult
    {
        $result = new ProcessResult();

        $operations = array_values($operations);

        /**
         * Outcome of the class create-or-update, per "vertical/classId": true once
         * done, or the exception every create_or_update of that class then fails with.
         *
         * @var array<string, true|\Throwable> $classOutcomes
         */
        $classOutcomes = [];

        foreach ($operations as $index => $operation) {
            try {
                $this->processOperation($operation, $classOutcomes);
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
                $permanent = self::isPermanent($e, self::operationType($operation));

                $this->logger->error('Google operation processing failed.', [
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
     * Whether retrying the operation can never help: Google refused the request
     * itself (400 invalid resource, 404 unknown resource, 409 on a creation of a
     * resource that already exists) or the payload / operation type is corrupt.
     * Authentication (401/403), server (5xx) and transport errors stay retryable.
     */
    private static function isPermanent(\Throwable $e, string $operationType): bool
    {
        if ($e instanceof RateLimitException) {
            return false;
        }

        if ($e instanceof ApiResponseException) {
            return \in_array($e->statusCode, [400, 404], true)
                || (409 === $e->statusCode && \in_array($operationType, ['create_class', 'create_object'], true));
        }

        return $e instanceof PermanentOperationFailureException
            || $e instanceof UnknownOperationTypeException
            || $e instanceof \InvalidArgumentException
            || $e instanceof \ValueError
            || $e instanceof SerializerExceptionInterface;
    }

    private static function operationType(PendingOperation $operation): string
    {
        return \array_key_exists('operationType', $operation->payload) ? (string) $operation->payload['operationType'] : '';
    }

    /**
     * @param array<string, true|\Throwable> $classOutcomes
     */
    private function processOperation(PendingOperation $operation, array &$classOutcomes): void
    {
        $payload = $operation->payload;

        if (!\array_key_exists('operationType', $payload)) {
            throw new InvalidPendingOperationException('Missing "operationType" in Google operation payload.');
        }

        $operationType = (string) $payload['operationType'];

        if ('add_message' === $operationType) {
            $this->processAddMessage($payload);

            return;
        }

        if (!\array_key_exists('pair', $payload)) {
            throw new InvalidPendingOperationException('Missing "pair" in Google operation payload.');
        }

        // The pair was normalized by ThrottledGoogleDispatcher: its payloads are sent as they are.
        /** @var NormalizedGoogleWalletPair $pair */
        $pair = $this->denormalizer->denormalize($payload['pair'], NormalizedGoogleWalletPair::class);

        if ('create_or_update' === $operationType) {
            // Passes of one class share a single class create-or-update (from the
            // first pair of that class in the batch); its failure fails them all.
            $classKey = $pair->vertical->value . '/' . $pair->getClassId();

            if (!\array_key_exists($classKey, $classOutcomes)) {
                try {
                    $this->client->createOrUpdateClass($pair);
                    $classOutcomes[$classKey] = true;
                } catch (\Throwable $e) {
                    $classOutcomes[$classKey] = $e;
                }
            }

            if ($classOutcomes[$classKey] instanceof \Throwable) {
                throw $classOutcomes[$classKey];
            }

            // Throws ApiResponseException itself when Google refuses the object.
            $this->client->createOrUpdateObject($pair);

            return;
        }

        $response = match ($operationType) {
            'create_class' => $this->client->createClass($pair),
            'update_class' => $this->client->updateClass($pair),
            'patch_class' => $this->client->patchClass($pair, self::patchFields($payload, $operationType)),
            'create_object' => $this->client->createObject($pair),
            'update_object' => $this->client->updateObject($pair),
            'patch_object' => $this->client->patchObject($pair, self::patchFields($payload, $operationType)),
            default => throw new UnknownOperationTypeException($operationType),
        };

        self::assertSuccessful($response, $operationType);
    }

    /**
     * PATCH operations only send the listed top-level fields ("fields" in the payload).
     *
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private static function patchFields(array $payload, string $operationType): array
    {
        if (!\array_key_exists('fields', $payload) || !\is_array($payload['fields']) || [] === $payload['fields']) {
            throw new InvalidPendingOperationException(\sprintf('Missing "fields" (non-empty list) in Google "%s" operation payload.', $operationType));
        }

        return array_values(array_map('strval', $payload['fields']));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function processAddMessage(array $payload): void
    {
        foreach (['vertical', 'target', 'resourceId', 'message'] as $key) {
            if (!\array_key_exists($key, $payload)) {
                throw new InvalidPendingOperationException(\sprintf('Missing "%s" in Google "add_message" operation payload.', $key));
            }
        }

        if (!\is_array($payload['message'])) {
            throw new InvalidPendingOperationException('The "message" of a Google "add_message" operation must be a normalized message array.');
        }

        $vertical = GoogleVerticalEnum::from((string) $payload['vertical']);
        $resourceId = (string) $payload['resourceId'];
        /** @var array<string, mixed> $message */
        $message = $payload['message'];

        $response = match ((string) $payload['target']) {
            'class' => $this->client->addClassMessage($vertical, $resourceId, $message),
            'object' => $this->client->addObjectMessage($vertical, $resourceId, $message),
            default => throw new InvalidPendingOperationException(\sprintf('Invalid "target" "%s" in Google "add_message" operation payload, expected "class" or "object".', (string) $payload['target'])),
        };

        self::assertSuccessful($response, 'add_message');
    }

    private static function assertSuccessful(GoogleApiResponse $response, string $operationType): void
    {
        if (!$response->isSuccessful()) {
            throw new ApiResponseException($response->getStatusCode(), $response->getRawBody(), \sprintf('Google Wallet API rejected the "%s" operation (HTTP %d).', $operationType, $response->getStatusCode()));
        }
    }
}
