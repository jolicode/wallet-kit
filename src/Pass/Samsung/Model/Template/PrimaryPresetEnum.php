<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

/**
 * Preset of the card template layout "primary" section.
 *
 * landscape / square / vertical / textOnly apply to generic cards; threeFields /
 * fourFields / fiveFields apply to boarding passes.
 *
 * @phpstan-type PrimaryPreset 'landscape'|'square'|'vertical'|'textOnly'|'threeFields'|'fourFields'|'fiveFields'
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
 */
enum PrimaryPresetEnum: string
{
    case LANDSCAPE = 'landscape';
    case SQUARE = 'square';
    case VERTICAL = 'vertical';
    case TEXT_ONLY = 'textOnly';
    case THREE_FIELDS = 'threeFields';
    case FOUR_FIELDS = 'fourFields';
    case FIVE_FIELDS = 'fiveFields';
}
