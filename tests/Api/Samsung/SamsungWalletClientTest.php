<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class SamsungWalletClientTest extends TestCase
{
    private string $privateKeyPath;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privatePem);

        $this->privateKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_key_') ?: '';
        file_put_contents($this->privateKeyPath, $privatePem);
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
    }

    private function createClient(MockHttpClient $httpClient, ?NormalizerInterface $normalizer = null): SamsungWalletClient
    {
        $normalizer ??= $this->createStub(NormalizerInterface::class);
        $credentials = new SamsungCredentials(
            'partner-123',
            $this->privateKeyPath,
            'cert-0001',
            region: SamsungRegionEnum::EU,
        );
        $authenticator = new SamsungRequestAuthenticator($credentials);

        return new SamsungWalletClient($httpClient, $normalizer, $authenticator, $credentials);
    }

    private function createCard(): Card
    {
        return new Card(
            type: CardTypeEnum::GENERIC,
            subType: CardSubTypeEnum::OTHERS,
            data: [],
        );
    }

    /**
     * MockHttpClient normalizes headers to "Name: value" strings.
     *
     * @param list<string> $headers
     *
     * @return array<string, string>
     */
    private static function headerMap(array $headers): array
    {
        $map = [];
        foreach ($headers as $line) {
            [$name, $value] = explode(':', $line, 2);
            $map[trim($name)] = trim($value);
        }

        return $map;
    }

    public function testCreateCardSendsTokenizedTemplateRequest(): void
    {
        $capture = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$capture) {
            $capture = ['method' => $method, 'url' => $url, 'headers' => $options['headers'] ?? [], 'body' => $options['body'] ?? null];

            return new MockResponse('{"code":"0","msg":"SUCCESS"}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['card' => ['type' => 'generic']]);

        $client = $this->createClient($httpClient, $normalizer);
        $response = $client->createCard($this->createCard());

        self::assertNotNull($capture);
        self::assertSame('POST', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/partner/v1/card/template', $capture['url']);

        $headers = self::headerMap($capture['headers']);
        self::assertStringStartsWith('Bearer ey', $headers['Authorization'] ?? '');
        self::assertSame('partner-123', $headers['x-smcs-partner-id'] ?? '');
        self::assertArrayHasKey('x-request-id', $headers);
        self::assertTrue($response->isSuccessful());
    }

    public function testUpdateCardPostsToPathWithCardId(): void
    {
        $capture = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$capture) {
            $capture = ['method' => $method, 'url' => $url];

            return new MockResponse('{"code":"0"}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['card' => []]);

        $client = $this->createClient($httpClient, $normalizer);
        $client->updateCard($this->createCard(), 'card-123');

        self::assertNotNull($capture);
        self::assertSame('POST', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/partner/v1/card/template/card-123', $capture['url']);
    }

    public function testPushCardUpdateUsesWltexEndpointWithCc2(): void
    {
        $capture = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$capture) {
            $capture = ['method' => $method, 'url' => $url, 'headers' => $options['headers'] ?? []];

            return new MockResponse('{"code":"0"}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient);
        $client->pushCardUpdate('card-123', 'event-1', 'STATE_CHANGED');

        self::assertNotNull($capture);
        self::assertSame('POST', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/wltex/cards/card-123?eventId=event-1&type=STATE_CHANGED', $capture['url']);

        $headers = self::headerMap($capture['headers']);
        self::assertSame('EU', $headers['x-smcs-cc2'] ?? '');
    }

    public function testRateLimitExceptionOn429CarriesRetryAfter(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"error":"rate limited"}', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '60'],
        ]));

        $client = $this->createClient($httpClient);

        try {
            $client->createCard($this->createCard());
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertSame(60, $e->retryAfterSeconds);
        }
    }

    public function test429WithHttpDateRetryAfterIsIgnored(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"error":"rate limited"}', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT'],
        ]));

        $client = $this->createClient($httpClient);

        try {
            $client->createCard($this->createCard());
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertNull($e->retryAfterSeconds);
        }
    }

    public function testNonJsonErrorBodyThrowsTypedException(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('<html>Bad Gateway</html>', [
            'http_code' => 502,
        ]));

        $client = $this->createClient($httpClient);

        $this->expectException(\Jolicode\WalletKit\Exception\Api\HttpRequestException::class);
        $this->expectExceptionMessage('non-JSON');
        $client->createCard($this->createCard());
    }

    /**
     * Records the last request as {method, url, headers (name => value), body (decoded JSON)}.
     *
     * @param array<string, mixed>|null $capture
     */
    private static function captureInto(?array &$capture, string $responseBody = '{"resultCode":"0"}'): MockHttpClient
    {
        return new MockHttpClient(function ($method, $url, $options) use (&$capture, $responseBody) {
            $body = $options['body'] ?? '';
            $capture = [
                'method' => $method,
                'url' => $url,
                'headers' => self::headerMap($options['headers'] ?? []),
                'body' => '' !== $body ? json_decode($body, true) : null,
            ];

            return new MockResponse($responseBody, ['http_code' => 200]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function jwtPayload(string $token): array
    {
        $parts = explode('.', $token);

        return json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    }

    /**
     * @return array<string, mixed>
     */
    private static function authBinding(array $headers): array
    {
        return self::jwtPayload(substr($headers['Authorization'], \strlen('Bearer ')))['API'];
    }

    public function testGetCardTemplate(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture, '{"resultCode":"0","template":{"cardId":"3hdpejr6qi380"}}'));
        $response = $client->getCardTemplate('3hdpejr6qi380');

        self::assertSame('GET', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/partner/v1/card/template/3hdpejr6qi380', $capture['url']);
        self::assertSame('partner-123', $capture['headers']['x-smcs-partner-id']);
        self::assertArrayHasKey('x-request-id', $capture['headers']);
        self::assertSame(['method' => 'GET', 'path' => '/partner/v1/card/template/3hdpejr6qi380'], self::authBinding($capture['headers']));
        self::assertNull($capture['body']);
        self::assertSame('3hdpejr6qi380', $response->getData()['template']['cardId']);
    }

    /**
     * @return iterable<string, array{?int, ?int, string}>
     */
    public static function provideListCardTemplatesPaging(): iterable
    {
        yield 'with paging' => [0, 20, 'https://api-eu1.mpay.samsung.com/partner/v1/card/templates?offset=0&limit=20'];
        yield 'without paging' => [null, null, 'https://api-eu1.mpay.samsung.com/partner/v1/card/templates'];
    }

    #[DataProvider('provideListCardTemplatesPaging')]
    public function testListCardTemplates(?int $offset, ?int $limit, string $expectedUrl): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));
        $client->listCardTemplates($offset, $limit);

        self::assertSame('GET', $capture['method']);
        self::assertSame($expectedUrl, $capture['url']);
        self::assertSame(['method' => 'GET', 'path' => '/partner/v1/card/templates'], self::authBinding($capture['headers']));
    }

    public function testListCardTemplatesRejectsOutOfRangeLimit(): void
    {
        $client = $this->createClient(new MockHttpClient());

        $this->expectException(\InvalidArgumentException::class);
        $client->listCardTemplates(limit: 101);
    }

    public function testUpdateCardForUserPostsCdata(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));
        $client->updateCardForUser('1656147182764415319', ['type' => 'ticket', 'data' => []]);

        self::assertSame('POST', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/atw/v1/cards/1656147182764415319/updates', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/atw/v1/cards/1656147182764415319/updates'], self::authBinding($capture['headers']));
        self::assertSame(['cdata'], array_keys($capture['body']));
        self::assertSame(['card' => ['type' => 'ticket', 'data' => []]], self::jwtPayload($capture['body']['cdata']));
    }

    public function testUpdateNotificationOnPublicDomain(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));
        $client->updateNotification(SamsungServerEndpoint::publicDomain('us'), '12584806754', CardTypeEnum::GENERIC, [
            ['refId' => 'ref-1', 'state' => CardStateEnum::UPDATED, 'fields' => 'balance'],
            ['refId' => 'BJD8W6REDA', 'state' => 'MIGRATED', 'oldRefId' => 'DG76S8DFEWR', 'atwLink' => 'https://a.swallet.link/atw/v3/x'],
        ]);

        self::assertSame('POST', $capture['method']);
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/us/wltex/cards/12584806754/updates', $capture['url']);
        self::assertSame('partner-123', $capture['headers']['x-smcs-partner-id']);
        self::assertSame(['method' => 'POST', 'path' => '/us/wltex/cards/12584806754/updates'], self::authBinding($capture['headers']));
        self::assertSame([
            'card' => [
                'type' => 'generic',
                'data' => [
                    ['refId' => 'ref-1', 'state' => 'UPDATED', 'fields' => 'balance'],
                    ['refId' => 'BJD8W6REDA', 'state' => 'MIGRATED', 'oldRefId' => 'DG76S8DFEWR', 'atwLink' => 'https://a.swallet.link/atw/v3/x'],
                ],
            ],
        ], $capture['body']);
    }

    public function testUpdateNotificationOnPrivateCallbackDomain(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));
        $client->updateNotification(SamsungServerEndpoint::callback('https://us-tsapi.walletsvc.samsung.com/'), 'card-1', CardTypeEnum::TICKET, [
            ['refId' => 'ref-ticket-0001', 'state' => CardStateEnum::DELETED],
        ]);

        self::assertSame('https://us-tsapi.walletsvc.samsung.com/wltex/cards/card-1/updates', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/wltex/cards/card-1/updates'], self::authBinding($capture['headers']));
    }

    public function testCancelNotificationDefaultsToCanceledState(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));
        $client->cancelNotification(SamsungServerEndpoint::publicDomain('kr'), '12584806754', CardTypeEnum::TICKET, [
            ['eventId' => 'event-722164a1a7'],
        ]);

        self::assertSame('POST', $capture['method']);
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/kr/wltex/cards/12584806754/cancels', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/kr/wltex/cards/12584806754/cancels'], self::authBinding($capture['headers']));
        self::assertSame(['card' => ['type' => 'ticket', 'data' => [['eventId' => 'event-722164a1a7', 'state' => 'CANCELED']]]], $capture['body']);
    }

    public function testSendNotificationPostsNotificationToken(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));
        $client->sendNotification(SamsungServerEndpoint::publicDomain('us'), '12584806754', '12353465344', ['ref-3', 'ref-4'], ['name' => 'Logan']);

        self::assertSame('POST', $capture['method']);
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/us/wltex/cards/12584806754/notifications/12353465344/send', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/us/wltex/cards/12584806754/notifications/12353465344/send'], self::authBinding($capture['headers']));

        $ndata = $capture['body']['ndata'];
        $header = json_decode(base64_decode(strtr(explode('.', $ndata)[0], '-_', '+/')), true);
        self::assertSame('NOTIFICATION', $header['cty']);
        self::assertSame(['refIds' => ['ref-3', 'ref-4'], 'data' => ['name' => 'Logan']], self::jwtPayload($ndata));
    }

    public function testCreateAndGetTargetedNotificationJob(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture, '{"resultCode":"0","id":"job-1","status":"READY"}'));
        $endpoint = SamsungServerEndpoint::publicDomain(null);

        $response = $client->createTargetedNotificationJob($endpoint, 'card-1', 'tpl-1', ['eventId' => 'event-003'], ['name' => 'Logan']);
        self::assertSame('POST', $capture['method']);
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/wltex/cards/card-1/notifications/tpl-1/jobs', $capture['url']);
        self::assertSame(['filter' => ['eventId' => 'event-003'], 'data' => ['name' => 'Logan']], $capture['body']);
        self::assertSame('READY', $response->getData()['status']);

        $client->getTargetedNotificationJob($endpoint, 'card-1', 'tpl-1', 'job-1');
        self::assertSame('GET', $capture['method']);
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/wltex/cards/card-1/notifications/tpl-1/jobs/job-1', $capture['url']);
        self::assertSame(['method' => 'GET', 'path' => '/wltex/cards/card-1/notifications/tpl-1/jobs/job-1'], self::authBinding($capture['headers']));
    }

    public function testNotificationTemplateEndpoints(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));

        $template = ['type' => 'M', 'messageType' => 'S', 'messageDetails' => [['languageCode' => 'en', 'message' => 'Hi {{name}}']]];
        $client->createNotificationTemplate('3hdpejr6qi380', $template);
        self::assertSame('POST', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/partner/v1/card/template/3hdpejr6qi380/notification', $capture['url']);
        self::assertSame(['ntemplate'], array_keys($capture['body']));
        self::assertSame($template, self::jwtPayload($capture['body']['ntemplate']));

        $client->getNotificationTemplates('3hdpejr6qi380');
        self::assertSame('GET', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/partner/v1/card/template/3hdpejr6qi380/notification', $capture['url']);

        $client->getNotificationStatistics('3hdpejr6qi380', 1764820800000, 1765134000000, 'impression', 'notif-1');
        self::assertSame('GET', $capture['method']);
        self::assertSame('https://api-eu1.mpay.samsung.com/partner/v1/card/template/3hdpejr6qi380/stats/notifications?notificationId=notif-1&start=1764820800000&end=1765134000000&metric=impression', $capture['url']);
        self::assertSame(['method' => 'GET', 'path' => '/partner/v1/card/template/3hdpejr6qi380/stats/notifications'], self::authBinding($capture['headers']));
    }

    public function testCheckServiceAvailabilityIsUnauthenticated(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture, '{"resultCode":"0","available":true,"supportKR":false}'));
        $response = $client->checkServiceAvailability('SM-G925K');

        self::assertSame('GET', $capture['method']);
        self::assertSame('https://api-us3.mpay.samsung.com/wallet/cmn/v2.0/device/available?modelName=SM-G925K&serviceType=WALLET', $capture['url']);
        self::assertSame('partner-123', $capture['headers']['partnerCode']);
        self::assertArrayNotHasKey('Authorization', $capture['headers']);
        self::assertTrue($response->getData()['available']);
    }

    public function testServerEndpointRejectsInvalidInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SamsungServerEndpoint::publicDomain('usa');
    }

    public function testServerEndpointRejectsNonHttpsCallback(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SamsungServerEndpoint::callback('http://us-tsapi.walletsvc.samsung.com');
    }
}
