<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Google;

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleApiResponse;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\Api\ApiResponseException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketObject;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightObject;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardClass;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardObject;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Issuer;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerContactInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfoActionEnum;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\PermissionRoleEnum;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permissions;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTap;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Offer\OfferClass;
use Jolicode\WalletKit\Pass\Android\Model\Offer\OfferObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcodeValues;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Tests\Support\TestKeys;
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
        $privatePem = TestKeys::rsaPrivateKeyPem();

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
        yield 'trailing newline' => ["issuer.abc\n"];
    }

    /**
     * getObject() goes through every unsafe ID; the other methods share its validation, one ID is enough.
     *
     * @return iterable<string, array{\Closure(GoogleWalletClient, string): mixed, string}>
     */
    public static function unsafeIdCalls(): iterable
    {
        foreach (self::unsafeIds() as $idName => [$id]) {
            yield 'getObject / ' . $idName => [static fn (GoogleWalletClient $c, string $id) => $c->getObject(GoogleVerticalEnum::GENERIC, $id), $id];
        }

        $calls = [
            'patchClassFields' => static fn (GoogleWalletClient $c, string $id) => $c->patchClassFields(GoogleVerticalEnum::OFFER, $id, ['hexBackgroundColor' => '#000000']),
            'patchObjectFields' => static fn (GoogleWalletClient $c, string $id) => $c->patchObjectFields(GoogleVerticalEnum::OFFER, $id, ['state' => 'EXPIRED']),
            'addClassMessage' => static fn (GoogleWalletClient $c, string $id) => $c->addClassMessage(GoogleVerticalEnum::OFFER, $id, ['header' => 'Hi']),
            'addObjectMessage' => static fn (GoogleWalletClient $c, string $id) => $c->addObjectMessage(GoogleVerticalEnum::OFFER, $id, ['header' => 'Hi']),
            'modifyLinkedOfferObjects' => static fn (GoogleWalletClient $c, string $id) => $c->modifyLinkedOfferObjects(GoogleVerticalEnum::LOYALTY, $id, ['issuer.offer']),
            'modifyLinkedOfferObjects (added offer)' => static fn (GoogleWalletClient $c, string $id) => $c->modifyLinkedOfferObjects(GoogleVerticalEnum::LOYALTY, 'issuer.member', [$id]),
            'modifyLinkedOfferObjects (removed offer)' => static fn (GoogleWalletClient $c, string $id) => $c->modifyLinkedOfferObjects(GoogleVerticalEnum::EVENT_TICKET, 'issuer.member', [], [$id]),
            'uploadTransitRotatingBarcodeValues' => static fn (GoogleWalletClient $c, string $id) => $c->uploadTransitRotatingBarcodeValues($id, ['values' => ['a']]),
            'downloadTransitRotatingBarcodeValues' => static fn (GoogleWalletClient $c, string $id) => $c->downloadTransitRotatingBarcodeValues($id),
        ];

        foreach ($calls as $name => $call) {
            yield $name => [$call, 'issuer.a/b'];
        }
    }

    /**
     * @param \Closure(GoogleWalletClient, string): mixed $call
     */
    #[DataProvider('unsafeIdCalls')]
    public function testUnsafeIdsAreRejectedBeforeAnyRequest(\Closure $call, string $id): void
    {
        $client = $this->createClient(new MockHttpClient(static fn () => self::fail('No request expected.')));

        $this->expectException(\InvalidArgumentException::class);
        $call($client, $id);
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

    public function testCreateOrUpdateClassAndObjectAreSeparateCalls(): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(function ($method, $url) use (&$requests) {
            $requests[] = $method . ' ' . substr($url, (int) strrpos($url, '/generic'));

            return 1 === \count($requests)
                ? new MockResponse('{"error":"conflict"}', ['http_code' => 409])
                : new MockResponse('{}', ['http_code' => 200]);
        });

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'test']);

        $client = $this->createClient($httpClient, $normalizer);
        $client->createOrUpdateClass($this->createPair());
        self::assertSame(['POST /genericClass', 'PUT /genericClass/issuer.genericClass'], $requests, 'the class only, updated on 409');

        $client->createOrUpdateObject($this->createPair());
        self::assertSame(['POST /genericClass', 'PUT /genericClass/issuer.genericClass', 'POST /genericObject'], $requests, 'the object only');
    }

    public function testCreateOrUpdateClassThrowsWhenGoogleRefusesTheClass(): void
    {
        $client = $this->createClient(new MockHttpClient(new MockResponse('{"error":"bad"}', ['http_code' => 400])), WalletSerializerFactory::create());

        try {
            $client->createOrUpdateClass($this->createPair());
            self::fail('ApiResponseException expected');
        } catch (ApiResponseException $e) {
            self::assertSame(400, $e->statusCode);
            self::assertStringContainsString('class', $e->getMessage());
        }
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
        yield 'validate json pass (array)' => [
            static fn (GoogleWalletClient $c) => $c->validateJsonPass(['aud' => 'google', 'typ' => 'savetowallet', 'payload' => ['genericObjects' => [['id' => 'issuer.obj']]]]),
            'POST', 'jwt/validate', ['jsonResource' => ['json' => '{"aud":"google","typ":"savetowallet","payload":{"genericObjects":[{"id":"issuer.obj"}]}}']],
        ];
        yield 'validate json pass (string)' => [
            static fn (GoogleWalletClient $c) => $c->validateJsonPass('{"aud":"google"}'),
            'POST', 'jwt/validate', ['jsonResource' => ['json' => '{"aud":"google"}']],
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

    public function testTypedIssuerSmartTapAndPermissionBodies(): void
    {
        $bodies = [];
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$bodies) {
            $bodies[$method . ' ' . $url] = json_decode($options['body'], true, 512, \JSON_THROW_ON_ERROR);

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient, WalletSerializerFactory::create());
        $issuer = new Issuer(
            name: 'Acme',
            homepageUrl: 'https://acme.test',
            contactInfo: new IssuerContactInfo(email: 'ops@acme.test', alertsEmails: ['alerts@acme.test']),
            callbackOptions: new CallbackOptions(url: 'https://acme.test/cb'),
        );
        $client->insertIssuer($issuer);
        $client->updateIssuer('3388000000012345', $issuer);
        $client->insertSmartTap(new SmartTap(id: '3388000000012345.tap', merchantId: '42', infos: [
            new IssuerToUserInfo(action: IssuerToUserInfoActionEnum::S2AP, value: 'jwt'),
        ]));
        $client->updatePermissions('3388000000012345', [
            new Permission('owner@acme.test', PermissionRoleEnum::OWNER),
            ['emailAddress' => 'ops@acme.test', 'role' => 'WRITER'],
        ]);
        $client->updatePermissions('3388000000099999', new Permissions('ignored', [new Permission('reader@acme.test', PermissionRoleEnum::READER)]));

        $base = 'https://walletobjects.googleapis.com/walletobjects/v1/';
        $issuerBody = ['name' => 'Acme', 'homepageUrl' => 'https://acme.test', 'contactInfo' => ['email' => 'ops@acme.test', 'alertsEmails' => ['alerts@acme.test']], 'callbackOptions' => ['url' => 'https://acme.test/cb']];
        self::assertSame($issuerBody, $bodies['POST ' . $base . 'issuer']);
        self::assertSame($issuerBody, $bodies['PUT ' . $base . 'issuer/3388000000012345']);
        self::assertSame(['id' => '3388000000012345.tap', 'merchantId' => '42', 'infos' => [['action' => 'S2AP', 'value' => 'jwt']]], $bodies['POST ' . $base . 'smartTap']);
        self::assertSame(['issuerId' => '3388000000012345', 'permissions' => [
            ['emailAddress' => 'owner@acme.test', 'role' => 'OWNER'],
            ['emailAddress' => 'ops@acme.test', 'role' => 'WRITER'],
        ]], $bodies['PUT ' . $base . 'permissions/3388000000012345']);
        self::assertSame(['issuerId' => '3388000000099999', 'permissions' => [
            ['emailAddress' => 'reader@acme.test', 'role' => 'READER'],
        ]], $bodies['PUT ' . $base . 'permissions/3388000000099999']);
    }

    public function testResponsesConvertToModels(): void
    {
        $httpClient = new MockHttpClient(static fn ($method, $url) => match (true) {
            str_ends_with($url, '/issuer') => new MockResponse('{"resources":[{"issuerId":"1","name":"A"},{"issuerId":"2","name":"B","contactInfo":{"email":"b@acme.test"}}]}'),
            str_contains($url, '/issuer/') => new MockResponse('{"issuerId":"3388000000012345","name":"Acme","callbackOptions":{"url":"https://acme.test/cb"}}'),
            default => new MockResponse('{"issuerId":"3388000000012345","permissions":[{"emailAddress":"a@acme.test","role":"owner"},{"emailAddress":"b@acme.test","role":"WRITER"}]}'),
        });

        $client = $this->createClient($httpClient, WalletSerializerFactory::create());

        $issuer = $client->getIssuerModel('3388000000012345');
        self::assertSame('Acme', $issuer->name);
        self::assertSame('https://acme.test/cb', $issuer->callbackOptions?->url);

        $issuers = $client->listIssuerModels();
        self::assertCount(2, $issuers);
        self::assertSame('B', $issuers[1]->name);
        self::assertSame('b@acme.test', $issuers[1]->contactInfo?->email);

        $permissions = $client->getPermissionsModel('3388000000012345');
        self::assertSame(PermissionRoleEnum::OWNER, $permissions->permissions[0]->role ?? null, 'deprecated lowercase aliases are accepted');
        self::assertSame(PermissionRoleEnum::WRITER, $permissions->permissions[1]->role ?? null);
    }

    public function testClassAndObjectResponsesConvertToModels(): void
    {
        $urls = [];
        $httpClient = new MockHttpClient(static function ($method, $url) use (&$urls) {
            $urls[] = $method . ' ' . $url;

            return str_contains($url, 'Class/')
                ? new MockResponse('{"kind":"walletobjects#loyaltyClass","id":"3388000000012345.gold","issuerName":"Acme","programName":"Gold","reviewStatus":"approved","hexBackgroundColor":"#112233"}')
                : new MockResponse('{"kind":"walletobjects#loyaltyObject","id":"3388000000012345.m1","classId":"3388000000012345.gold","state":"FUTURE_STATE","loyaltyPoints":{"balance":{"int":"12"}}}');
        });

        $client = $this->createClient($httpClient, WalletSerializerFactory::create());

        $class = $client->getClassModel(GoogleVerticalEnum::LOYALTY, '3388000000012345.gold');
        self::assertInstanceOf(LoyaltyClass::class, $class);
        self::assertSame('Gold', $class->programName);
        self::assertSame(ReviewStatusEnum::APPROVED, $class->reviewStatus);

        $object = $client->getObjectModel(GoogleVerticalEnum::LOYALTY, '3388000000012345.m1');
        self::assertInstanceOf(LoyaltyObject::class, $object);
        self::assertSame('FUTURE_STATE', $object->state);
        self::assertSame(12, $object->loyaltyPoints?->balance?->int);

        self::assertSame([
            'GET https://walletobjects.googleapis.com/walletobjects/v1/loyaltyClass/3388000000012345.gold',
            'GET https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/3388000000012345.m1',
        ], $urls);
    }

    public function testEveryVerticalMapsToItsClassAndObjectModel(): void
    {
        $httpClient = new MockHttpClient(static fn ($method, $url) => str_contains($url, 'Class/')
            ? new MockResponse('{"id":"1.c","issuerName":"Acme","reviewStatus":"UNDER_REVIEW","redemptionChannel":"ONLINE","provider":"P","title":"T","eventName":{"defaultValue":{"language":"en","value":"E"}},"merchantName":"M","flightHeader":{"carrier":{"carrierIataCode":"AF"},"flightNumber":"1"},"origin":{"airportIataCode":"CDG"},"destination":{"airportIataCode":"JFK"},"localScheduledDepartureDateTime":"2026-12-11T10:00","transitType":"RAIL"}')
            : new MockResponse('{"id":"1.o","classId":"1.c","state":"ACTIVE","cardNumber":"42","passengerName":"P","reservationInfo":{},"tripType":"ONE_WAY","cardTitle":{"defaultValue":{"language":"en","value":"T"}},"header":{"defaultValue":{"language":"en","value":"H"}}}'));
        $client = $this->createClient($httpClient, WalletSerializerFactory::create());

        foreach ([
            [GoogleVerticalEnum::GENERIC, GenericClass::class, GenericObject::class],
            [GoogleVerticalEnum::OFFER, OfferClass::class, OfferObject::class],
            [GoogleVerticalEnum::LOYALTY, LoyaltyClass::class, LoyaltyObject::class],
            [GoogleVerticalEnum::EVENT_TICKET, EventTicketClass::class, EventTicketObject::class],
            [GoogleVerticalEnum::FLIGHT, FlightClass::class, FlightObject::class],
            [GoogleVerticalEnum::TRANSIT, TransitClass::class, TransitObject::class],
            [GoogleVerticalEnum::GIFT_CARD, GiftCardClass::class, GiftCardObject::class],
        ] as [$vertical, $classModel, $objectModel]) {
            self::assertInstanceOf($classModel, $client->getClassModel($vertical, '1.c'));
            self::assertInstanceOf($objectModel, $client->getObjectModel($vertical, '1.o'));
        }
    }

    public function testToModelThrowsOnErrorResponses(): void
    {
        $client = $this->createClient(new MockHttpClient(new MockResponse('{"error":{"code":404}}', ['http_code' => 404])), WalletSerializerFactory::create());

        try {
            $client->getIssuerModel('3388000000012345');
            self::fail('ApiResponseException expected.');
        } catch (ApiResponseException $e) {
            self::assertSame(404, $e->statusCode);
            self::assertSame('{"error":{"code":404}}', $e->responseBody);
        }
    }

    public function testModelMethodsNeedADenormalizer(): void
    {
        $client = $this->createClient(new MockHttpClient(new MockResponse('{}')));

        $this->expectException(\LogicException::class);
        $client->getIssuerModel('3388000000012345');
    }

    public function testUploadRotatingBarcodeValuesSendsMultipartRelated(): void
    {
        $request = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$request) {
            $request = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse('', ['http_code' => 200]);
        });

        $values = new RotatingBarcodeValues(startDateTime: '2026-12-11T10:00:00Z', values: ['a', 'b'], periodMillis: '30000');
        $response = $this->createClient($httpClient, WalletSerializerFactory::create())
            ->uploadTransitRotatingBarcodeValues('3388000000012345.transit', $values);

        self::assertTrue($response->isSuccessful());
        self::assertSame([], $response->getData());
        self::assertSame('POST', $request['method']);
        self::assertSame('https://walletobjects.googleapis.com/upload/walletobjects/v1/transitObject/3388000000012345.transit/uploadRotatingBarcodeValues?uploadType=multipart', $request['url']);

        $contentType = self::header($request['options'], 'content-type');
        self::assertNotNull($contentType);
        self::assertSame(1, preg_match('/^multipart\/related; boundary=(\S+)$/', $contentType, $m));
        $boundary = $m[1];
        self::assertNotNull(self::header($request['options'], 'authorization'));

        $body = $request['options']['body'];
        self::assertIsString($body);
        self::assertStringEndsWith("--{$boundary}--\r\n", $body);
        $parts = \array_slice(explode("--{$boundary}", $body), 1, -1);
        self::assertCount(2, $parts);

        [$metaHeaders, $meta] = explode("\r\n\r\n", trim($parts[0]), 2);
        self::assertStringContainsString('Content-Type: application/json', $metaHeaders);
        self::assertSame('{}', $meta);

        [$mediaHeaders, $media] = explode("\r\n\r\n", trim($parts[1]), 2);
        self::assertStringContainsString('Content-Type: application/json', $mediaHeaders);
        self::assertSame(['startDateTime' => '2026-12-11T10:00:00Z', 'values' => ['a', 'b'], 'periodMillis' => '30000'], json_decode($media, true, 512, \JSON_THROW_ON_ERROR));
    }

    public function testUploadRotatingBarcodeValuesAcceptsArrayAndString(): void
    {
        $bodies = [];
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$bodies) {
            $bodies[] = $options['body'];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $client = $this->createClient($httpClient);
        $client->uploadTransitRotatingBarcodeValues('issuer.transit', ['values' => ['x']]);
        $client->uploadTransitRotatingBarcodeValues('issuer.transit', '{"values":["y"]}');

        self::assertStringContainsString("\r\n\r\n{\"values\":[\"x\"]}\r\n", $bodies[0]);
        self::assertStringContainsString("\r\n\r\n{\"values\":[\"y\"]}\r\n", $bodies[1]);
    }

    public function testDownloadRotatingBarcodeValuesKeepsRawMedia(): void
    {
        $request = null;
        $httpClient = new MockHttpClient(function ($method, $url, $options) use (&$request) {
            $request = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse("raw\x00bytes", ['http_code' => 200]);
        });

        $response = $this->createClient($httpClient)->downloadTransitRotatingBarcodeValues('3388000000012345.transit');

        self::assertSame('GET', $request['method']);
        self::assertSame('https://walletobjects.googleapis.com/walletobjects/v1/transitObject/3388000000012345.transit/downloadRotatingBarcodeValues?alt=media', $request['url']);
        self::assertNull(self::header($request['options'], 'content-type'));
        self::assertSame("raw\x00bytes", $response->getRawBody());
        self::assertSame([], $response->getData());
    }

    public function testDownloadRotatingBarcodeValuesDecodesJsonMedia(): void
    {
        $response = $this->createClient(new MockHttpClient(new MockResponse('{"values":["a"]}')))
            ->downloadTransitRotatingBarcodeValues('issuer.transit');

        self::assertSame(['values' => ['a']], $response->getData());
    }

    /**
     * @return iterable<string, array{\Closure(GoogleWalletClient): mixed}>
     */
    public static function mediaCalls(): iterable
    {
        yield 'upload' => [static fn (GoogleWalletClient $c) => $c->uploadTransitRotatingBarcodeValues('issuer.transit', ['values' => ['a']])];
        yield 'download' => [static fn (GoogleWalletClient $c) => $c->downloadTransitRotatingBarcodeValues('issuer.transit')];
    }

    /**
     * @param \Closure(GoogleWalletClient): mixed $call
     */
    #[DataProvider('mediaCalls')]
    public function testMediaEndpointsRaiseRateLimitOn429(\Closure $call): void
    {
        $client = $this->createClient(new MockHttpClient(new MockResponse('Too Many Requests', [
            'http_code' => 429,
            'response_headers' => ['Retry-After' => '12'],
        ])));

        try {
            $call($client);
            self::fail('RateLimitException expected.');
        } catch (RateLimitException $e) {
            self::assertSame(12, $e->retryAfterSeconds);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function header(array $options, string $name): ?string
    {
        foreach ($options['headers'] ?? [] as $header) {
            if (\is_string($header) && str_starts_with(strtolower($header), $name . ':')) {
                return trim(substr($header, \strlen($name) + 1));
            }
        }

        return null;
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
