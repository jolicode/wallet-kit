<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Auth;

/**
 * How ApplePushNotifier authenticates to APNs: a token (p8 JWT) or the pass type
 * certificate (mutual TLS).
 */
interface ApnsAuthenticatorInterface
{
    /**
     * HTTP client options added to the APNs request of this pass type (APNs topic):
     * "headers" (merged with the APNs headers) and/or TLS client certificate
     * options ("local_cert", "local_pk", "passphrase").
     *
     * @return array<string, mixed>
     */
    public function getRequestOptions(string $passTypeId): array;

    /**
     * Called when APNs answers 403 "ExpiredProviderToken".
     *
     * @return bool whether the push should be retried once (the credentials were refreshed)
     */
    public function onExpiredProviderToken(): bool;
}
