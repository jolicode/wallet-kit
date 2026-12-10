<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception\Api;

use Jolicode\WalletKit\Exception\WalletKitException;

final class UnknownPassTypeIdentifierException extends \InvalidArgumentException implements WalletKitException
{
    public function __construct(public readonly string $passTypeIdentifier)
    {
        parent::__construct(\sprintf('No Apple signing certificate is configured for pass type identifier "%s".', $passTypeIdentifier));
    }
}
