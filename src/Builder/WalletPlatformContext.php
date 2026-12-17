<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Exception\GooglePlatformContextRequiredException;
use Jolicode\WalletKit\Exception\InvalidWalletPlatformContextException;
use Jolicode\WalletKit\Exception\WalletKitInvariantViolationException;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;

/**
 * Shared identifiers and defaults for wallet payloads. At least one of {@see $apple}, {@see $google}, or {@see $samsung} must be set before passing to a builder.
 *
 * {@see $appleDefaults}, {@see $googleDefaults} and {@see $samsungDefaults} (set by {@see withAppleDefaults()},
 * {@see withGoogleDefaults()} / {@see withSamsungDefaults()}) do not enable a platform: they only fill what a later
 * {@see withApple()} / {@see withGoogle()} / {@see withSamsung()} call leaves out.
 */
final class WalletPlatformContext
{
    public function __construct(
        public readonly ?AppleWalletContext $apple = null,
        public readonly ?GoogleWalletContext $google = null,
        public readonly ?SamsungWalletContext $samsung = null,
        public readonly ?GoogleWalletContext $googleDefaults = null,
        public readonly ?SamsungWalletContext $samsungDefaults = null,
        /** Empty strings mean "not set": only the non-empty identifiers, the URL and the token are used. */
        public readonly ?AppleWalletContext $appleDefaults = null,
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

        if (null !== $this->apple && '' !== $this->apple->organizationName) {
            return $this->apple->organizationName;
        }

        throw new WalletKitInvariantViolationException('Google issuer name is missing and no Apple organization name is available to fall back on.');
    }

    /**
     * Account-wide Apple defaults (from configuration), used by {@see withApple()} for every identifier it is not given.
     * Does not enable Apple on its own: the serial number, organization name and description are per pass.
     */
    public function withAppleDefaults(
        ?string $teamIdentifier = null,
        ?string $passTypeIdentifier = null,
        ?string $webServiceURL = null,
        ?string $authenticationToken = null,
    ): self {
        return new self(
            $this->apple,
            $this->google,
            $this->samsung,
            $this->googleDefaults,
            $this->samsungDefaults,
            new AppleWalletContext(
                teamIdentifier: $teamIdentifier ?? '',
                passTypeIdentifier: $passTypeIdentifier ?? '',
                serialNumber: '',
                organizationName: '',
                description: '',
                webServiceURL: $webServiceURL,
                authenticationToken: $authenticationToken,
            ),
        );
    }

    /**
     * Identifiers left null fall back to {@see withAppleDefaults()}. The Web Service URL and token come from the
     * current Apple context, then from the defaults.
     *
     * @throws InvalidWalletPlatformContextException when the team or pass type identifier is neither given nor defaulted
     */
    public function withApple(
        ?string $teamIdentifier,
        ?string $passTypeIdentifier,
        string $serialNumber,
        string $organizationName,
        string $description,
        int $formatVersion = 1,
    ): self {
        $teamIdentifier ??= self::nonEmpty($this->apple?->teamIdentifier) ?? self::nonEmpty($this->appleDefaults?->teamIdentifier);
        $passTypeIdentifier ??= self::nonEmpty($this->apple?->passTypeIdentifier) ?? self::nonEmpty($this->appleDefaults?->passTypeIdentifier);

        if (null === $teamIdentifier || '' === $teamIdentifier) {
            throw InvalidWalletPlatformContextException::appleIdentifierMissing('teamIdentifier');
        }
        if (null === $passTypeIdentifier || '' === $passTypeIdentifier) {
            throw InvalidWalletPlatformContextException::appleIdentifierMissing('passTypeIdentifier');
        }

        return new self(
            new AppleWalletContext(
                teamIdentifier: $teamIdentifier,
                passTypeIdentifier: $passTypeIdentifier,
                serialNumber: $serialNumber,
                organizationName: $organizationName,
                description: $description,
                formatVersion: $formatVersion,
                webServiceURL: $this->apple->webServiceURL ?? $this->appleDefaults?->webServiceURL,
                authenticationToken: $this->apple->authenticationToken ?? $this->appleDefaults?->authenticationToken,
            ),
            $this->google,
            $this->samsung,
            $this->googleDefaults,
            $this->samsungDefaults,
            $this->appleDefaults,
        );
    }

    private static function nonEmpty(?string $value): ?string
    {
        return null === $value || '' === $value ? null : $value;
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
            $this->appleDefaults,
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
            $this->appleDefaults,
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
            $this->appleDefaults,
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
            $this->appleDefaults,
        );
    }
}
