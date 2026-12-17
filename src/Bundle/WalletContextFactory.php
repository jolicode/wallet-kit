<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle;

use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class WalletContextFactory
{
    /**
     * @param ?UrlGeneratorInterface                                                                                                 $urlGenerator       generates the Apple Web Service URL when $appleWebServiceUrl is null (optional: no router, no generated URL)
     * @param string                                                                                                                 $routePrefix        Reserved for future route-prefix customization
     * @param ?string                                                                                                                $appleWebServiceUrl explicit "webServiceURL" for Apple passes (wallet_kit.apple.webServiceUrl)
     * @param ?array{issuerName?: ?string, defaultReviewStatus?: string, defaultObjectState?: string}                                $googleDefaults     wallet_kit.google defaults, applied when Google is configured
     * @param ?array{language?: string, providerName?: ?string, appLinkLogo?: ?string, appLinkName?: ?string, appLinkData?: ?string} $samsungDefaults    wallet_kit.samsung defaults, applied when Samsung is configured
     */
    public function __construct(
        private readonly ?UrlGeneratorInterface $urlGenerator,
        private readonly ?AppleCredentials $appleCredentials,
        private readonly ?GoogleCredentials $googleCredentials = null,
        private readonly ?SamsungCredentials $samsungCredentials = null,
        private readonly string $routePrefix = '/wallet-kit',
        private readonly ?string $appleWebServiceUrl = null,
        private readonly ?array $googleDefaults = null,
        private readonly ?array $samsungDefaults = null,
    ) {
    }

    public function getGoogleCredentials(): ?GoogleCredentials
    {
        return $this->googleCredentials;
    }

    public function getSamsungCredentials(): ?SamsungCredentials
    {
        return $this->samsungCredentials;
    }

    public function getRoutePrefix(): string
    {
        return $this->routePrefix;
    }

    public function createContext(): WalletPlatformContext
    {
        $context = new WalletPlatformContext();

        // Apple defaults never enable Apple: they only fill what each pass's withApple() leaves out.
        // Several pass types may share one certificate, so the pass type identifier is optional here;
        // an explicit webServiceUrl is kept either way, a generated one needs the pass type.
        if (null !== $this->appleCredentials) {
            $passTypeIdentifier = $this->appleCredentials->passTypeIdentifier;
            $webServiceURL = $this->appleWebServiceUrl
                ?? (null !== $passTypeIdentifier ? $this->generateAppleWebServiceUrl($passTypeIdentifier) : null);

            if (null !== $this->appleCredentials->teamIdentifier || null !== $passTypeIdentifier || null !== $webServiceURL) {
                $context = $context->withAppleDefaults(
                    teamIdentifier: $this->appleCredentials->teamIdentifier,
                    passTypeIdentifier: $passTypeIdentifier,
                    webServiceURL: $webServiceURL,
                );
            }
        }

        // Google and Samsung ids are per pass: only the account-wide defaults are
        // stored, picked up by the withGoogle() / withSamsung() calls of each pass.
        if (null !== $this->googleCredentials && null !== $this->googleDefaults) {
            $context = $context->withGoogleDefaults(
                issuerName: self::stringOrNull($this->googleDefaults, 'issuerName'),
                defaultReviewStatus: ReviewStatusEnum::from(self::stringOrNull($this->googleDefaults, 'defaultReviewStatus') ?? ReviewStatusEnum::UNDER_REVIEW->value),
                defaultObjectState: StateEnum::from(self::stringOrNull($this->googleDefaults, 'defaultObjectState') ?? StateEnum::ACTIVE->value),
            );
        }

        if (null !== $this->samsungCredentials && null !== $this->samsungDefaults) {
            $context = $context->withSamsungDefaults(
                language: self::stringOrNull($this->samsungDefaults, 'language') ?? 'en',
                providerName: self::stringOrNull($this->samsungDefaults, 'providerName'),
                appLinkLogo: self::stringOrNull($this->samsungDefaults, 'appLinkLogo'),
                appLinkName: self::stringOrNull($this->samsungDefaults, 'appLinkName'),
                appLinkData: self::stringOrNull($this->samsungDefaults, 'appLinkData'),
            );
        }

        return $context;
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function stringOrNull(array $values, string $key): ?string
    {
        if (!\array_key_exists($key, $values) || null === $values[$key] || '' === $values[$key]) {
            return null;
        }

        return (string) $values[$key];
    }

    /**
     * Derives the Apple Web Service base URL from the imported Apple routes.
     *
     * Returns null — passes are then issued without web service, hence without
     * updates — when there is no router, the Apple routes are not imported, or
     * the generated URL is not HTTPS (Apple refuses it; typically http://localhost
     * when generated from the CLI without a configured request context).
     */
    private function generateAppleWebServiceUrl(string $passTypeIdentifier): ?string
    {
        if (null === $this->urlGenerator) {
            return null;
        }

        try {
            $url = $this->urlGenerator->generate(
                'wallet_kit_apple_register_device',
                [
                    'deviceId' => '__DEVICE_ID__',
                    'passTypeId' => $passTypeIdentifier,
                    'serialNumber' => '__SERIAL_NUMBER__',
                ],
                UrlGeneratorInterface::ABSOLUTE_URL,
            );
        } catch (RoutingException) {
            return null;
        }

        if (!str_starts_with($url, 'https://')) {
            return null;
        }

        // Apple appends "v1/devices/…" directly to webServiceURL (trailing slash expected),
        // so keep everything up to "/apple" and let the device append the versioned path.
        return str_replace(
            '/v1/devices/__DEVICE_ID__/registrations/' . $passTypeIdentifier . '/__SERIAL_NUMBER__',
            '/',
            $url,
        );
    }
}
