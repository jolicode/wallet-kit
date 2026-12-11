<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

/**
 * Lifecycle state of a Samsung Wallet card template ("cardTemplate.state").
 *
 * Partners may only send DRAFT or VERIFYING; the other states are set by Samsung
 * and returned by the Get Wallet Card Template API.
 *
 * @phpstan-type CardTemplateState 'DRAFT'|'VERIFYING'|'REJECTED'|'ACTIVE'|'BLOCKED'
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
 */
enum CardTemplateStateEnum: string
{
    case DRAFT = 'DRAFT';
    case VERIFYING = 'VERIFYING';
    case REJECTED = 'REJECTED';
    case ACTIVE = 'ACTIVE';
    case BLOCKED = 'BLOCKED';
}
