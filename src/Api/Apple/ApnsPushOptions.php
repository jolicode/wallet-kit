<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

/**
 * Optional APNs delivery settings of a pass update push.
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
            throw new \InvalidArgumentException(\sprintf('The APNs collapse ID must be between 1 and %d bytes, %d given.', self::MAX_COLLAPSE_ID_BYTES, \strlen($collapseId)));
        }

        if (null !== $expiration && $expiration->getTimestamp() < 0) {
            throw new \InvalidArgumentException('The APNs expiration cannot be before the Unix epoch.');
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
}
