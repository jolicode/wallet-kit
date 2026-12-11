<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Auth;

/**
 * Token-based APNs authentication: a p8 key signs a JWT sent as "authorization: bearer".
 * One key serves every pass type of the team.
 */
final class AppleApnsJwtAuthenticator implements ApnsAuthenticatorInterface
{
    public function __construct(
        private readonly AppleApnsJwtProvider $jwtProvider,
    ) {
    }

    public function getRequestOptions(string $passTypeId): array
    {
        return [
            'headers' => [
                'authorization' => 'bearer ' . $this->jwtProvider->getToken()->getAccessToken(),
            ],
        ];
    }

    public function onExpiredProviderToken(): bool
    {
        // Re-mint the JWT (e.g. after host clock skew), then retry once.
        $this->jwtProvider->invalidate();

        return true;
    }
}
