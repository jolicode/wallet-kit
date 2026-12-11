<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Issuer;

enum IssuerToUserInfoActionEnum: string
{
    case UNSPECIFIED = 'ACTION_UNSPECIFIED';
    case S2AP = 'S2AP';
    case SIGN_UP = 'SIGN_UP';
}
