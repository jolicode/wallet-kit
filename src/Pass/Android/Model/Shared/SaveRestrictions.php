<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-type SaveRestrictionsType array{restrictToEmailSha256?: string}
 */
class SaveRestrictions
{
    /**
     * @param string|null $restrictToEmailSha256 Hex-encoded SHA-256 of the only email address allowed to save the pass
     */
    public function __construct(
        public ?string $restrictToEmailSha256 = null,
    ) {
    }
}
