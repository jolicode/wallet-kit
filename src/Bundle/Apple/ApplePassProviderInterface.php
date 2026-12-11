<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassImages;
use Jolicode\WalletKit\Builder\BuiltWalletPass;

interface ApplePassProviderInterface
{
    public function getPass(string $passTypeIdentifier, string $serialNumber): BuiltWalletPass;

    /**
     * Localized images use "{locale}.lproj/{image}.png" keys; ApplePassImages builds them.
     *
     * @return array<string, string>|ApplePassImages filename => local path
     */
    public function getPassImages(string $passTypeIdentifier, string $serialNumber): array|ApplePassImages;

    /**
     * Serial numbers of passes updated since $since.
     *
     * $since comes from the "lastUpdated" tag the bundle returned earlier, which
     * has second precision: treat "updated since" as >= (not >), or updates made
     * within the same second as the previous answer would be missed. The bundle
     * intersects the result with the requesting device's registrations, so you
     * may return serials across all devices.
     *
     * @return string[] Serial numbers updated since $since
     */
    public function getUpdatedSerialNumbers(string $passTypeIdentifier, \DateTimeInterface $since): array;

    /**
     * Returns the opaque authentication token embedded in the pass at issuance time.
     *
     * Used by the Apple Web Service endpoints to authenticate device requests
     * via the `Authorization: ApplePass <token>` header. Return null if no pass
     * exists for the given identifier/serial pair.
     */
    public function getAuthenticationToken(string $passTypeIdentifier, string $serialNumber): ?string;

    /**
     * Returns the last modification timestamp of the pass, used to honor
     * `If-Modified-Since` on getLatestPass and to populate `lastUpdated` on
     * getSerialNumbers. Return null if the pass does not exist.
     *
     * Any timezone is accepted (headers are emitted in UTC). Values are compared
     * with second precision, as HTTP dates and the "lastUpdated" tag are.
     */
    public function getLastModified(string $passTypeIdentifier, string $serialNumber): ?\DateTimeImmutable;
}
