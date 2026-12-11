<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * Optional APNs delivery settings of a pass update push.
 *
 * @phpstan-type ApnsPushOptionsArray array{expiration?: int, collapseId?: string}
 */
final readonly class ApnsPushOptions
{
    public const MAX_COLLAPSE_ID_BYTES = 64;

    /**
     * @param \DateTimeInterface|null $expiration "apns-expiration": APNs stores the push and retries delivery until
     *                                            this date. The Unix epoch (see deliverOnce()) means "deliver once,
     *                                            never store". Null leaves APNs' default.
     * @param string|null             $collapseId "apns-collapse-id": pushes sharing it are coalesced on the device
     *                                            (at most 64 bytes)
     */
    public function __construct(
        public ?\DateTimeInterface $expiration = null,
        public ?string $collapseId = null,
    ) {
        if (null !== $collapseId && ('' === $collapseId || \strlen($collapseId) > self::MAX_COLLAPSE_ID_BYTES)) {
            throw new InvalidPayloadException(\sprintf('The APNs collapse ID must be between 1 and %d bytes, %d given.', self::MAX_COLLAPSE_ID_BYTES, \strlen($collapseId)));
        }

        if (null !== $expiration && $expiration->getTimestamp() < 0) {
            throw new InvalidPayloadException('The APNs expiration cannot be before the Unix epoch.');
        }
    }

    /**
     * APNs tries once and does not store the push if the device is offline.
     */
    public static function deliverOnce(?string $collapseId = null): self
    {
        return new self(new \DateTimeImmutable('@0'), $collapseId);
    }

    /**
     * @return array<string, string>
     */
    public function toHeaders(): array
    {
        $headers = [];

        if (null !== $this->expiration) {
            $headers['apns-expiration'] = (string) $this->expiration->getTimestamp();
        }

        if (null !== $this->collapseId) {
            $headers['apns-collapse-id'] = $this->collapseId;
        }

        return $headers;
    }

    /**
     * A JSON-safe form, e.g. to queue the push: the expiration is a Unix timestamp
     * (0 for deliverOnce()), unset keys are omitted.
     *
     * @return ApnsPushOptionsArray
     */
    public function toArray(): array
    {
        $data = [];

        if (null !== $this->expiration) {
            $data['expiration'] = $this->expiration->getTimestamp();
        }

        if (null !== $this->collapseId) {
            $data['collapseId'] = $this->collapseId;
        }

        return $data;
    }

    /**
     * The reverse of toArray().
     *
     * @param array<mixed> $data
     *
     * @throws InvalidPayloadException when a value has the wrong type or is out of range
     */
    public static function fromArray(array $data): self
    {
        $expiration = \array_key_exists('expiration', $data) ? $data['expiration'] : null;
        $collapseId = \array_key_exists('collapseId', $data) ? $data['collapseId'] : null;

        if (null !== $expiration && !\is_int($expiration)) {
            throw new InvalidPayloadException(\sprintf('The APNs expiration must be a Unix timestamp, "%s" given.', get_debug_type($expiration)));
        }

        if (null !== $collapseId && !\is_string($collapseId)) {
            throw new InvalidPayloadException(\sprintf('The APNs collapse ID must be a string, "%s" given.', get_debug_type($collapseId)));
        }

        return new self(
            null === $expiration ? null : new \DateTimeImmutable('@' . $expiration),
            $collapseId,
        );
    }
}
