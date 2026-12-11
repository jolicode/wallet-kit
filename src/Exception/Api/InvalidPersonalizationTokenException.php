<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

/**
 * Thrown when a value handed to ApplePassPackager::signPersonalizationToken() is not
 * an opaque personalization token. The pass type certificate also signs manifest.json,
 * so signing arbitrary content would let anyone forge a .pkpass.
 */
final class InvalidPersonalizationTokenException extends \InvalidArgumentException implements WalletKitException
{
    public function __construct()
    {
        parent::__construct('Refusing to sign the personalization token: it must be an opaque token (1 to 1024 characters among A-Z, a-z, 0-9, "+", "/", "=", "_", ".", "-").');
    }
}
