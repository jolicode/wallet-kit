<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

/**
 * Account identifier type of the server-initiated "Add to Samsung Wallet" call ("account.type").
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/ServerInitiatedCardProvisioning.html
 */
enum SamsungAccountTypeEnum: string
{
    case EMAIL = 'email';
    case PHONE_NUMBER = 'phoneNumber';
    case EXT_PM_ID = 'extPmId';
    case PM_ID = 'pmId';
    case DM_ID = 'dmId';
    case SA_ID = 'saId';
    case CI = 'CI';
}
