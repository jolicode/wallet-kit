<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * @phpstan-type IssuerContactInfoType array{name?: string, phone?: string, email?: string, alertsEmails?: list<string>}
 */
class IssuerContactInfo
{
    /**
     * @param list<string>|null $alertsEmails
     */
    public function __construct(
        public ?string $name = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?array $alertsEmails = null,
    ) {
    }
}
