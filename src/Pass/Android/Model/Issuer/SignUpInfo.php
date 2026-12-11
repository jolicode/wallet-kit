<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * @phpstan-type SignUpInfoType array{classId?: string}
 */
class SignUpInfo
{
    public function __construct(
        public ?string $classId = null,
    ) {
    }
}
