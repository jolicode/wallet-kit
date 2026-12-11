<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

/**
 * Images Apple Wallet reads from a pass bundle, as "{name}[@2x|@3x].png",
 * optionally inside a "{locale}.lproj/" folder.
 *
 * Maximum sizes are in points (multiply by the @Nx scale for pixels), from
 * Apple's Human Interface Guidelines (Wallet). The strip height depends on the
 * pass style (up to 144 points), and so does the background (blurred 180×220
 * behind classic event tickets, 345×505 on poster passes): the largest value is used.
 * PRIMARY_LOGO, SECONDARY_LOGO and ARTWORK are the poster-pass images of Pass
 * Designer (iOS 18+ event tickets, iOS 27+ poster generic passes), sized as Pass Builder does.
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
    case PRIMARY_LOGO = 'primaryLogo';
    case SECONDARY_LOGO = 'secondaryLogo';
    case ARTWORK = 'artwork';

    public function maxWidth(): int
    {
        return match ($this) {
            self::ICON => 38,
            self::LOGO => 160,
            self::THUMBNAIL => 90,
            self::STRIP => 375,
            self::BACKGROUND => 345,
            self::FOOTER => 286,
            self::PERSONALIZATION_LOGO => 150,
            self::PRIMARY_LOGO => 126,
            self::SECONDARY_LOGO => 135,
            self::ARTWORK => 358,
        };
    }

    public function maxHeight(): int
    {
        return match ($this) {
            self::ICON => 38,
            self::LOGO => 50,
            self::THUMBNAIL => 90,
            self::STRIP => 144,
            self::BACKGROUND => 505,
            self::FOOTER => 15,
            self::PERSONALIZATION_LOGO => 40,
            self::PRIMARY_LOGO => 30,
            self::SECONDARY_LOGO => 12,
            self::ARTWORK => 448,
        };
    }
}
