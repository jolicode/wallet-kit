<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

/**
 * Predefined label for the confirmation code. Use {@see EventTicketClass::$customConfirmationCodeLabel} for free text.
 *
 * @phpstan-type ConfirmationCodeLabel 'CONFIRMATION_CODE_LABEL_UNSPECIFIED'|'CONFIRMATION_CODE'|'CONFIRMATION_NUMBER'|'ORDER_NUMBER'|'RESERVATION_NUMBER'
 */
enum ConfirmationCodeLabelEnum: string
{
    case UNSPECIFIED = 'CONFIRMATION_CODE_LABEL_UNSPECIFIED';
    case CONFIRMATION_CODE = 'CONFIRMATION_CODE';
    case CONFIRMATION_NUMBER = 'CONFIRMATION_NUMBER';
    case ORDER_NUMBER = 'ORDER_NUMBER';
    case RESERVATION_NUMBER = 'RESERVATION_NUMBER';
}
