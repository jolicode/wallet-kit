<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Google;

use Jolicode\WalletKit\Exception\Api\ApiResponseException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final class GoogleApiResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly int $statusCode,
        private readonly array $data,
        private readonly string $rawBody = '',
    ) {
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Converts the response body into a model, e.g. a LoyaltyObject, an Issuer or Permissions.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     *
     * @throws ApiResponseException when the response is not a 2xx
     */
    public function toModel(DenormalizerInterface $denormalizer, string $class): object
    {
        $this->assertSuccessful();

        /** @var T $model */
        $model = $denormalizer->denormalize($this->data, $class);

        return $model;
    }

    /**
     * Converts a list response (by default its "resources" key) into models.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     *
     * @throws ApiResponseException when the response is not a 2xx
     */
    public function toModels(DenormalizerInterface $denormalizer, string $class, string $key = 'resources'): array
    {
        $this->assertSuccessful();

        $items = \array_key_exists($key, $this->data) && \is_array($this->data[$key]) ? $this->data[$key] : [];

        $models = [];
        foreach ($items as $item) {
            /** @var T $model */
            $model = $denormalizer->denormalize($item, $class);
            $models[] = $model;
        }

        return $models;
    }

    private function assertSuccessful(): void
    {
        if (!$this->isSuccessful()) {
            throw new ApiResponseException($this->statusCode, $this->rawBody, \sprintf('Google Wallet API answered with HTTP %d; there is no model to convert.', $this->statusCode));
        }
    }
}
