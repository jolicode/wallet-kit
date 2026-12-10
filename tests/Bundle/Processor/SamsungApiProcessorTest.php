<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\SamsungApiProcessor;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class SamsungApiProcessorTest extends TestCase
{
    private string $privateKeyPath;

    /** @var list<array{method: string, url: string}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privatePem);

        $this->privateKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_key_') ?: '';
        file_put_contents($this->privateKeyPath, $privatePem);
        $this->requests = [];
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
    }

    private function createProcessor(int $statusCode): SamsungApiProcessor
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) use ($statusCode): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url];

            return new MockResponse('{}', ['http_code' => $statusCode]);
        });

        $credentials = new SamsungCredentials('partner-123', $this->privateKeyPath, 'cert-0001', region: SamsungRegionEnum::EU);
        $client = new SamsungWalletClient($httpClient, $this->createStub(NormalizerInterface::class), new SamsungRequestAuthenticator($credentials), $credentials);

        return new SamsungApiProcessor($client, $this->createStub(DenormalizerInterface::class));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function operation(array $payload): PendingOperation
    {
        return new PendingOperation(WalletPlatformEnum::SAMSUNG, 'batch', $payload);
    }

    public function testAddCardForUser(): void
    {
        $result = $this->createProcessor(200)->process([self::operation([
            'operationType' => 'add_card_for_user',
            'cardId' => 'card-1',
            'cardData' => ['type' => 'loyalty'],
            'account' => null,
        ])]);

        self::assertCount(1, $result->getSuccesses());
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertStringContainsString('/atw/v1/cards/card-1', $this->requests[0]['url']);
    }

    public function testAddCardForUserRequiresCardData(): void
    {
        $result = $this->createProcessor(200)->process([self::operation(['operationType' => 'add_card_for_user', 'cardId' => 'card-1'])]);

        self::assertCount(1, $result->getFailures());
        self::assertSame([], $this->requests);
    }

    public function testAddCardForUserRejectsNonArrayCardData(): void
    {
        $result = $this->createProcessor(200)->process([self::operation(['operationType' => 'add_card_for_user', 'cardId' => 'card-1', 'cardData' => 'nope'])]);

        self::assertCount(1, $result->getFailures());
    }

    public function testRejectedCallIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor(404)->process([self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'eventId' => 'evt', 'type' => 'UPDATED'])]);

        self::assertSame([], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('HTTP 404', $result->getFailures()[0]['error']);
    }
}
