<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

use Jolicode\WalletKit\Exception\InvalidIssuanceArgumentException;

/**
 * Settings of the "Add to Samsung Wallet" web and email buttons.
 *
 * Load SCRIPT_URL on the page, then either render the <samsung:wallet> tag
 * (renderTag() / tagAttributes(), lowercase attributes) or call
 * samsungWallet.addButton() with addButtonConfig() (camelCase keys).
 *
 * The "cdata" token expires about 30 seconds after it is issued: render the
 * button with a fresh token.
 *
 * @see https://developer.samsung.com/wallet/AddCardsToSamsungWallet/ImplementTheAddToSamsungWalletEntryPoint.html
 *
 * @phpstan-type ButtonOptions array{
 *     buttontype?: 'btnSW'|'btnATSW'|'qrcode',
 *     inline?: bool,
 *     locale?: string,
 *     showforced?: bool,
 *     mediatheme?: 'default'|'inversion'|'lightonly'|'darkonly',
 *     target?: string,
 * }
 */
final class SamsungWebButton
{
    public const SCRIPT_URL = 'https://us-cdn-gpp.mcsvc.samsung.com/lib/wallet-card.js';

    public const BUTTON_TYPES = ['btnSW', 'btnATSW', 'qrcode'];
    public const MEDIA_THEMES = ['default', 'inversion', 'lightonly', 'darkonly'];

    /** Option name (tag attribute) => addButton() key. */
    private const OPTION_KEYS = [
        'buttontype' => 'buttonType',
        'inline' => 'inline',
        'locale' => 'locale',
        'showforced' => 'showForced',
        'mediatheme' => 'mediaTheme',
        'target' => 'target',
    ];

    /**
     * Attributes of the <samsung:wallet> tag.
     *
     * @param ButtonOptions|array<string, mixed> $options
     *
     * @return array<string, string>
     */
    public static function tagAttributes(string $cardId, string $cdata, string $buttonId, SamsungButtonTracking $tracking, array $options = []): array
    {
        self::assertRequired($cardId, $cdata, $buttonId);

        $attributes = [
            'cardid' => $cardId,
            'cdata' => $cdata,
            'partnercode' => $tracking->partnerCode,
            'buttonid' => $buttonId,
            'rdclickurl' => $tracking->rdClickUrl,
            'rdimpressionurl' => $tracking->rdImpressionUrl,
        ];

        foreach (self::normalizeOptions($options) as $name => $value) {
            $attributes[$name] = $value;
        }

        return $attributes;
    }

    /**
     * Settings of samsungWallet.addButton({…}).
     *
     * @param string                             $targetId id of the DOM element the button is placed in
     * @param ButtonOptions|array<string, mixed> $options  same option names as tagAttributes()
     *
     * @return array<string, string>
     */
    public static function addButtonConfig(string $cardId, string $cdata, string $buttonId, string $targetId, SamsungButtonTracking $tracking, array $options = []): array
    {
        self::assertRequired($cardId, $cdata, $buttonId);

        if ('' === $targetId) {
            throw new InvalidIssuanceArgumentException('The Samsung button target ID must not be empty.');
        }

        $config = [
            'cardId' => $cardId,
            'cdata' => $cdata,
            'partnerCode' => $tracking->partnerCode,
            'targetId' => $targetId,
            'buttonId' => $buttonId,
            'RDClickUrl' => $tracking->rdClickUrl,
            'RDImpressionUrl' => $tracking->rdImpressionUrl,
        ];

        foreach (self::normalizeOptions($options) as $name => $value) {
            $config[self::OPTION_KEYS[$name]] = $value;
        }

        return $config;
    }

    /**
     * The <samsung:wallet …></samsung:wallet> tag, every value HTML-escaped.
     *
     * @param ButtonOptions|array<string, mixed> $options
     */
    public static function renderTag(string $cardId, string $cdata, string $buttonId, SamsungButtonTracking $tracking, array $options = []): string
    {
        $html = '<samsung:wallet';

        foreach (self::tagAttributes($cardId, $cdata, $buttonId, $tracking, $options) as $name => $value) {
            $html .= \sprintf(' %s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
        }

        return $html . '></samsung:wallet>';
    }

    /**
     * Email button: link the image to the Add to Wallet URL and load the impression
     * URL (e.g. as a 1×1 image) so the impression is tracked.
     *
     * @param string $atwUrl   an Add to Wallet link, e.g. IssuanceHelper::samsungDataFetchUrl()
     * @param string $imageUrl the button image
     *
     * @return array{url: string, imageUrl: string, impressionUrl: string} Samsung's URL, IMAGE_URL and RD_IMPRESSION_URL
     */
    public static function emailButton(string $atwUrl, string $imageUrl, SamsungButtonTracking $tracking): array
    {
        foreach (['Add to Wallet' => $atwUrl, 'button image' => $imageUrl] as $kind => $url) {
            if (!str_starts_with($url, 'https://')) {
                throw new InvalidIssuanceArgumentException(\sprintf('The Samsung email %s URL must be an HTTPS URL.', $kind));
            }
        }

        return [
            'url' => $atwUrl,
            'imageUrl' => $imageUrl,
            'impressionUrl' => $tracking->rdImpressionUrl,
        ];
    }

    private static function assertRequired(string $cardId, string $cdata, string $buttonId): void
    {
        foreach (['card ID' => $cardId, 'cdata token' => $cdata, 'button ID' => $buttonId] as $name => $value) {
            if ('' === $value) {
                throw new InvalidIssuanceArgumentException(\sprintf('The Samsung button %s must not be empty.', $name));
            }
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, string>
     */
    private static function normalizeOptions(array $options): array
    {
        $normalized = [];

        foreach ($options as $name => $value) {
            if (!\array_key_exists($name, self::OPTION_KEYS)) {
                throw new InvalidIssuanceArgumentException(\sprintf('Unknown Samsung button option "%s"; allowed: %s.', $name, implode(', ', array_keys(self::OPTION_KEYS))));
            }

            if (null === $value) {
                continue;
            }

            $normalized[$name] = match ($name) {
                'inline', 'showforced' => self::bool($name, $value),
                'buttontype' => self::oneOf($name, $value, self::BUTTON_TYPES),
                'mediatheme' => self::oneOf($name, $value, self::MEDIA_THEMES),
                default => self::string($name, $value),
            };
        }

        return $normalized;
    }

    private static function bool(string $name, mixed $value): string
    {
        if (!\is_bool($value)) {
            throw new InvalidIssuanceArgumentException(\sprintf('The Samsung button option "%s" must be a boolean.', $name));
        }

        return $value ? 'true' : 'false';
    }

    /**
     * @param list<string> $allowed
     */
    private static function oneOf(string $name, mixed $value, array $allowed): string
    {
        if (!\in_array($value, $allowed, true)) {
            throw new InvalidIssuanceArgumentException(\sprintf('The Samsung button option "%s" must be one of: %s.', $name, implode(', ', $allowed)));
        }

        return $value;
    }

    private static function string(string $name, mixed $value): string
    {
        if (!\is_string($value) || '' === $value) {
            throw new InvalidIssuanceArgumentException(\sprintf('The Samsung button option "%s" must be a non-empty string.', $name));
        }

        return $value;
    }
}
