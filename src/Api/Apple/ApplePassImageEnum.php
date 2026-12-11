<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

/**
 * Images Apple Wallet reads from a pass bundle, as "{name}[@2x|@3x].png",
 * optionally inside a "{locale}.lproj/" folder.
 *
 * Maximum sizes are in points (multiply by the @Nx scale for pixels), from
 * Apple's Human Interface Guidelines (Wallet). The strip height depends on the
 * pass style (up to 144 points): the largest value is used.
 */
enum ApplePassImageEnum: string
{
    case ICON = 'icon';
    case LOGO = 'logo';
    case THUMBNAIL = 'thumbnail';
    case STRIP = 'strip';
    case BACKGROUND = 'background';
    case FOOTER = 'footer';
    case PERSONALIZATION_LOGO = 'personalizationLogo';

    public function maxWidth(): int
    {
        return match ($this) {
            self::ICON => 38,
            self::LOGO => 160,
            self::THUMBNAIL => 90,
            self::STRIP => 375,
            self::BACKGROUND => 180,
            self::FOOTER => 286,
            self::PERSONALIZATION_LOGO => 150,
        };
    }

    public function maxHeight(): int
    {
        return match ($this) {
            self::ICON => 38,
            self::LOGO => 50,
            self::THUMBNAIL => 90,
            self::STRIP => 144,
            self::BACKGROUND => 220,
            self::FOOTER => 15,
            self::PERSONALIZATION_LOGO => 40,
        };
    }
}
