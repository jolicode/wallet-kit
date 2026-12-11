<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Credentials;

use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;

final readonly class SamsungCredentials
{
    /**
     * @param string            $privateKeyPath path to the partner RSA private key used to sign
     *                                          Authorization JWS and card data tokens
     * @param string            $certificateId  Certificate identifier issued when the CSR/certificate
     *                                          is registered on the Samsung Partner site ("onboarding").
     *                                          Required in every Authorization JWS header.
     * @param string|null       $publicKeyPath  Path to Samsung's public certificate (PEM). Required to
     *                                          encrypt card data tokens ("cdata" / "ctemplate" JWE) and
     *                                          used to verify inbound notification signatures; when null,
     *                                          bundle callbacks accept requests while logging a warning.
     * @param SamsungRegionEnum $region         partner region: every region uses the public service domain,
     *                                          KR prefixes the "/atw" provisioning paths with "/KR"
     */
    public function __construct(
        public string $partnerId,
        public string $privateKeyPath,
        public string $certificateId,
        public ?string $publicKeyPath = null,
        public SamsungRegionEnum $region = SamsungRegionEnum::EU,
    ) {
    }
}
