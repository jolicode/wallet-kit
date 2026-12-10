<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\ApplePushProcessor;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApplePushProcessorTest extends TestCase
{
    private string $p8KeyPath;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privatePem);
        $this->p8KeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_apns_p8_') ?: '';
        file_put_contents($this->p8KeyPath, $privatePem);
    }

    protected function tearDown(): void
    {
        @unlink($this->p8KeyPath);
    }

    /**
     * @param array<string, MockResponse> $responsesByToken
     */
    public static function notifier(string $p8KeyPath, array $responsesByToken): ApplePushNotifier
    {
        $httpClient = new MockHttpClient(static function ($method, $url) use ($responsesByToken) {
            $token = substr($url, (int) strrpos($url, '/') + 1);

            return $responsesByToken[$token];
        });

        $credentials = new AppleCredentials('/dummy/cert.p12', 'dummy', apnsKeyPath: $p8KeyPath, apnsKeyId: 'KEYID123', apnsTeamId: 'TEAMID456');

        return new ApplePushNotifier($httpClient, new AppleApnsJwtProvider($credentials));
    }

    public static function operation(string $pushToken): PendingOperation
    {
        return new PendingOperation(WalletPlatformEnum::APPLE, 'batch', ['pushToken' => $pushToken, 'passTypeId' => 'pass.com.example']);
    }

    public function testRateLimitedTokenDoesNotSinkTheBatch(): void
    {
        $notifier = self::notifier($this->p8KeyPath, [
            'token-1' => new MockResponse('', ['http_code' => 200]),
            'token-2' => new MockResponse('{"reason":"TooManyRequests"}', ['http_code' => 429]),
            'token-3' => new MockResponse('', ['http_code' => 200]),
        ]);
        $processor = new ApplePushProcessor($notifier, $this->createStub(PassRegistrationRepositoryInterface::class));

        [$op1, $op2, $op3] = [self::operation('token-1'), self::operation('token-2'), self::operation('token-3')];
        $result = $processor->process([$op1, $op2, $op3]);

        self::assertSame([$op1, $op3], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([$op2], $result->getRateLimited());
    }
}
