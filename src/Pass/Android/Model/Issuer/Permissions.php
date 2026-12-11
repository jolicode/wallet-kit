<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

/**
 * Permission list of an issuer (body of the permissions.update endpoint).
 *
 * @phpstan-import-type PermissionType from Permission
 *
 * @phpstan-type PermissionsType array{issuerId?: string, permissions?: list<PermissionType>}
 */
class Permissions
{
    /**
     * @param list<Permission>|null $permissions
     */
    public function __construct(
        public ?string $issuerId = null,
        public ?array $permissions = null,
    ) {
    }
}
