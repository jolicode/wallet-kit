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
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Exception\Api\UnknownOperationTypeException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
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
                // types are recorded as failures, never silently dropped.
                $this->logger->error('Google operation processing failed.', [
                    'operation_id' => $operation->id,
                    'exception' => $e,
                ]);
                $result->addFailure($operation, $e->getMessage());
            }
        }

        return $result;
    }

    private function processOperation(PendingOperation $operation): void
    {
        $payload = $operation->payload;

        if (!\array_key_exists('operationType', $payload)) {
            throw new \InvalidArgumentException('Missing "operationType" in Google operation payload.');
        }

        $operationType = (string) $payload['operationType'];

        if ('add_message' === $operationType) {
            $this->processAddMessage($payload);

            return;
        }

        if (!\array_key_exists('pair', $payload)) {
            throw new \InvalidArgumentException('Missing "pair" in Google operation payload.');
        }

        // The pair was normalized by ThrottledGoogleDispatcher: its payloads are sent as they are.
        /** @var NormalizedGoogleWalletPair $pair */
        $pair = $this->denormalizer->denormalize($payload['pair'], NormalizedGoogleWalletPair::class);

        if ('create_or_update' === $operationType) {
            // Throws ApiResponseException itself when Google refuses the class or object.
            $this->client->createOrUpdatePass($pair);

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
            throw new \InvalidArgumentException(\sprintf('Missing "fields" (non-empty list) in Google "%s" operation payload.', $operationType));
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
                throw new \InvalidArgumentException(\sprintf('Missing "%s" in Google "add_message" operation payload.', $key));
            }
        }

        if (!\is_array($payload['message'])) {
            throw new \InvalidArgumentException('The "message" of a Google "add_message" operation must be a normalized message array.');
        }

        $vertical = GoogleVerticalEnum::from((string) $payload['vertical']);
        $resourceId = (string) $payload['resourceId'];
        /** @var array<string, mixed> $message */
        $message = $payload['message'];

        $response = match ((string) $payload['target']) {
            'class' => $this->client->addClassMessage($vertical, $resourceId, $message),
            'object' => $this->client->addObjectMessage($vertical, $resourceId, $message),
            default => throw new \InvalidArgumentException(\sprintf('Invalid "target" "%s" in Google "add_message" operation payload, expected "class" or "object".', (string) $payload['target'])),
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
