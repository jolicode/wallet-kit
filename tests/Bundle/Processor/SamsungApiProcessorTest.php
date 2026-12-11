<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Processor;

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Processor\SamsungApiProcessor;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\Api\UnknownOperationTypeException;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SamsungApiProcessorTest extends TestCase
{
    private string $privateKeyPath;
    private string $samsungPublicKeyPath;

    /** @var list<array{method: string, url: string, body: mixed}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $privatePem = TestKeys::rsaPrivateKeyPem();
        $this->privateKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_key_') ?: '';
        file_put_contents($this->privateKeyPath, $privatePem);

        // The same key pair stands in for Samsung's certificate: only encryption is exercised here.
        $this->samsungPublicKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_pub_') ?: '';
        file_put_contents($this->samsungPublicKeyPath, TestKeys::rsaPublicKeyPem());

        $this->requests = [];
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->samsungPublicKeyPath);
    }

    /**
     * @param int|list<int> $statusCodes          one status for every call, or one per call (200 once exhausted)
     * @param list<string>  $allowedCallbackHosts
     */
    private function createProcessor(int|array $statusCodes = 200, string $responseBody = '{}', array $allowedCallbackHosts = SamsungServerEndpoint::DEFAULT_ALLOWED_HOSTS): SamsungApiProcessor
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$statusCodes, $responseBody): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'] ?? 'null', true)];
            $statusCode = \is_array($statusCodes) ? (array_shift($statusCodes) ?? 200) : $statusCodes;

            return new MockResponse($responseBody, ['http_code' => $statusCode, 'response_headers' => 429 === $statusCode ? ['Retry-After' => '45'] : []]);
        });

        $credentials = new SamsungCredentials('partner-123', $this->privateKeyPath, 'cert-0001', $this->samsungPublicKeyPath, SamsungRegionEnum::EU);
        $serializer = WalletSerializerFactory::create();
        $client = new SamsungWalletClient($httpClient, $serializer, new SamsungRequestAuthenticator($credentials), $credentials);

        return new SamsungApiProcessor($client, $serializer, allowedCallbackHosts: $allowedCallbackHosts);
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
        $result = $this->createProcessor()->process([self::operation([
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
        $result = $this->createProcessor()->process([self::operation(['operationType' => 'add_card_for_user', 'cardId' => 'card-1'])]);

        self::assertCount(1, $result->getFailures());
        self::assertSame([], $this->requests);
    }

    public function testAddCardForUserRejectsNonArrayCardData(): void
    {
        $result = $this->createProcessor()->process([self::operation(['operationType' => 'add_card_for_user', 'cardId' => 'card-1', 'cardData' => 'nope'])]);

        self::assertCount(1, $result->getFailures());
    }

    public function testPushOperationSendsUpdateNotification(): void
    {
        $operation = self::operation([
            'operationType' => 'push',
            'cardId' => 'card-1',
            'cardType' => 'coupon',
            'refId' => 'ref-1',
            'state' => 'UPDATED',
            'fields' => ['balance'],
            'cc2' => 'fr',
        ]);

        $result = $this->createProcessor()->process([$operation]);

        self::assertSame([$operation], $result->getSuccesses());
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/fr/wltex/cards/card-1/updates', $this->requests[0]['url']);
        self::assertSame(['card' => ['type' => 'coupon', 'data' => [['refId' => 'ref-1', 'state' => 'UPDATED', 'fields' => 'balance']]]], $this->requests[0]['body']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectedPushStates(): iterable
    {
        yield 'MIGRATED (needs atwLink and oldRefId)' => ['MIGRATED'];
        yield 'CANCELED (Cancel Notification only)' => ['CANCELED'];
        yield 'unknown' => ['GONE'];
    }

    #[DataProvider('provideRejectedPushStates')]
    public function testPushWithRejectedStateIsAPermanentFailure(string $state): void
    {
        $operation = self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => $state, 'cc2' => 'fr']);

        $result = $this->createProcessor()->process([$operation]);

        self::assertStringContainsString(\sprintf('state "%s"', $state), $result->getFailures()[0]['error']);
        self::assertTrue($result->isPermanentFailure($operation));
        self::assertSame([], $this->requests);
    }

    public function testCallbackOutsideTheAllowlistIsAPermanentFailure(): void
    {
        $push = self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'callback' => 'https://attacker.example']);
        $notification = self::operation(['operationType' => 'send_notification', 'cardId' => 'card-1', 'templateId' => 'tpl-1', 'refIds' => ['ref-1'], 'callback' => 'https://evilwalletsvc.samsung.com']);

        $result = $this->createProcessor()->process([$push, $notification]);

        self::assertSame([], $result->getSuccesses());
        self::assertStringContainsString('host "attacker.example" is not allowed', $result->getFailures()[0]['error']);
        self::assertTrue($result->isPermanentFailure($push));
        self::assertTrue($result->isPermanentFailure($notification));
        self::assertSame([], $this->requests, 'No signed call reaches the attacker host.');
    }

    public function testConfiguredCallbackHostsAreUsed(): void
    {
        $operation = self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'callback' => 'https://wallet.example.com/samsung']);

        $result = $this->createProcessor(allowedCallbackHosts: ['wallet.example.com'])->process([$operation]);

        self::assertSame([$operation], $result->getSuccesses());
        self::assertSame('https://wallet.example.com/samsung/wltex/cards/card-1/updates', $this->requests[0]['url']);
    }

    public function testUpdateCardForUser(): void
    {
        $operation = self::operation([
            'operationType' => 'update_card_for_user',
            'cardId' => 'card-1',
            'cardData' => ['card' => ['type' => 'loyalty', 'data' => [['refId' => 'ref-1']]]],
        ]);

        $result = $this->createProcessor()->process([$operation]);

        self::assertSame([$operation], $result->getSuccesses());
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertStringEndsWith('/atw/v1/cards/card-1/updates', $this->requests[0]['url']);
        self::assertSame(['cdata'], array_keys($this->requests[0]['body']));
    }

    public function testUpdateCardForUserRejectsNonArrayCardData(): void
    {
        $operation = self::operation(['operationType' => 'update_card_for_user', 'cardId' => 'card-1', 'cardData' => 'nope']);

        $result = $this->createProcessor()->process([$operation]);

        self::assertTrue($result->isPermanentFailure($operation));
        self::assertSame([], $this->requests);
    }

    public function testPushOperationWithLegacyPayloadFails(): void
    {
        $result = $this->createProcessor()->process([self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'eventId' => 'e', 'type' => 'coupon'])]);

        self::assertSame([], $result->getSuccesses());
        self::assertStringContainsString('cardType', $result->getFailures()[0]['error']);
        self::assertSame([], $this->requests);
    }

    public function testCreateAndUpdateOperationsSendCardTemplates(): void
    {
        $template = ['cardTemplate' => ['title' => 'T', 'countryCode' => 'FR', 'cardType' => 'coupon', 'subType' => 'others']];
        $create = self::operation(['operationType' => 'create', 'cardTemplate' => $template]);
        $update = self::operation(['operationType' => 'update', 'cardId' => 'card-1', 'cardTemplate' => $template]);

        $result = $this->createProcessor()->process([$create, $update]);

        self::assertSame([$create, $update], $result->getSuccesses());
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/partner/v1/card/template', $this->requests[0]['url']);
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/partner/v1/card/template/card-1', $this->requests[1]['url']);
        self::assertArrayHasKey('ctemplate', $this->requests[0]['body']);
    }

    public function testRejectedCallIsRecordedAsFailure(): void
    {
        $result = $this->createProcessor(404)->process([self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'cc2' => 'fr'])]);

        self::assertSame([], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('HTTP 404', $result->getFailures()[0]['error']);
    }

    public function testNonZeroResultCodeOnHttp200IsRecordedAsFailure(): void
    {
        $result = $this->createProcessor(200, '{"resultCode":"4001","resultMessage":"INVALID"}')->process([self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'cc2' => 'fr'])]);

        self::assertSame([], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertStringContainsString('HTTP 200, resultCode 4001', $result->getFailures()[0]['error']);
    }

    public function testUnknownOperationTypeIsRecordedAsFailure(): void
    {
        $unknown = self::operation(['operationType' => 'delete_everything', 'cardId' => 'card-1']);
        $valid = self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'cc2' => 'fr']);

        // UnknownOperationTypeException is caught by the processor, not thrown.
        $result = $this->createProcessor()->process([$unknown, $valid]);

        self::assertSame([$valid], $result->getSuccesses());
        self::assertCount(1, $result->getFailures());
        self::assertSame($unknown, $result->getFailures()[0]['operation']);
        self::assertSame((new UnknownOperationTypeException('delete_everything'))->getMessage(), $result->getFailures()[0]['error']);
        self::assertCount(1, $this->requests, 'Only the valid operation reaches the API.');
    }

    public function testRateLimitMidBatchKeepsEarlierOutcomesAndRequeuesTheRest(): void
    {
        $operations = [];
        foreach (['card-1', 'card-2', 'card-3'] as $cardId) {
            $operations[] = self::operation(['operationType' => 'add_card_for_user', 'cardId' => $cardId, 'cardData' => ['type' => 'loyalty']]);
        }

        $result = $this->createProcessor([200, 429])->process($operations);

        // The first card was added: it must not be replayed (it would be added twice).
        self::assertSame([$operations[0]], $result->getSuccesses());
        self::assertSame([], $result->getFailures());
        self::assertSame([$operations[1], $operations[2]], $result->getRateLimited());
        self::assertSame(45, $result->getRetryAfterSeconds());
        self::assertCount(2, $this->requests);
    }

    public function testCancelOperationSendsCancelNotification(): void
    {
        $operation = self::operation([
            'operationType' => 'cancel',
            'cardId' => 'card-1',
            'cardType' => 'ticket',
            'entries' => [['eventId' => 'event-1']],
            'cc2' => 'fr',
        ]);

        $result = $this->createProcessor()->process([$operation]);

        self::assertSame([$operation], $result->getSuccesses());
        self::assertSame('https://tsapi-card.walletsvc.samsung.com/fr/wltex/cards/card-1/cancels', $this->requests[0]['url']);
        self::assertSame(['card' => ['type' => 'ticket', 'data' => [['eventId' => 'event-1', 'state' => 'CANCELED']]]], $this->requests[0]['body']);
    }

    public function testSendNotificationOperation(): void
    {
        $operation = self::operation([
            'operationType' => 'send_notification',
            'cardId' => 'card-1',
            'templateId' => 'tpl-1',
            'refIds' => ['ref-1', 'ref-2'],
            'variables' => ['name' => 'Ada'],
            'callback' => 'https://us-tsapi.walletsvc.samsung.com',
        ]);

        $result = $this->createProcessor()->process([$operation]);

        self::assertSame([$operation], $result->getSuccesses());
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://us-tsapi.walletsvc.samsung.com/wltex/cards/card-1/notifications/tpl-1/send', $this->requests[0]['url']);
        self::assertArrayHasKey('ndata', $this->requests[0]['body']);
    }

    public function testCancelWithoutServerEndpointIsAPermanentFailure(): void
    {
        $operation = self::operation(['operationType' => 'cancel', 'cardId' => 'card-1', 'cardType' => 'ticket', 'entries' => [['eventId' => 'e']]]);

        $result = $this->createProcessor()->process([$operation]);

        self::assertSame('Missing "cc2" or "callback" in Samsung "cancel" operation payload.', $result->getFailures()[0]['error']);
        self::assertTrue($result->isPermanentFailure($operation));
        self::assertSame([], $this->requests);
    }

    public function testSendNotificationRequiresRefIds(): void
    {
        $operation = self::operation(['operationType' => 'send_notification', 'cardId' => 'card-1', 'templateId' => 'tpl-1', 'refIds' => [], 'cc2' => 'fr']);

        $result = $this->createProcessor()->process([$operation]);

        self::assertCount(1, $result->getFailures());
        self::assertSame([], $this->requests);
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideFailureClassifications(): iterable
    {
        yield '400' => [400, true];
        yield '404' => [404, true];
        yield '401' => [401, false];
        yield '500' => [500, false];
    }

    #[DataProvider('provideFailureClassifications')]
    public function testApiFailuresAreClassifiedPermanentOrRetryable(int $status, bool $permanent): void
    {
        $operation = self::operation(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'cc2' => 'fr']);

        $result = $this->createProcessor($status)->process([$operation]);

        self::assertCount(1, $result->getFailures());
        self::assertSame($permanent, $result->isPermanentFailure($operation));
    }
}
