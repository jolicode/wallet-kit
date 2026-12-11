<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer;

/**
 * Context keys understood by the Apple denormalizers.
 */
final class AppleDenormalizerContext
{
    /**
     * bool: skip enum values this version doesn't know (a pass.json from a newer Wallet), instead of throwing.
     * Unknown values are dropped from lists; an optional property becomes null. Required enums still throw.
     */
    public const string LENIENT_ENUMS = 'wallet_kit.lenient_enums';

    /**
     * \ArrayObject<int, string>: receives a message for each value skipped in lenient mode.
     */
    public const string WARNINGS = 'wallet_kit.denormalization_warnings';

    private function __construct()
    {
    }
}
