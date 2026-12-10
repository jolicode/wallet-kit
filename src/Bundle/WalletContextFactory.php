<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle;

use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class WalletContextFactory
{
    /**
     * @param ?UrlGeneratorInterface $urlGenerator       generates the Apple Web Service URL when $appleWebServiceUrl is null (optional: no router, no generated URL)
     * @param string                 $routePrefix        Reserved for future route-prefix customization
     * @param ?string                $appleWebServiceUrl explicit "webServiceURL" for Apple passes (wallet_kit.apple.webServiceUrl)
     */
    public function __construct(
        private readonly ?UrlGeneratorInterface $urlGenerator,
        private readonly ?AppleCredentials $appleCredentials,
        private readonly ?GoogleCredentials $googleCredentials = null,
        private readonly ?SamsungCredentials $samsungCredentials = null,
        private readonly string $routePrefix = '/wallet-kit',
        private readonly ?string $appleWebServiceUrl = null,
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

        if (null !== $this->appleCredentials
            && null !== $this->appleCredentials->teamIdentifier
            && null !== $this->appleCredentials->passTypeIdentifier
        ) {
            $webServiceURL = $this->appleWebServiceUrl ?? $this->generateAppleWebServiceUrl($this->appleCredentials->passTypeIdentifier);

            $context = $context->withAppleDefaults(
                teamIdentifier: $this->appleCredentials->teamIdentifier,
                passTypeIdentifier: $this->appleCredentials->passTypeIdentifier,
                webServiceURL: $webServiceURL,
            );
        }

        return $context;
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
