<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Exception\Api\UnknownPassTypeIdentifierException;

/**
 * Picks the packager (hence the signing certificate) matching a pass type
 * identifier: each Apple pass type ID has its own certificate.
 */
final class ApplePassPackagerRegistry
{
    /**
     * @param array<string, ApplePassPackager> $packagers         pass type identifier => packager
     * @param ApplePassPackager|null           $defaultPackager   fallback packager
     * @param string|null                      $defaultPassTypeId pass type identifier of the fallback packager;
     *                                                            null lets it sign any identifier not in $packagers
     */
    public function __construct(
        private readonly array $packagers = [],
        private readonly ?ApplePassPackager $defaultPackager = null,
        private readonly ?string $defaultPassTypeId = null,
    ) {
    }

    public function has(string $passTypeIdentifier): bool
    {
        if (\array_key_exists($passTypeIdentifier, $this->packagers)) {
            return true;
        }

        return null !== $this->defaultPackager && $this->defaultSigns($passTypeIdentifier);
    }

    /**
     * @throws UnknownPassTypeIdentifierException
     */
    public function get(string $passTypeIdentifier): ApplePassPackager
    {
        if (\array_key_exists($passTypeIdentifier, $this->packagers)) {
            return $this->packagers[$passTypeIdentifier];
        }

        if (null === $this->defaultPackager || !$this->defaultSigns($passTypeIdentifier)) {
            throw new UnknownPassTypeIdentifierException($passTypeIdentifier);
        }

        return $this->defaultPackager;
    }

    private function defaultSigns(string $passTypeIdentifier): bool
    {
        return null === $this->defaultPassTypeId || $this->defaultPassTypeId === $passTypeIdentifier;
    }
}
