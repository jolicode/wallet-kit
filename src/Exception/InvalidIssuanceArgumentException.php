<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Exception;

/**
 * An invalid argument for an "Add to Wallet" link or button (URL, Samsung card ID, refId, cdata…).
 * Extends \ValueError, which these methods threw before, so existing catch blocks keep working.
 */
final class InvalidIssuanceArgumentException extends \ValueError implements WalletKitException
{
}
