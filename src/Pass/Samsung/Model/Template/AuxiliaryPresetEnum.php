<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

/**
 * Preset of the card template layout "auxiliary" section.
 *
 * @phpstan-type AuxiliaryPreset 'twoFields'|'threeFields'|'fourFields'
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
 */
enum AuxiliaryPresetEnum: string
{
    case TWO_FIELDS = 'twoFields';
    case THREE_FIELDS = 'threeFields';
    case FOUR_FIELDS = 'fourFields';
}
