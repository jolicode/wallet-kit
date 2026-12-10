<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * @phpstan-type PersonalizationField 'PKPassPersonalizationFieldName'|'PKPassPersonalizationFieldPostalCode'|'PKPassPersonalizationFieldEmailAddress'|'PKPassPersonalizationFieldPhoneNumber'
 */
enum PersonalizationFieldEnum: string
{
    case NAME = 'PKPassPersonalizationFieldName';
    case POSTAL_CODE = 'PKPassPersonalizationFieldPostalCode';
    case EMAIL_ADDRESS = 'PKPassPersonalizationFieldEmailAddress';
    case PHONE_NUMBER = 'PKPassPersonalizationFieldPhoneNumber';
}
