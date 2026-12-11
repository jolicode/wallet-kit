<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungAccount;
use Jolicode\WalletKit\Api\Samsung\SamsungAccountTypeEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\Api\HttpRequestException;
use Jolicode\WalletKit\Exception\Api\InvalidSamsungCardStateException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class SamsungWalletClientTest extends TestCase
{
    private const HOST = 'https://tsapi-card.walletsvc.samsung.com';

    private string $privateKeyPath;
    private string $samsungPublicKeyPath;
    private \OpenSSLAsymmetricKey $samsungPrivateKey;

    protected function setUp(): void
    {
        $privatePem = TestKeys::rsaPrivateKeyPem();

        $this->privateKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_key_') ?: '';
        file_put_contents($this->privateKeyPath, $privatePem);

        $samsungKey = TestKeys::rsa('second');
        $this->samsungPrivateKey = $samsungKey;
        $this->samsungPublicKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_pub_') ?: '';
        file_put_contents($this->samsungPublicKeyPath, openssl_pkey_get_details($samsungKey)['key']);
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->samsungPublicKeyPath);
    }

    private function createClient(MockHttpClient $httpClient, ?NormalizerInterface $normalizer = null, SamsungRegionEnum $region = SamsungRegionEnum::EU): SamsungWalletClient
    {
        $normalizer ??= WalletSerializerFactory::create();
        $credentials = new SamsungCredentials(
            'partner-123',
            $this->privateKeyPath,
            'cert-0001',
            publicKeyPath: $this->samsungPublicKeyPath,
            region: $region,
        );
        $authenticator = new SamsungRequestAuthenticator($credentials);

        return new SamsungWalletClient($httpClient, $normalizer, $authenticator, $credentials);
    }

    private function createTemplate(): CardTemplate
    {
        return new CardTemplate(
            title: 'Coupon',
            countryCode: 'FR',
            cardType: CardTypeEnum::COUPON,
            subType: CardSubTypeEnum::OTHERS,
        );
    }

    /**
     * Opens a JWS-wrapped JWE card token with the (test) Samsung private key.
     *
     * @return array<string, mixed>
     */
    private function openCardToken(string $token): array
    {
        $jws = explode('.', $token);
        self::assertCount(3, $jws);

        $jwe = explode('.', Jwt::base64UrlDecode($jws[1]));
        self::assertCount(5, $jwe);
        [$protected, $encryptedKey, $iv, $ciphertext, $tag] = $jwe;

        self::assertTrue(openssl_private_decrypt(Jwt::base64UrlDecode($encryptedKey), $cek, $this->samsungPrivateKey, \OPENSSL_PKCS1_PADDING));
        $plaintext = openssl_decrypt(Jwt::base64UrlDecode($ciphertext), 'aes-128-gcm', $cek, \OPENSSL_RAW_DATA, Jwt::base64UrlDecode($iv), Jwt::base64UrlDecode($tag), $protected);
        self::assertIsString($plaintext);

        $data = json_decode($plaintext, true);
        self::assertIsArray($data);

        return $data;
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

    public function testCreateCardTemplateSendsSingleWrappedCardTemplate(): void
    {
        $capture = null;
        $response = $this->createClient(self::captureInto($capture))->createCardTemplate($this->createTemplate());

        self::assertSame('POST', $capture['method']);
        self::assertSame(self::HOST . '/partner/v1/card/template', $capture['url']);
        self::assertSame('partner-123', $capture['headers']['x-smcs-partner-id']);
        self::assertSame(['method' => 'POST', 'path' => '/partner/v1/card/template'], self::authBinding($capture['headers']));
        self::assertSame(['ctemplate'], array_keys($capture['body']));
        self::assertSame([
            'cardTemplate' => [
                'title' => 'Coupon',
                'countryCode' => 'FR',
                'cardType' => 'coupon',
                'subType' => 'others',
            ],
        ], $this->openCardToken($capture['body']['ctemplate']));
        self::assertTrue($response->isSuccessful());
    }

    public function testCreateCardTemplateRequiresTitle(): void
    {
        $template = $this->createTemplate();
        $template->title = null;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"title"');
        $this->createClient(new MockHttpClient())->createCardTemplate($template);
    }

    public function testUpdateCardTemplatePostsToPathWithCardIdOnly(): void
    {
        $capture = null;
        $template = new CardTemplate(saveInServerYn: true, testingModeOff: true);
        $this->createClient(self::captureInto($capture))->updateCardTemplate($template, 'card-123');

        self::assertSame(self::HOST . '/partner/v1/card/template/card-123', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/partner/v1/card/template/card-123'], self::authBinding($capture['headers']));
        self::assertSame(
            ['cardTemplate' => ['saveInServerYn' => 'Y', 'testingModeOff' => 'Y']],
            $this->openCardToken($capture['body']['ctemplate']),
        );
    }

    public function testAddCardForUserDoesNotDoubleWrapACard(): void
    {
        $capture = null;
        $card = new Card(CardTypeEnum::COUPON, CardSubTypeEnum::OTHERS, []);
        $client = $this->createClient(self::captureInto($capture, ''));

        $response = $client->addCardForUser('card-1', $card, new SamsungAccount(SamsungAccountTypeEnum::EMAIL, 'user@example.com'));

        self::assertTrue($response->isSuccessful());
        self::assertSame(self::HOST . '/atw/v1/cards/card-1', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/atw/v1/cards/card-1'], self::authBinding($capture['headers']));
        self::assertSame([
            'card' => ['type' => 'coupon', 'subType' => 'others', 'data' => []],
            'account' => ['type' => 'email', 'value' => 'user@example.com'],
        ], $this->openCardToken($capture['body']['cdata']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideCardArrays(): iterable
    {
        yield 'normalized envelope' => [['card' => ['type' => 'ticket', 'data' => []]]];
        yield 'bare card object' => [['type' => 'ticket', 'data' => []]];
    }

    /**
     * @param array<string, mixed> $card
     */
    #[DataProvider('provideCardArrays')]
    public function testCardArraysAreWrappedOnce(array $card): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));

        $client->addCardForUser('card-1', $card, ['type' => 'phoneNumber', 'value' => '+33600000000']);
        self::assertSame([
            'card' => ['type' => 'ticket', 'data' => []],
            'account' => ['type' => 'phoneNumber', 'value' => '+33600000000'],
        ], $this->openCardToken($capture['body']['cdata']));

        $client->updateCardForUser('card-1', $card);
        self::assertSame(['card' => ['type' => 'ticket', 'data' => []]], $this->openCardToken($capture['body']['cdata']));
    }

    public function testAddCardForUserRejectsUnknownAccountType(): void
    {
        $this->expectException(\ValueError::class);
        $this->createClient(new MockHttpClient())->addCardForUser('card-1', [], ['type' => 'twitter', 'value' => 'x']);
    }

    public function testSamsungAccountRejectsTooLongValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SamsungAccount(SamsungAccountTypeEnum::CI, str_repeat('a', 65));
    }

    public function testKoreanRegionPrefixesProvisioningPaths(): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture), region: SamsungRegionEnum::KR);

        $client->addCardForUser('card-1', []);
        self::assertSame(self::HOST . '/KR/atw/v1/cards/card-1', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/KR/atw/v1/cards/card-1'], self::authBinding($capture['headers']));

        $client->updateCardForUser('card-1', []);
        self::assertSame(self::HOST . '/KR/atw/v1/cards/card-1/updates', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/KR/atw/v1/cards/card-1/updates'], self::authBinding($capture['headers']));

        // Template APIs are not region-prefixed.
        $client->getCardTemplate('card-1');
        self::assertSame(self::HOST . '/partner/v1/card/template/card-1', $capture['url']);
    }

    public function testRateLimitExceptionOn429CarriesRetryAfter(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"error":"rate limited"}', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '60'],
        ]));

        $client = $this->createClient($httpClient);

        try {
            $client->createCardTemplate($this->createTemplate());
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
            $client->createCardTemplate($this->createTemplate());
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

        $this->expectException(HttpRequestException::class);
        $this->expectExceptionMessage('non-JSON');
        $client->createCardTemplate($this->createTemplate());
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
        self::assertSame(self::HOST . '/partner/v1/card/template/3hdpejr6qi380', $capture['url']);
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
        yield 'with paging' => [0, 20, self::HOST . '/partner/v1/card/templates?offset=0&limit=20'];
        yield 'without paging' => [null, null, self::HOST . '/partner/v1/card/templates'];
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
        self::assertSame(self::HOST . '/atw/v1/cards/1656147182764415319/updates', $capture['url']);
        self::assertSame(['method' => 'POST', 'path' => '/atw/v1/cards/1656147182764415319/updates'], self::authBinding($capture['headers']));
        self::assertSame(['cdata'], array_keys($capture['body']));
        self::assertSame(['card' => ['type' => 'ticket', 'data' => []]], $this->openCardToken($capture['body']['cdata']));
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

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidUpdateNotificationEntries(): iterable
    {
        yield 'CANCELED (Cancel Notification only)' => [['refId' => 'ref-1', 'state' => CardStateEnum::CANCELED]];
        yield 'PENDING' => [['refId' => 'ref-1', 'state' => 'PENDING']];
        yield 'unknown state' => [['refId' => 'ref-1', 'state' => 'GONE']];
        yield 'MIGRATED without atwLink' => [['refId' => 'ref-2', 'state' => CardStateEnum::MIGRATED, 'oldRefId' => 'ref-1']];
        yield 'MIGRATED without oldRefId' => [['refId' => 'ref-2', 'state' => 'MIGRATED', 'atwLink' => 'https://a.swallet.link/atw/v3/x']];
    }

    /**
     * @param array<string, mixed> $entry
     */
    #[DataProvider('provideInvalidUpdateNotificationEntries')]
    public function testUpdateNotificationRejectsInvalidStates(array $entry): void
    {
        $capture = null;
        $client = $this->createClient(self::captureInto($capture));

        try {
            $client->updateNotification(SamsungServerEndpoint::publicDomain('us'), 'card-1', CardTypeEnum::GENERIC, [$entry]);
            self::fail('An InvalidSamsungCardStateException was expected.');
        } catch (InvalidSamsungCardStateException) {
        }

        self::assertNull($capture, 'Nothing is sent.');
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
        self::assertSame(['refIds' => ['ref-3', 'ref-4'], 'data' => ['name' => 'Logan']], $this->openCardToken($ndata));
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
        self::assertSame(self::HOST . '/partner/v1/card/template/3hdpejr6qi380/notification', $capture['url']);
        self::assertSame(['ntemplate'], array_keys($capture['body']));
        self::assertSame($template, $this->openCardToken($capture['body']['ntemplate']));

        $client->getNotificationTemplates('3hdpejr6qi380');
        self::assertSame('GET', $capture['method']);
        self::assertSame(self::HOST . '/partner/v1/card/template/3hdpejr6qi380/notification', $capture['url']);

        $client->getNotificationStatistics('3hdpejr6qi380', 1764820800000, 1765134000000, 'impression', 'notif-1');
        self::assertSame('GET', $capture['method']);
        self::assertSame(self::HOST . '/partner/v1/card/template/3hdpejr6qi380/stats/notifications?notificationId=notif-1&start=1764820800000&end=1765134000000&metric=impression', $capture['url']);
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
