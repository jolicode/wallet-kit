<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

enum SamsungRegionEnum: string
{
    case US = 'us';
    case EU = 'eu';
    case KR = 'kr';

    /**
     * Partner API host, without any API path: endpoints below build full
     * document paths ("/partner/v1/…", "/atw/v1/…") which the Authorization
     * JWS binds to (path only, excluding scheme/host/query).
     *
     * Samsung exposes a single public service domain for every region. Server
     * API calls (/wltex/…) are routed with SamsungServerEndpoint instead (cc2
     * prefix or private callback domain).
     */
    public function getBaseUrl(): string
    {
        return SamsungServerEndpoint::PUBLIC_DOMAIN;
    }

    /**
     * Region code, upper-cased. Note that "EU" is not an ISO-3166-1 country
     * code, so it cannot be used as a server API "{cc2}" path prefix.
     */
    public function getCountryCode(): string
    {
        return mb_strtoupper($this->value);
    }
}
