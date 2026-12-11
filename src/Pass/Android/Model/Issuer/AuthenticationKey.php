<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * @phpstan-type AuthenticationKeyType array{id?: int, publicKeyPem?: string}
 */
class AuthenticationKey
{
    public function __construct(
        public ?int $id = null,
        public ?string $publicKeyPem = null,
    ) {
    }
}
