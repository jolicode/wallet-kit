<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Exception\GooglePlatformContextRequiredException;
use Jolicode\WalletKit\Exception\WalletKitInvariantViolationException;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;

/**
 * Shared identifiers and defaults for wallet payloads. At least one of {@see $apple}, {@see $google}, or {@see $samsung} must be set before passing to a builder.
 *
 * {@see $googleDefaults} and {@see $samsungDefaults} (set by {@see withGoogleDefaults()} / {@see withSamsungDefaults()})
 * do not enable a platform: they only fill what a later {@see withGoogle()} / {@see withSamsung()} call leaves out.
 */
final class WalletPlatformContext
{
    public function __construct(
        public readonly ?AppleWalletContext $apple = null,
        public readonly ?GoogleWalletContext $google = null,
        public readonly ?SamsungWalletContext $samsung = null,
        public readonly ?GoogleWalletContext $googleDefaults = null,
        public readonly ?SamsungWalletContext $samsungDefaults = null,
    ) {
    }

    public function hasApple(): bool
    {
        return null !== $this->apple;
    }

    public function hasGoogle(): bool
    {
        return null !== $this->google;
    }

    public function hasSamsung(): bool
    {
        return null !== $this->samsung;
    }

    /**
     * Issuer name for Google Wallet *Class* resources. Uses {@see GoogleWalletContext::$issuerName} when set; otherwise Apple {@see AppleWalletContext::$organizationName}.
     *
     * @throws GooglePlatformContextRequiredException when there is no Google context (callers should guard with {@see hasGoogle()})
     * @throws WalletKitInvariantViolationException   if issuer cannot be resolved
     */
    public function googleIssuerName(): string
    {
        if (null === $this->google) {
            throw new GooglePlatformContextRequiredException('googleIssuerName() requires a Google context.');
        }

        if (null !== $this->google->issuerName && '' !== $this->google->issuerName) {
            return $this->google->issuerName;
        }

        if (null !== $this->apple) {
            return $this->apple->organizationName;
        }

        throw new WalletKitInvariantViolationException('Google issuer name is missing and no Apple context is available to fall back on.');
    }

    public function withAppleDefaults(
        string $teamIdentifier,
        string $passTypeIdentifier,
        ?string $webServiceURL = null,
        ?string $authenticationToken = null,
    ): self {
        return new self(
            new AppleWalletContext(
                teamIdentifier: $teamIdentifier,
                passTypeIdentifier: $passTypeIdentifier,
                serialNumber: '',
                organizationName: '',
                description: '',
                webServiceURL: $webServiceURL,
                authenticationToken: $authenticationToken,
            ),
            $this->google,
            $this->samsung,
            $this->googleDefaults,
            $this->samsungDefaults,
        );
    }

    public function withApple(
        string $teamIdentifier,
        string $passTypeIdentifier,
        string $serialNumber,
        string $organizationName,
        string $description,
        int $formatVersion = 1,
    ): self {
        return new self(
            new AppleWalletContext(
                teamIdentifier: $teamIdentifier,
                passTypeIdentifier: $passTypeIdentifier,
                serialNumber: $serialNumber,
                organizationName: $organizationName,
                description: $description,
                formatVersion: $formatVersion,
                webServiceURL: $this->apple?->webServiceURL,
                authenticationToken: $this->apple?->authenticationToken,
            ),
            $this->google,
            $this->samsung,
            $this->googleDefaults,
            $this->samsungDefaults,
        );
    }

    /**
     * Account-wide Google defaults (from configuration), used by {@see withGoogle()} for every argument it is not given.
     * Does not enable Google on its own: class and object ids are per pass.
     */
    public function withGoogleDefaults(
        ?string $issuerName = null,
        ReviewStatusEnum $defaultReviewStatus = ReviewStatusEnum::UNDER_REVIEW,
        StateEnum $defaultObjectState = StateEnum::ACTIVE,
    ): self {
        return new self(
            $this->apple,
            $this->google,
            $this->samsung,
            new GoogleWalletContext(
                classId: '',
                objectId: '',
                defaultReviewStatus: $defaultReviewStatus,
                defaultObjectState: $defaultObjectState,
                issuerName: $issuerName,
            ),
            $this->samsungDefaults,
        );
    }

    /**
     * Arguments left null fall back to {@see withGoogleDefaults()}, then to the built-in defaults.
     */
    public function withGoogle(
        string $classId,
        string $objectId,
        ?ReviewStatusEnum $defaultReviewStatus = null,
        ?StateEnum $defaultObjectState = null,
        ?string $issuerName = null,
    ): self {
        return new self(
            $this->apple,
            new GoogleWalletContext(
                classId: $classId,
                objectId: $objectId,
                defaultReviewStatus: $defaultReviewStatus ?? $this->googleDefaults->defaultReviewStatus ?? ReviewStatusEnum::UNDER_REVIEW,
                defaultObjectState: $defaultObjectState ?? $this->googleDefaults->defaultObjectState ?? StateEnum::ACTIVE,
                issuerName: $issuerName ?? $this->googleDefaults?->issuerName,
            ),
            $this->samsung,
            $this->googleDefaults,
            $this->samsungDefaults,
        );
    }

    /**
     * Account-wide Samsung defaults (from configuration), used by {@see withSamsung()} for every argument it is not given.
     * Does not enable Samsung on its own: the refId is per pass.
     */
    public function withSamsungDefaults(
        string $language = 'en',
        ?string $providerName = null,
        ?string $appLinkLogo = null,
        ?string $appLinkName = null,
        ?string $appLinkData = null,
    ): self {
        return new self(
            $this->apple,
            $this->google,
            $this->samsung,
            $this->googleDefaults,
            new SamsungWalletContext(
                refId: '',
                language: $language,
                appLinkLogo: $appLinkLogo,
                appLinkName: $appLinkName,
                appLinkData: $appLinkData,
                providerName: $providerName,
            ),
        );
    }

    /**
     * Arguments left null fall back to {@see withSamsungDefaults()}, then to the built-in defaults.
     */
    public function withSamsung(
        string $refId,
        ?string $language = null,
        ?string $appLinkLogo = null,
        ?string $appLinkName = null,
        ?string $appLinkData = null,
        ?string $providerName = null,
    ): self {
        $defaults = $this->samsungDefaults;

        return new self(
            $this->apple,
            $this->google,
            new SamsungWalletContext(
                refId: $refId,
                language: $language ?? $defaults->language ?? 'en',
                appLinkLogo: $appLinkLogo ?? $defaults?->appLinkLogo,
                appLinkName: $appLinkName ?? $defaults?->appLinkName,
                appLinkData: $appLinkData ?? $defaults?->appLinkData,
                providerName: $providerName ?? $defaults?->providerName,
            ),
            $this->googleDefaults,
            $this->samsungDefaults,
        );
    }
}
