<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * @phpstan-type DataDetectorType 'PKDataDetectorTypePhoneNumber'|'PKDataDetectorTypeLink'|'PKDataDetectorTypeAddress'|'PKDataDetectorTypeCalendarEvent'
 */
enum DataDetectorTypeEnum: string
{
    case PHONE_NUMBER = 'PKDataDetectorTypePhoneNumber';
    case LINK = 'PKDataDetectorTypeLink';
    case ADDRESS = 'PKDataDetectorTypeAddress';
    case CALENDAR_EVENT = 'PKDataDetectorTypeCalendarEvent';
}
