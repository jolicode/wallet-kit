<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\GoogleApiProcessor;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\UnknownOperationTypeException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class GoogleApiProcessorTest extends TestCase
{
    private string $serviceAccountPath;

    /** @var list<array{method: string, url: string, body: string}> */
    private array $requests = [];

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

        $this->requests = [];
    }

    protected function tearDown(): void
    {
        @unlink($this->serviceAccountPath);
    }

    /**
     * @param list<int> $statusCodes one per expected API call
     */
    private function createProcessor(array $statusCodes): GoogleApiProcessor
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$statusCodes): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => (string) ($options['body'] ?? '')];

            return new MockResponse('{}', ['http_code' => array_shift($statusCodes) ?? 200]);
        });

        $authHttpClient = new MockHttpClient(new MockResponse(json_encode(['access_token' => 'token', 'expires_in' => 3600], \JSON_THROW_ON_ERROR)));
        $authenticator = new GoogleOAuth2Authenticator($authHttpClient, new GoogleCredentials($this->serviceAccountPath));

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.generic', 'state' => 'ACTIVE']);

        $denormalizer = $this->createStub(DenormalizerInterface::class);
        $denormalizer->method('denormalize')->willReturn(new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.genericClass'),
            new GenericObject(id: 'issuer.genericObject', classId: 'issuer.genericClass'),
        ));

        return new GoogleApiProcessor(new GoogleWalletClient($httpClient, $normalizer, $authenticator), $denormalizer);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function operation(array $payload): PendingOperation
    {
        return new PendingOperation(WalletPlatformEnum::GOOGLE, 'batch', $payload);
    }

    #[DataProvider('providePairOperations')]
    public function testPairOperationSendsExpectedRequest(string $operationType, string $expectedMethod, string $expectedUrlSuffix): void
    {
        $result = $this->createProcessor([200])->process([self::operation(['operationType' => $operationType, 'pair' => [], 'fields' => ['state']])]);

        self::assertCount(1, $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame($expectedMethod, $this->requests[0]['method']);
        self::assertStringEndsWith($expectedUrlSuffix, $this->requests[0]['url']);
    }

    public function testPatchOperationSendsOnlyRequestedFields(): void
    {
        $this->createProcessor([200])->process([self::operation(['operationType' => 'patch_object', 'pair' => [], 'fields' => ['state']])]);

        self::assertSame(['id' => 'issuer.generic', 'state' => 'ACTIVE'], json_decode($this->requests[0]['body'], true));
    }

    public function testPatchOperationWithoutFieldsIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([200])->process([self::operation(['operationType' => 'patch_class', 'pair' => []])]);

        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('fields', $result->getFailures()[0]['error']);
        self::assertSame([], $this->requests);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function providePairOperations(): iterable
    {
        yield 'create_class' => ['create_class', 'POST', '/genericClass'];
        yield 'update_class' => ['update_class', 'PUT', '/genericClass/issuer.genericClass'];
        yield 'patch_class' => ['patch_class', 'PATCH', '/genericClass/issuer.genericClass'];
        yield 'create_object' => ['create_object', 'POST', '/genericObject'];
        yield 'update_object' => ['update_object', 'PUT', '/genericObject/issuer.genericObject'];
        yield 'patch_object' => ['patch_object', 'PATCH', '/genericObject/issuer.genericObject'];
    }

    public function testRejectedSingleOperationIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([400])->process([self::operation(['operationType' => 'update_object', 'pair' => []])]);

        self::assertSame([], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('HTTP 400', $result->getFailures()[0]['error']);
    }

    public function testRejectedCreateOrUpdateIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor([500])->process([self::operation(['operationType' => 'create_or_update', 'pair' => []])]);

        self::assertCount(1, $result->getFailures());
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
        $unknown = self::operation(['operationType' => 'delete_everything', 'pair' => []]);
        $valid = self::operation(['operationType' => 'update_object', 'pair' => []]);

        // UnknownOperationTypeException is caught by the processor, not thrown.
        $result = $this->createProcessor([200])->process([$unknown, $valid]);

        self::assertSame([$valid], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertSame($unknown, $result->getFailures()[0]['operation']);
        self::assertSame((new UnknownOperationTypeException('delete_everything'))->getMessage(), $result->getFailures()[0]['error']);
        self::assertCount(1, $this->requests, 'Only the valid operation reaches the API.');
    }
}
