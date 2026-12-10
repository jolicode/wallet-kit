<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Bundle\Google\HttpGoogleSigningKeyProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HttpGoogleSigningKeyProviderTest extends TestCase
{
    public function testKeepsOnlyValidEcV2SigningOnlyKeysAndCaches(): void
    {
        $future = (string) ((time() + 3600) * 1000);
        $past = (string) ((time() - 3600) * 1000);
        $calls = 0;

        $client = new MockHttpClient(function () use (&$calls, $future, $past) {
            ++$calls;

            return new MockResponse(json_encode(['keys' => [
                ['keyValue' => 'valid', 'protocolVersion' => 'ECv2SigningOnly', 'keyExpiration' => $future],
                ['keyValue' => 'expired', 'protocolVersion' => 'ECv2SigningOnly', 'keyExpiration' => $past],
                ['keyValue' => 'other-protocol', 'protocolVersion' => 'ECv2', 'keyExpiration' => $future],
            ]]), ['response_headers' => ['cache-control' => 'public, max-age=600']]);
        });

        $cache = new ArrayAdapter();
        $expected = [['keyValue' => 'valid', 'keyExpiration' => (int) $future]];

        self::assertSame($expected, (new HttpGoogleSigningKeyProvider($client, cache: $cache))->getRootKeys());
        // A fresh instance reads from the shared cache, not from Google again.
        self::assertSame($expected, (new HttpGoogleSigningKeyProvider($client, cache: $cache))->getRootKeys());
        self::assertSame(1, $calls);
    }
}
