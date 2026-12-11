<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Google\ThrottledGoogleDispatcher;
use Jolicode\WalletKit\Bundle\Processor\GoogleApiProcessor;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\UnknownOperationTypeException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Tests\Bundle\InMemoryPendingOperationRepository;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class GoogleApiProcessorTest extends TestCase
{
    private string $serviceAccountPath;

    /** @var list<array{method: string, url: string, body: string}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $privatePem = TestKeys::rsaPrivateKeyPem();

        $this->serviceAccountPath = tempnam(sys_get_temp_dir(), 'wallet_kit_sa_') ?: '';
        file_put_contents($this->serviceAccountPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'test@test.iam.gserviceaccount.com',
            'private_key' => $privatePem,
        ], \JSON_THROW_ON_ERROR));

        $this->requests = [];
    }

    protected function tearDown(): void
    {
        @unlink($this->serviceAccountPath);
    }

    /**
     * @param list<int|array{int, string}> $responses one per expected API call: a status code, or [status code, Retry-After]
     */
    private function createProcessor(array $responses): GoogleApiProcessor
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => (string) ($options['body'] ?? '')];
            $response = array_shift($responses) ?? 200;
            [$status, $retryAfter] = \is_array($response) ? $response : [$response, null];

            return new MockResponse('{}', ['http_code' => $status, 'response_headers' => null === $retryAfter ? [] : ['Retry-After' => $retryAfter]]);
        });

        $authHttpClient = new MockHttpClient(new MockResponse(json_encode(['access_token' => 'token', 'expires_in' => 3600], \JSON_THROW_ON_ERROR)));
        $authenticator = new GoogleOAuth2Authenticator($authHttpClient, new GoogleCredentials($this->serviceAccountPath));

        // The real wallet serializer, as wired by the bundle: the queued pair
        // must survive the dispatcher → processor round trip.
        $serializer = WalletSerializerFactory::create();

        return new GoogleApiProcessor(new GoogleWalletClient($httpClient, $serializer, $authenticator), $serializer);
    }

    private static function pair(string $suffix = ''): GoogleWalletPair
    {
        return new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.genericClass' . $suffix, enableSmartTap: true),
            new GenericObject(id: 'issuer.genericObject' . $suffix, classId: 'issuer.genericClass' . $suffix, state: StateEnum::ACTIVE),
        );
    }

    /**
     * The "pair" exactly as ThrottledGoogleDispatcher stores it.
     *
     * @return array<string, mixed>
     */
    private static function normalizedPair(string $suffix = ''): array
    {
        /** @var array<string, mixed> $pair */
        $pair = WalletSerializerFactory::create()->normalize(self::pair($suffix));

        return $pair;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function operation(array $payload): PendingOperation
    {
        return new PendingOperation(WalletPlatformEnum::GOOGLE, 'batch', $payload);
    }

    /**
     * @param list<string> $fields
     */
    #[DataProvider('providePairOperations')]
    public function testPairOperationSendsExpectedRequest(string $operationType, string $expectedMethod, string $expectedUrlSuffix, array $fields, array $expectedBody): void
    {
        $result = $this->createProcessor([200])->process([self::operation(['operationType' => $operationType, 'pair' => self::normalizedPair(), 'fields' => $fields])]);

        self::assertCount(1, $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame($expectedMethod, $this->requests[0]['method']);
        self::assertStringEndsWith($expectedUrlSuffix, $this->requests[0]['url']);
        self::assertSame($expectedBody, json_decode($this->requests[0]['body'], true));
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>, array<string, mixed>}>
     */
    public static function providePairOperations(): iterable
    {
        $class = ['id' => 'issuer.genericClass', 'enableSmartTap' => true];
        $object = ['id' => 'issuer.genericObject', 'classId' => 'issuer.genericClass', 'state' => 'ACTIVE'];

        yield 'create_class' => ['create_class', 'POST', '/genericClass', [], $class];
        yield 'update_class' => ['update_class', 'PUT', '/genericClass/issuer.genericClass', [], $class];
        yield 'patch_class' => ['patch_class', 'PATCH', '/genericClass/issuer.genericClass', ['enableSmartTap'], $class];
        yield 'create_object' => ['create_object', 'POST', '/genericObject', [], $object];
        yield 'update_object' => ['update_object', 'PUT', '/genericObject/issuer.genericObject', [], $object];
        yield 'patch_object' => ['patch_object', 'PATCH', '/genericObject/issuer.genericObject', ['state'], ['id' => 'issuer.genericObject', 'state' => 'ACTIVE']];
    }

    public function testDispatcherToProcessorRoundTrip(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        (new ThrottledGoogleDispatcher($bus, $repository, WalletSerializerFactory::create()))->dispatchBulkCreateOrUpdate([self::pair()]);

        // The stored payload is plain JSON: it goes through the database as such.
        $payload = json_decode(json_encode($repository->enqueued[0]->payload, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);

        $result = $this->createProcessor([200, 200])->process([self::operation($payload)]);

        self::assertCount(1, $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame(['POST', 'POST'], array_column($this->requests, 'method'));
        self::assertSame(['id' => 'issuer.genericClass', 'enableSmartTap' => true], json_decode($this->requests[0]['body'], true));
        self::assertSame(['id' => 'issuer.genericObject', 'classId' => 'issuer.genericClass', 'state' => 'ACTIVE'], json_decode($this->requests[1]['body'], true));
    }

    public function testCorruptPairIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([])->process([self::operation(['operationType' => 'create_object', 'pair' => ['vertical' => 'generic']])]);

        self::assertCount(1, $result->getFailures());
        self::assertSame([], $this->requests);
    }

    public function testRateLimitMidBatchKeepsEarlierOutcomesAndRequeuesTheRest(): void
    {
        $operations = [
            self::operation(['operationType' => 'update_object', 'pair' => self::normalizedPair('1')]),
            self::operation(['operationType' => 'update_object', 'pair' => self::normalizedPair('2')]),
            self::operation(['operationType' => 'update_object', 'pair' => self::normalizedPair('3')]),
        ];

        $result = $this->createProcessor([200, [429, '30']])->process($operations);

        self::assertSame([$operations[0]], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([$operations[1], $operations[2]], $result->getRateLimited());
        self::assertSame(30, $result->getRetryAfterSeconds());
        self::assertCount(2, $this->requests, 'nothing is sent after the throttled call');
    }

    public function testPatchOperationWithoutFieldsIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([200])->process([self::operation(['operationType' => 'patch_class', 'pair' => self::normalizedPair()])]);

        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('fields', $result->getFailures()[0]['error']);
        self::assertSame([], $this->requests);
    }

    public function testRejectedSingleOperationIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([400])->process([self::operation(['operationType' => 'update_object', 'pair' => self::normalizedPair()])]);

        self::assertSame([], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('HTTP 400', $result->getFailures()[0]['error']);
    }

    public function testRejectedCreateOrUpdateIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([500])->process([self::operation(['operationType' => 'create_or_update', 'pair' => self::normalizedPair()])]);

        self::assertCount(1, $result->getFailures());
    }

    /**
     * A create_or_update operation of class $class, object $object.
     */
    private static function createOrUpdate(string $class, string $object): PendingOperation
    {
        /** @var array<string, mixed> $pair */
        $pair = WalletSerializerFactory::create()->normalize(new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.' . $class),
            new GenericObject(id: 'issuer.' . $object, classId: 'issuer.' . $class),
        ));

        return self::operation(['operationType' => 'create_or_update', 'pair' => $pair]);
    }

    public function testCreateOrUpdateSendsTheClassOncePerClass(): void
    {
        $operations = [
            self::createOrUpdate('classA', 'object1'),
            self::createOrUpdate('classA', 'object2'),
            self::createOrUpdate('classB', 'object3'),
            self::createOrUpdate('classA', 'object4'),
        ];

        // classA exists (409 → PUT), classB is created.
        $result = $this->createProcessor([409, 200, 200, 200, 200, 200, 200])->process($operations);

        self::assertSame($operations, $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([
            'POST /genericClass',
            'PUT /genericClass/issuer.classA',
            'POST /genericObject',
            'POST /genericObject',
            'POST /genericClass',
            'POST /genericObject',
            'POST /genericObject',
        ], array_map(static fn (array $r): string => $r['method'] . ' ' . substr($r['url'], (int) strrpos($r['url'], '/generic')), $this->requests));
        self::assertSame(
            ['issuer.object1', 'issuer.object2', 'issuer.object3', 'issuer.object4'],
            array_map(static fn (array $r): string => json_decode($r['body'], true)['id'], array_values(array_filter($this->requests, static fn (array $r): bool => str_ends_with($r['url'], '/genericObject')))),
        );
    }

    public function testClassFailureFailsEveryOperationOfThatClass(): void
    {
        [$a1, $a2, $b] = [self::createOrUpdate('classA', 'object1'), self::createOrUpdate('classA', 'object2'), self::createOrUpdate('classB', 'object3')];

        // classA is refused (400), classB and its object go through.
        $result = $this->createProcessor([400, 200, 200])->process([$a1, $b, $a2]);

        self::assertSame([$b], $result->getSuccesses());
        self::assertSame([$a1, $a2], array_column($result->getFailures(), 'operation'));
        self::assertSame($result->getFailures()[0]['error'], $result->getFailures()[1]['error'], 'the same class error');
        self::assertTrue($result->isPermanentFailure($a1));
        self::assertTrue($result->isPermanentFailure($a2));
        self::assertCount(3, $this->requests, 'classA is not retried for its second operation');
    }

    public function testRetryableClassFailureStaysRetryableForEveryOperationOfThatClass(): void
    {
        [$a1, $a2] = [self::createOrUpdate('classA', 'object1'), self::createOrUpdate('classA', 'object2')];

        $result = $this->createProcessor([503])->process([$a1, $a2]);

        self::assertSame([$a1, $a2], array_column($result->getFailures(), 'operation'));
        self::assertFalse($result->isPermanentFailure($a1));
        self::assertFalse($result->isPermanentFailure($a2));
        self::assertCount(1, $this->requests);
    }

    public function testRateLimitedClassRequeuesTheRest(): void
    {
        $operations = [self::createOrUpdate('classA', 'object1'), self::createOrUpdate('classA', 'object2')];

        $result = $this->createProcessor([[429, '20']])->process($operations);

        self::assertSame($operations, $result->getRateLimited());
        self::assertSame(20, $result->getRetryAfterSeconds());
        self::assertCount(1, $this->requests);
    }

    public function testAddMessageToObject(): void
    {
        $result = $this->createProcessor([200])->process([self::operation([
            'operationType' => 'add_message',
            'vertical' => 'loyalty',
            'target' => 'object',
            'resourceId' => 'issuer.member',
            'message' => ['header' => 'Hello', 'body' => 'World'],
        ])]);

        self::assertCount(1, $result->getSuccesses());
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertStringEndsWith('/loyaltyObject/issuer.member/addMessage', $this->requests[0]['url']);
        self::assertSame(['message' => ['header' => 'Hello', 'body' => 'World']], json_decode($this->requests[0]['body'], true));
    }

    public function testAddMessageToClass(): void
    {
        $this->createProcessor([200])->process([self::operation([
            'operationType' => 'add_message',
            'vertical' => 'event_ticket',
            'target' => 'class',
            'resourceId' => 'issuer.concert',
            'message' => ['header' => 'Doors open'],
        ])]);

        self::assertStringEndsWith('/eventTicketClass/issuer.concert/addMessage', $this->requests[0]['url']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidAddMessagePayloads')]
    public function testInvalidAddMessagePayloadIsRecordedAsFailure(array $payload): void
    {
        $result = $this->createProcessor([])->process([self::operation(['operationType' => 'add_message'] + $payload)]);

        self::assertCount(1, $result->getFailures());
        self::assertSame([], $this->requests);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidAddMessagePayloads(): iterable
    {
        $valid = ['vertical' => 'loyalty', 'target' => 'object', 'resourceId' => 'issuer.member', 'message' => ['header' => 'x']];

        yield 'missing message' => [array_diff_key($valid, ['message' => true])];
        yield 'message not an array' => [['message' => 'x'] + $valid];
        yield 'invalid target' => [['target' => 'issuer'] + $valid];
        yield 'invalid vertical' => [['vertical' => 'nope'] + $valid];
    }

    public function testUnknownOperationTypeIsRecordedAsFailure(): void
    {
        $unknown = self::operation(['operationType' => 'delete_everything', 'pair' => self::normalizedPair()]);
        $valid = self::operation(['operationType' => 'update_object', 'pair' => self::normalizedPair()]);

        // UnknownOperationTypeException is caught by the processor, not thrown.
        $result = $this->createProcessor([200])->process([$unknown, $valid]);

        self::assertSame([$valid], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertSame($unknown, $result->getFailures()[0]['operation']);
        self::assertSame((new UnknownOperationTypeException('delete_everything'))->getMessage(), $result->getFailures()[0]['error']);
        self::assertCount(1, $this->requests, 'Only the valid operation reaches the API.');
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function provideFailureClassifications(): iterable
    {
        yield '400 invalid resource' => ['update_object', 400, true];
        yield '404 unknown resource' => ['update_class', 404, true];
        yield '409 class already exists' => ['create_class', 409, true];
        yield '409 object already exists' => ['create_object', 409, true];
        yield '409 on an update stays retryable' => ['update_class', 409, false];
        yield '401 credentials may be fixed' => ['update_object', 401, false];
        yield '403 permissions may be fixed' => ['update_object', 403, false];
        yield '500 server error' => ['create_class', 500, false];
        yield '503 unavailable' => ['update_object', 503, false];
    }

    #[DataProvider('provideFailureClassifications')]
    public function testApiFailuresAreClassifiedPermanentOrRetryable(string $operationType, int $status, bool $permanent): void
    {
        $operation = self::operation(['operationType' => $operationType, 'pair' => self::normalizedPair()]);

        $result = $this->createProcessor([$status])->process([$operation]);

        self::assertCount(1, $result->getFailures());
        self::assertSame($permanent, $result->isPermanentFailure($operation));
    }

    public function testCorruptPayloadsArePermanentFailures(): void
    {
        $unknownType = self::operation(['operationType' => 'delete_everything', 'pair' => self::normalizedPair()]);
        $missingPair = self::operation(['operationType' => 'update_object']);
        $patchWithoutFields = self::operation(['operationType' => 'patch_object', 'pair' => self::normalizedPair()]);
        $badVertical = self::operation(['operationType' => 'add_message', 'vertical' => 'nope', 'target' => 'object', 'resourceId' => 'x', 'message' => []]);

        $result = $this->createProcessor([])->process([$unknownType, $missingPair, $patchWithoutFields, $badVertical]);

        self::assertCount(4, $result->getFailures());
        foreach ([$unknownType, $missingPair, $patchWithoutFields, $badVertical] as $operation) {
            self::assertTrue($result->isPermanentFailure($operation));
        }
        self::assertSame([], $this->requests);
    }
}
