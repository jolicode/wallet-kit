<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Google;

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleApiResponse;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class GoogleWalletClientTest extends TestCase
{
    private string $serviceAccountPath;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privatePem);

        $this->serviceAccountPath = tempnam(sys_get_temp_dir(), 'wallet_kit_sa_') ?: '';
        file_put_contents($this->serviceAccountPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'test@test.iam.gserviceaccount.com',
            'private_key' => $privatePem,
        ], \JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        @unlink($this->serviceAccountPath);
    }

    private function createClient(MockHttpClient $httpClient, ?NormalizerInterface $normalizer = null): GoogleWalletClient
    {
        $normalizer ??= $this->createStub(NormalizerInterface::class);

        // Create a real authenticator with a mock HTTP client that returns a token
        $authHttpClient = new MockHttpClient(new MockResponse(json_encode([
            'access_token' => 'test-token',
            'expires_in' => 3600,
        ], \JSON_THROW_ON_ERROR)));

        $credentials = new GoogleCredentials($this->serviceAccountPath);
        $authenticator = new GoogleOAuth2Authenticator($authHttpClient, $credentials);

        return new GoogleWalletClient($httpClient, $normalizer, $authenticator);
    }

    private function createPair(): GoogleWalletPair
    {
        return new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.genericClass'),
            new GenericObject(id: 'issuer.genericObject', classId: 'issuer.genericClass'),
        );
    }

    public function testCreateClassSendsPostToCorrectUrl(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url];

            return new MockResponse('{"id":"issuer.genericClass"}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.genericClass']);

        $client = $this->createClient($httpClient, $normalizer);
        $response = $client->createClass($this->createPair());

        self::assertSame('POST', $lastRequest['method']);
        self::assertStringContainsString('genericClass', $lastRequest['url']);
        self::assertTrue($response->isSuccessful());
    }

    public function testGetClassSendsGetToCorrectUrl(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient);
        $client->getClass(GoogleVerticalEnum::LOYALTY, 'issuer.loyaltyClass');

        self::assertSame('GET', $lastRequest['method']);
        self::assertStringContainsString('loyaltyClass/issuer.loyaltyClass', $lastRequest['url']);
    }

    public function testUpdateClassSendsPut(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.genericClass']);

        $client = $this->createClient($httpClient, $normalizer);
        $client->updateClass($this->createPair());

        self::assertSame('PUT', $lastRequest['method']);
        self::assertStringContainsString('genericClass/issuer.genericClass', $lastRequest['url']);
    }

    public function testPatchClassSendsOnlyRequestedFields(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'] ?? 'null', true)];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn([
            'id' => 'issuer.genericClass',
            'hexBackgroundColor' => '#112233',
            'issuerName' => 'Issuer',
        ]);

        $client = $this->createClient($httpClient, $normalizer);
        $client->patchClass($this->createPair(), ['hexBackgroundColor']);

        self::assertSame('PATCH', $lastRequest['method']);
        self::assertStringEndsWith('/genericClass/issuer.genericClass', $lastRequest['url']);
        self::assertSame(['id' => 'issuer.genericClass', 'hexBackgroundColor' => '#112233'], $lastRequest['body']);
    }

    public function testPatchObjectSendsOnlyRequestedFields(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'] ?? 'null', true)];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn([
            'id' => 'issuer.genericObject',
            'classId' => 'issuer.genericClass',
            'state' => 'EXPIRED',
            'barcode' => ['type' => 'QR_CODE', 'value' => 'x'],
        ]);

        $client = $this->createClient($httpClient, $normalizer);
        $client->patchObject($this->createPair(), ['state']);

        self::assertSame('PATCH', $lastRequest['method']);
        self::assertStringEndsWith('/genericObject/issuer.genericObject', $lastRequest['url']);
        self::assertSame(['id' => 'issuer.genericObject', 'state' => 'EXPIRED'], $lastRequest['body']);
    }

    public function testPatchWithEmptyFieldListThrows(): void
    {
        $client = $this->createClient(new MockHttpClient(static fn () => self::fail('No request expected.')));

        $this->expectException(\ValueError::class);
        $client->patchClass($this->createPair(), []);
    }

    public function testPatchWithUnknownFieldThrows(): void
    {
        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.genericObject', 'state' => 'ACTIVE']);

        $client = $this->createClient(new MockHttpClient(static fn () => self::fail('No request expected.')), $normalizer);

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('doesNotExist');
        $client->patchObject($this->createPair(), ['state', 'doesNotExist']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeIds(): iterable
    {
        yield 'slash' => ['issuer.a/b'];
        yield 'query' => ['issuer.a?b=c'];
        yield 'traversal' => ['..'];
        yield 'empty' => [''];
    }

    #[DataProvider('unsafeIds')]
    public function testUnsafeIdsAreRejectedBeforeAnyRequest(string $id): void
    {
        $client = $this->createClient(new MockHttpClient(static fn () => self::fail('No request expected.')));

        $this->expectException(\InvalidArgumentException::class);
        $client->getObject(GoogleVerticalEnum::GENERIC, $id);
    }

    public function testRateLimitOn429WithHtmlBody(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('<html>Too Many Requests</html>', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '30'],
        ]));

        $client = $this->createClient($httpClient);

        try {
            $client->getClass(GoogleVerticalEnum::GENERIC, 'issuer.genericClass');
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertSame(30, $e->retryAfterSeconds);
        }
    }

    public function testCreateObjectSendsPost(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.genericObject']);

        $client = $this->createClient($httpClient, $normalizer);
        $client->createObject($this->createPair());

        self::assertSame('POST', $lastRequest['method']);
        self::assertStringContainsString('genericObject', $lastRequest['url']);
        self::assertStringNotContainsString('genericObject/', $lastRequest['url']);
    }

    public function testGetObjectSendsGet(): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient);
        $client->getObject(GoogleVerticalEnum::EVENT_TICKET, 'issuer.eventObj');

        self::assertSame('GET', $lastRequest['method']);
        self::assertStringContainsString('eventTicketObject/issuer.eventObj', $lastRequest['url']);
    }

    public function testAuthorizationHeaderIsSent(): void
    {
        $capturedOptions = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$capturedOptions) {
            $capturedOptions = $options;

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient);
        $client->getClass(GoogleVerticalEnum::GENERIC, 'test');

        self::assertNotNull($capturedOptions);
        $headers = $capturedOptions['headers'] ?? [];
        $authFound = false;
        foreach ($headers as $header) {
            if (\is_string($header) && str_starts_with(strtolower($header), 'authorization:')) {
                self::assertStringContainsString('Bearer ', $header);
                $authFound = true;
            }
        }

        self::assertTrue($authFound, 'Authorization header should be present');
    }

    public function testVerticalUrlMapping(): void
    {
        $urls = [];
        $httpClient = new MockHttpClient(function ($method, $url) use (&$urls) {
            $urls[] = $url;

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient);

        $verticals = [
            ['vertical' => GoogleVerticalEnum::FLIGHT, 'expected' => 'flightClass'],
            ['vertical' => GoogleVerticalEnum::EVENT_TICKET, 'expected' => 'eventTicketClass'],
            ['vertical' => GoogleVerticalEnum::GIFT_CARD, 'expected' => 'giftCardClass'],
            ['vertical' => GoogleVerticalEnum::LOYALTY, 'expected' => 'loyaltyClass'],
            ['vertical' => GoogleVerticalEnum::OFFER, 'expected' => 'offerClass'],
            ['vertical' => GoogleVerticalEnum::TRANSIT, 'expected' => 'transitClass'],
            ['vertical' => GoogleVerticalEnum::GENERIC, 'expected' => 'genericClass'],
        ];

        foreach ($verticals as $entry) {
            $client->getClass($entry['vertical'], 'test-id');
        }

        foreach ($verticals as $i => $entry) {
            self::assertStringContainsString($entry['expected'], $urls[$i]);
        }
    }

    public function testRateLimitExceptionOn429(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('{"error":"rate limited"}', [
            'http_code' => 429,
            'response_headers' => ['retry-after' => '30'],
        ]));

        $client = $this->createClient($httpClient);

        $this->expectException(RateLimitException::class);
        $client->getClass(GoogleVerticalEnum::GENERIC, 'test');
    }

    public function testCreateOrUpdatePassCreatesClassAndObject(): void
    {
        $requestCount = 0;
        $httpClient = new MockHttpClient(function () use (&$requestCount) {
            ++$requestCount;

            return new MockResponse('{"id":"test"}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'test']);

        $client = $this->createClient($httpClient, $normalizer);
        $client->createOrUpdatePass($this->createPair());

        // At least 2 requests: createClass + createObject
        self::assertGreaterThanOrEqual(2, $requestCount);
    }

    public function testCreateOrUpdatePassUpdatesObjectOn409(): void
    {
        $requestMethods = [];
        $callIndex = 0;
        $httpClient = new MockHttpClient(function ($method) use (&$requestMethods, &$callIndex) {
            $requestMethods[] = $method;
            ++$callIndex;

            // 1st call: createClass -> 200
            // 2nd call: createObject -> 409
            // 3rd call: updateObject -> 200
            return match ($callIndex) {
                1 => new MockResponse('{}', ['http_code' => 200]),
                2 => new MockResponse('{"error":"conflict"}', ['http_code' => 409]),
                default => new MockResponse('{}', ['http_code' => 200]),
            };
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'test']);

        $client = $this->createClient($httpClient, $normalizer);
        $client->createOrUpdatePass($this->createPair());

        self::assertCount(3, $requestMethods);
        self::assertSame('POST', $requestMethods[0]); // createClass
        self::assertSame('POST', $requestMethods[1]); // createObject
        self::assertSame('PUT', $requestMethods[2]);   // updateObject
    }

    /**
     * @param \Closure(GoogleWalletClient): mixed $call
     * @param array<string, mixed>|null           $expectedBody
     */
    #[DataProvider('provideEndpoints')]
    public function testEndpointRequest(\Closure $call, string $expectedMethod, string $expectedUrl, ?array $expectedBody): void
    {
        $lastRequest = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$lastRequest) {
            $lastRequest = ['method' => $method, 'url' => $url, 'body' => $options['body'] ?? ''];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['header' => 'Hi', 'body' => 'There']);

        $response = $call($this->createClient($httpClient, $normalizer));

        self::assertInstanceOf(GoogleApiResponse::class, $response);
        self::assertSame($expectedMethod, $lastRequest['method']);
        self::assertSame('https://walletobjects.googleapis.com/walletobjects/v1/' . $expectedUrl, $lastRequest['url']);

        if (null === $expectedBody) {
            self::assertSame('', $lastRequest['body']);
        } else {
            self::assertSame($expectedBody, json_decode($lastRequest['body'], true, 512, \JSON_THROW_ON_ERROR));
        }
    }

    /**
     * @return iterable<string, array{\Closure(GoogleWalletClient): mixed, string, string, array<string, mixed>|null}>
     */
    public static function provideEndpoints(): iterable
    {
        yield 'patch class fields' => [
            static fn (GoogleWalletClient $c) => $c->patchClassFields(GoogleVerticalEnum::OFFER, 'issuer.offer', ['hexBackgroundColor' => '#000000']),
            'PATCH', 'offerClass/issuer.offer', ['hexBackgroundColor' => '#000000'],
        ];
        yield 'patch object fields' => [
            static fn (GoogleWalletClient $c) => $c->patchObjectFields(GoogleVerticalEnum::GIFT_CARD, 'issuer.gift', ['state' => 'EXPIRED']),
            'PATCH', 'giftCardObject/issuer.gift', ['state' => 'EXPIRED'],
        ];
        yield 'add class message (model)' => [
            static fn (GoogleWalletClient $c) => $c->addClassMessage(GoogleVerticalEnum::EVENT_TICKET, 'issuer.event', new Message(header: 'Hi', body: 'There')),
            'POST', 'eventTicketClass/issuer.event/addMessage', ['message' => ['header' => 'Hi', 'body' => 'There']],
        ];
        yield 'add object message (normalized)' => [
            static fn (GoogleWalletClient $c) => $c->addObjectMessage(GoogleVerticalEnum::TRANSIT, 'issuer.transit', ['header' => 'Delay', 'messageType' => 'TEXT_AND_NOTIFY']),
            'POST', 'transitObject/issuer.transit/addMessage', ['message' => ['header' => 'Delay', 'messageType' => 'TEXT_AND_NOTIFY']],
        ];
        yield 'list classes' => [
            static fn (GoogleWalletClient $c) => $c->listClasses(GoogleVerticalEnum::LOYALTY, '3388000000012345', 'next-token', 20),
            'GET', 'loyaltyClass?issuerId=3388000000012345&token=next-token&maxResults=20', null,
        ];
        yield 'list objects' => [
            static fn (GoogleWalletClient $c) => $c->listObjects(GoogleVerticalEnum::FLIGHT, 'issuer.flight'),
            'GET', 'flightObject?classId=issuer.flight', null,
        ];
        yield 'modify linked offers' => [
            static fn (GoogleWalletClient $c) => $c->modifyLinkedOfferObjects(GoogleVerticalEnum::LOYALTY, 'issuer.member', ['issuer.offer1'], ['issuer.offer2']),
            'POST', 'loyaltyObject/issuer.member/modifyLinkedOfferObjects', ['linkedOfferObjectIds' => ['addLinkedOfferObjectIds' => ['issuer.offer1'], 'removeLinkedOfferObjectIds' => ['issuer.offer2']]],
        ];
        yield 'insert jwt' => [
            static fn (GoogleWalletClient $c) => $c->insertJwt('a.b.c'),
            'POST', 'jwt', ['jwt' => 'a.b.c'],
        ];
        yield 'validate jwt' => [
            static fn (GoogleWalletClient $c) => $c->validateJwt('a.b.c'),
            'POST', 'jwt/validate', ['jwtResource' => ['jwt' => 'a.b.c']],
        ];
        yield 'get issuer' => [
            static fn (GoogleWalletClient $c) => $c->getIssuer('3388000000012345'),
            'GET', 'issuer/3388000000012345', null,
        ];
        yield 'list issuers' => [
            static fn (GoogleWalletClient $c) => $c->listIssuers(),
            'GET', 'issuer', null,
        ];
        yield 'insert issuer' => [
            static fn (GoogleWalletClient $c) => $c->insertIssuer(['name' => 'Acme']),
            'POST', 'issuer', ['name' => 'Acme'],
        ];
        yield 'update issuer' => [
            static fn (GoogleWalletClient $c) => $c->updateIssuer('3388000000012345', ['name' => 'Acme']),
            'PUT', 'issuer/3388000000012345', ['name' => 'Acme'],
        ];
        yield 'patch issuer' => [
            static fn (GoogleWalletClient $c) => $c->patchIssuer('3388000000012345', ['homepageUrl' => 'https://acme.test']),
            'PATCH', 'issuer/3388000000012345', ['homepageUrl' => 'https://acme.test'],
        ];
        yield 'insert smart tap' => [
            static fn (GoogleWalletClient $c) => $c->insertSmartTap(['id' => '3388000000012345.abc', 'merchantId' => '123']),
            'POST', 'smartTap', ['id' => '3388000000012345.abc', 'merchantId' => '123'],
        ];
        yield 'get permissions' => [
            static fn (GoogleWalletClient $c) => $c->getPermissions('3388000000012345'),
            'GET', 'permissions/3388000000012345', null,
        ];
        yield 'update permissions' => [
            static fn (GoogleWalletClient $c) => $c->updatePermissions('3388000000012345', [['emailAddress' => 'ops@acme.test', 'role' => 'WRITER']]),
            'PUT', 'permissions/3388000000012345', ['issuerId' => '3388000000012345', 'permissions' => [['emailAddress' => 'ops@acme.test', 'role' => 'WRITER']]],
        ];
        yield 'set pass update notice' => [
            static fn (GoogleWalletClient $c) => $c->setPassUpdateNotice('3388000000012345.pass', 'https://acme.test/update', 'sig'),
            'POST', 'privateContent/setPassUpdateNotice', ['externalPassId' => '3388000000012345.pass', 'updateUri' => 'https://acme.test/update', 'updatedPassJwtSignature' => 'sig'],
        ];
    }

    public function testResourceIdsAreUrlEncoded(): void
    {
        $lastUrl = null;
        $httpClient = new MockHttpClient(function ($method, $url) use (&$lastUrl) {
            $lastUrl = $url;

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $this->createClient($httpClient)->getIssuer('../evil');

        self::assertSame('https://walletobjects.googleapis.com/walletobjects/v1/issuer/..%2Fevil', $lastUrl);
    }

    public function testModifyLinkedOfferObjectsRejectsUnsupportedVertical(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createClient(new MockHttpClient())->modifyLinkedOfferObjects(GoogleVerticalEnum::GENERIC, 'issuer.generic', ['issuer.offer']);
    }
}
