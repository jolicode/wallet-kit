<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

use Jolicode\WalletKit\Common\Color;

/**
 * Text color on the card art (fontColor).
 *
 * @phpstan-type FontColor 'dark'|'light'
 */
enum FontColorEnum: string
{
    case DARK = 'dark';
    case LIGHT = 'light';

    /**
     * Light text for a light foreground color, dark text otherwise (relative luminance, ITU-R BT.709).
     */
    public static function fromForeground(Color $foreground): self
    {
        [$r, $g, $b] = sscanf($foreground->hex(), '#%02x%02x%02x');
        $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;

        return $luminance >= 0.5 ? self::LIGHT : self::DARK;
    }
}
