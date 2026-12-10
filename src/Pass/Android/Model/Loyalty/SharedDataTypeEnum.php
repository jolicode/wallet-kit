<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Loyalty;

/**
 * @phpstan-type SharedDataType 'SHARED_DATA_TYPE_UNSPECIFIED'|'FIRST_NAME'|'LAST_NAME'|'STREET_ADDRESS'|'ADDRESS_LINE_1'|'ADDRESS_LINE_2'|'ADDRESS_LINE_3'|'CITY'|'STATE'|'ZIPCODE'|'COUNTRY'|'EMAIL'|'PHONE'
 */
enum SharedDataTypeEnum: string
{
    case UNSPECIFIED = 'SHARED_DATA_TYPE_UNSPECIFIED';
    case FIRST_NAME = 'FIRST_NAME';
    case LAST_NAME = 'LAST_NAME';
    case STREET_ADDRESS = 'STREET_ADDRESS';
    case ADDRESS_LINE_1 = 'ADDRESS_LINE_1';
    case ADDRESS_LINE_2 = 'ADDRESS_LINE_2';
    case ADDRESS_LINE_3 = 'ADDRESS_LINE_3';
    case CITY = 'CITY';
    case STATE = 'STATE';
    case ZIPCODE = 'ZIPCODE';
    case COUNTRY = 'COUNTRY';
    case EMAIL = 'EMAIL';
    case PHONE = 'PHONE';
}
