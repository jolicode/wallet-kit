<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

final class SamsungApiResponse
{
    /**
     * Samsung's "resultCode" for a successful call.
     */
    public const RESULT_CODE_SUCCESS = '0';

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

    /**
     * A 2xx status and, when the body carries one, a "resultCode" of "0".
     * Bodiless answers (add / update card for user) have no resultCode.
     */
    public function isSuccessful(): bool
    {
        if ($this->statusCode < 200 || $this->statusCode >= 300) {
            return false;
        }

        $resultCode = $this->getResultCode();

        return null === $resultCode || self::RESULT_CODE_SUCCESS === $resultCode;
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

    public function getResultCode(): ?string
    {
        return $this->stringValue('resultCode');
    }

    public function getResultMessage(): ?string
    {
        return $this->stringValue('resultMessage');
    }

    /**
     * Template "cardId", returned when a card template is created.
     */
    public function getCardId(): ?string
    {
        return $this->stringValue('cardId');
    }

    private function stringValue(string $key): ?string
    {
        if (!\array_key_exists($key, $this->data) || !\is_scalar($this->data[$key])) {
            return null;
        }

        return (string) $this->data[$key];
    }
}
