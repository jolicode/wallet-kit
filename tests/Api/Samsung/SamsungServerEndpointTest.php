<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Exception\Api\InvalidSamsungCallbackUrlException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SamsungServerEndpointTest extends TestCase
{
    public function testCallbackOnSamsungHostIsAccepted(): void
    {
        $endpoint = SamsungServerEndpoint::callback('https://us-tsapi.walletsvc.samsung.com/');

        self::assertSame('https://us-tsapi.walletsvc.samsung.com', $endpoint->baseUrl);
        self::assertSame('https://us-tsapi.walletsvc.samsung.com/wltex/cards/c/updates', $endpoint->url('/wltex/cards/c/updates'));
    }

    public function testHostsAreMatchedCaseInsensitively(): void
    {
        self::assertSame('https://eu-tsapi.walletsvc.samsung.com:8443', SamsungServerEndpoint::callback('https://EU-TSAPI.WalletSvc.Samsung.com:8443')->baseUrl);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectedCallbackUrls(): iterable
    {
        yield 'attacker host' => ['https://attacker.example'];
        yield 'suffix without dot' => ['https://evilwalletsvc.samsung.com'];
        yield 'bare wildcard domain' => ['https://walletsvc.samsung.com'];
        yield 'allowlisted name as a subdomain' => ['https://us-tsapi.walletsvc.samsung.com.attacker.example'];
        yield 'userinfo' => ['https://us-tsapi.walletsvc.samsung.com@attacker.example'];
        yield 'credentials on a Samsung host' => ['https://user:pass@us-tsapi.walletsvc.samsung.com'];
        yield 'http' => ['http://us-tsapi.walletsvc.samsung.com'];
        yield 'relative' => ['/wltex'];
    }

    #[DataProvider('provideRejectedCallbackUrls')]
    public function testCallbackOutsideTheAllowlistIsRejected(string $url): void
    {
        $this->expectException(InvalidSamsungCallbackUrlException::class);

        SamsungServerEndpoint::callback($url);
    }

    public function testCustomAllowlist(): void
    {
        $allowed = ['wallet.example.com', '*.partner.example'];

        self::assertSame('https://wallet.example.com', SamsungServerEndpoint::callback('https://wallet.example.com', $allowed)->baseUrl);
        self::assertSame('https://a.b.partner.example', SamsungServerEndpoint::callback('https://a.b.partner.example', $allowed)->baseUrl);

        foreach (['https://x.wallet.example.com', 'https://partner.example', 'https://us-tsapi.walletsvc.samsung.com'] as $url) {
            try {
                SamsungServerEndpoint::callback($url, $allowed);
                self::fail(\sprintf('"%s" should be rejected.', $url));
            } catch (InvalidSamsungCallbackUrlException) {
            }
        }
    }

    public function testEmptyAllowlistRejectsEveryCallback(): void
    {
        $this->expectException(InvalidSamsungCallbackUrlException::class);

        SamsungServerEndpoint::callback('https://us-tsapi.walletsvc.samsung.com', []);
    }

    public function testPublicDomainIsWithinTheDefaultAllowlist(): void
    {
        self::assertTrue(SamsungServerEndpoint::isHostAllowed('tsapi-card.walletsvc.samsung.com', SamsungServerEndpoint::DEFAULT_ALLOWED_HOSTS));
    }
}
