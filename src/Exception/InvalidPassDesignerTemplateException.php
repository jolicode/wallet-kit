<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

/**
 * Thrown when a Pass Designer template (.pkpasstemplate) can't be read, or lacks
 * what the requested wallet vertical needs.
 */
final class InvalidPassDesignerTemplateException extends \InvalidArgumentException implements WalletKitException
{
}
