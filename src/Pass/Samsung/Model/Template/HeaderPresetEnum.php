<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

/**
 * Preset of the card template layout "header" section.
 *
 * @phpstan-type HeaderPreset 'logo'|'logoText'|'text'
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
 */
enum HeaderPresetEnum: string
{
    case LOGO = 'logo';
    case LOGO_TEXT = 'logoText';
    case TEXT = 'text';
}
