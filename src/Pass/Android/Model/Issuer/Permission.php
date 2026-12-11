<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * @phpstan-type PermissionType array{emailAddress?: string, role?: string}
 */
class Permission
{
    public function __construct(
        public ?string $emailAddress = null,
        public PermissionRoleEnum|string|null $role = null,
    ) {
    }
}
