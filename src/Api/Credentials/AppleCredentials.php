<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Credentials;

final readonly class AppleCredentials
{
    public function __construct(
        /** Path to the P12 certificate for .pkpass signing */
        public string $certificatePath,
        public string $certificatePassword,
        /** Path to WWDR intermediate CA (null = built-in AppleWWDRCAG4.cer) */
        public ?string $wwdrCertificatePath = null,
        /** Path to P8 key for APNS token-based push (optional: without it, pushes use the pass type certificate) */
        public ?string $apnsKeyPath = null,
        public ?string $apnsKeyId = null,
        public ?string $apnsTeamId = null,
        public ?string $teamIdentifier = null,
        public ?string $passTypeIdentifier = null,
        /** P12 used for certificate-based APNs push (null = the signing certificate, as Apple recommends) */
        public ?string $apnsCertificatePath = null,
        public ?string $apnsCertificatePassword = null,
    ) {
    }

    /**
     * Whether the p8 key, its key ID and the team ID are all set (token-based APNs push).
     */
    public function hasApnsJwtKey(): bool
    {
        return null !== $this->apnsKeyPath && null !== $this->apnsKeyId && null !== $this->apnsTeamId;
    }

    /**
     * The P12 used for certificate-based APNs push: Apple sends pass update pushes
     * with the certificate that signed the pass.
     */
    public function getApnsCertificatePath(): string
    {
        return $this->apnsCertificatePath ?? $this->certificatePath;
    }

    public function getApnsCertificatePassword(): string
    {
        // A dedicated APNs certificate comes with its own password.
        if (null !== $this->apnsCertificatePath) {
            return $this->apnsCertificatePassword ?? '';
        }

        return $this->certificatePassword;
    }
}
