<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

/**
 * Supplies Google's root signing keys used to verify Wallet callbacks.
 */
interface GoogleSigningKeyProviderInterface
{
    /**
     * Root keys for the "ECv2SigningOnly" protocol that have not expired yet.
     *
     * @return list<array{keyValue: string, keyExpiration: int|null}> keyValue is the
     *                                                                base64 DER (SubjectPublicKeyInfo) of a P-256 key;
     *                                                                keyExpiration is in epoch milliseconds
     */
    public function getRootKeys(): array;
}
