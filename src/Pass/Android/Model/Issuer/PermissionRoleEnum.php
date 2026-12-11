<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

enum PermissionRoleEnum: string
{
    case UNSPECIFIED = 'ROLE_UNSPECIFIED';
    case OWNER = 'OWNER';
    case READER = 'READER';
    case WRITER = 'WRITER';
}
