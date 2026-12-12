<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

/**
 * Images Apple Wallet reads from a pass bundle, as "{name}[@2x|@3x].png",
 * optionally inside a "{locale}.lproj/" folder.
 *
 * Maximum sizes are in points (multiply by the @Nx scale for pixels), from
 * Apple's Human Interface Guidelines (Wallet). The strip height depends on the
 * pass style (up to 144 points): the largest value is used. The background is
 * 180×220 (blurred behind classic event tickets), or 345×505 on poster passes
 * (poster event tickets and poster generic passes): pass $posterPass to
 * {@see maxWidth()} / {@see maxHeight()}.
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

    /**
     * @param bool $posterPass the image is for a poster pass (poster event ticket, iOS 18+, or poster generic pass, iOS 27+), whose background is larger
     */
    public function maxWidth(bool $posterPass = false): int
    {
        return match ($this) {
            self::ICON => 38,
            self::LOGO => 160,
            self::THUMBNAIL => 90,
            self::STRIP => 375,
            self::BACKGROUND => $posterPass ? 345 : 180,
            self::FOOTER => 286,
            self::PERSONALIZATION_LOGO => 150,
            self::PRIMARY_LOGO => 126,
            self::SECONDARY_LOGO => 135,
            self::ARTWORK => 358,
        };
    }

    /**
     * @param bool $posterPass the image is for a poster pass (poster event ticket, iOS 18+, or poster generic pass, iOS 27+), whose background is larger
     */
    public function maxHeight(bool $posterPass = false): int
    {
        return match ($this) {
            self::ICON => 38,
            self::LOGO => 50,
            self::THUMBNAIL => 90,
            self::STRIP => 144,
            self::BACKGROUND => $posterPass ? 505 : 220,
            self::FOOTER => 15,
            self::PERSONALIZATION_LOGO => 40,
            self::PRIMARY_LOGO => 30,
            self::SECONDARY_LOGO => 12,
            self::ARTWORK => 448,
        };
    }
}
