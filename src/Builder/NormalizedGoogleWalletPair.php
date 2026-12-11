<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * A Google Wallet class + object pair in its normalized (API payload) form.
 *
 * This is what a GoogleWalletPair becomes once it has been normalized and stored,
 * e.g. in a queued bulk operation: the Google models are not rebuilt from JSON,
 * the payloads are sent to the API as they are. GoogleWalletClient accepts it
 * wherever it accepts a GoogleWalletPair.
 */
final class NormalizedGoogleWalletPair
{
    /**
     * @param array<string, mixed> $issuerClass normalized class, with at least a string "id"
     * @param array<string, mixed> $passObject  normalized object, with at least a string "id"
     */
    public function __construct(
        public readonly GoogleVerticalEnum $vertical,
        public readonly array $issuerClass,
        public readonly array $passObject,
    ) {
        foreach (['issuerClass' => $issuerClass, 'passObject' => $passObject] as $name => $body) {
            if (!\array_key_exists('id', $body) || !\is_string($body['id']) || '' === $body['id']) {
                throw new InvalidPayloadException(\sprintf('The normalized Google "%s" requires a non-empty string "id".', $name));
            }
        }
    }

    public function getClassId(): string
    {
        return (string) $this->issuerClass['id'];
    }

    public function getObjectId(): string
    {
        return (string) $this->passObject['id'];
    }
}
