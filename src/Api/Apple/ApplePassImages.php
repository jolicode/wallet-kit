<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * Builds the image list of a pass bundle, localized images included, without
 * spelling the "{locale}.lproj/{name}@{scale}x.png" file names by hand:
 *
 *     $images = (new ApplePassImages())
 *         ->add(ApplePassImageEnum::ICON, '/img/icon.png')
 *         ->add(ApplePassImageEnum::ICON, '/img/icon@2x.png', scale: 2)
 *         ->add(ApplePassImageEnum::LOGO, '/img/fr/logo@2x.png', scale: 2, locale: 'fr');
 *
 *     $packager->package($pass, $images, $localizations);
 */
final class ApplePassImages
{
    /**
     * "{language}[-{script or region}…]", e.g. "fr", "en-GB", "zh-Hans", "pt_BR".
     */
    public const LOCALE_PATTERN = '/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})*$/D';

    /** @var array<string, string> file name in the bundle => local path */
    private array $files = [];

    /**
     * @param object|null $owner kept alive as long as this list, e.g. the temporary directory holding the files
     */
    public function __construct(
        /** @phpstan-ignore property.onlyWritten */
        private readonly ?object $owner = null,
    ) {
    }

    /**
     * @param int         $scale  1 (base), 2 (@2x) or 3 (@3x)
     * @param string|null $locale null for the default image, else the .lproj locale (e.g. "fr", "zh-Hans")
     *
     * @throws InvalidPayloadException on an unknown image name, scale or malformed locale
     */
    public function add(ApplePassImageEnum|string $name, string $path, int $scale = 1, ?string $locale = null): self
    {
        $this->files[self::filename($name, $scale, $locale)] = $path;

        return $this;
    }

    /**
     * @param int $scale 1, 2 or 3
     */
    public static function filename(ApplePassImageEnum|string $name, int $scale = 1, ?string $locale = null): string
    {
        if (\is_string($name)) {
            $name = ApplePassImageEnum::tryFrom($name) ?? throw new InvalidPayloadException(\sprintf('Unknown Apple pass image "%s". Expected one of: %s.', $name, implode(', ', array_map(static fn (ApplePassImageEnum $case): string => $case->value, ApplePassImageEnum::cases()))));
        }

        if (!\in_array($scale, [1, 2, 3], true)) {
            throw new InvalidPayloadException(\sprintf('The image scale must be 1, 2 or 3, %d given.', $scale));
        }

        if (null !== $locale && !self::isValidLocale($locale)) {
            throw new InvalidPayloadException(\sprintf('Invalid .lproj locale "%s" (expected e.g. "fr", "en-GB" or "zh-Hans").', $locale));
        }

        $filename = $name->value . (1 === $scale ? '' : '@' . $scale . 'x') . '.png';

        return null === $locale ? $filename : $locale . '.lproj/' . $filename;
    }

    public static function isValidLocale(string $locale): bool
    {
        return 1 === preg_match(self::LOCALE_PATTERN, $locale);
    }

    /**
     * @return array<string, string> file name in the bundle => local path
     */
    public function toArray(): array
    {
        return $this->files;
    }
}
