<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Push;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Push\ThrottledPushDispatcher;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PushTokenLookupRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\RegistrationResult;
use Jolicode\WalletKit\Tests\Bundle\InMemoryPendingOperationRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ThrottledPushDispatcherTest extends TestCase
{
    private InMemoryPendingOperationRepository $pendingOperations;

    /** @var list<object> */
    private array $messages = [];

    private MessageBusInterface $bus;

    protected function setUp(): void
    {
        $this->pendingOperations = new InMemoryPendingOperationRepository();
        $this->messages = [];
        $this->bus = new class(function (object $message): void {
            $this->messages[] = $message;
        }) implements MessageBusInterface {
            /** @param \Closure(object): void $record */
            public function __construct(private readonly \Closure $record)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                ($this->record)($message);

                return new Envelope($message, $stamps);
            }
        };
    }

    public function testSingleSerialKeepsTheSerialNumberInThePayload(): void
    {
        $repository = new BulkRegistrationRepository(['pass.com.example' => ['S1' => ['t1', 't2']]]);

        $count = (new ThrottledPushDispatcher($this->bus, $this->pendingOperations, $repository))
            ->dispatchUpdateNotifications('pass.com.example', 'S1');

        self::assertSame(2, $count);
        self::assertSame(
            [
                ['pushToken' => 't1', 'passTypeId' => 'pass.com.example', 'serialNumber' => 'S1'],
                ['pushToken' => 't2', 'passTypeId' => 'pass.com.example', 'serialNumber' => 'S1'],
            ],
            array_map(static fn (PendingOperation $o): array => $o->payload, $this->pendingOperations->enqueued),
        );
        self::assertCount(1, $this->messages);
    }

    public function testSeveralSerialsPushEachDeviceOnce(): void
    {
        $repository = new BulkRegistrationRepository(['pass.com.example' => [
            'S1' => ['t1', 't2'],
            'S2' => ['t2', 't3'],
            'S3' => [],
        ]]);

        $count = (new ThrottledPushDispatcher($this->bus, $this->pendingOperations, $repository))
            ->dispatchUpdateNotificationsForSerialNumbers('pass.com.example', ['S1', 'S2', 'S3', 'S1']);

        self::assertSame(3, $count);
        self::assertSame(['t1', 't2', 't3'], $this->enqueuedTokens());
        self::assertSame(1, $repository->bulkLookups, 'one bulk query, not one per serial');

        foreach ($this->pendingOperations->enqueued as $operation) {
            self::assertArrayNotHasKey('serialNumber', $operation->payload, 'the push covers several passes');
        }

        self::assertCount(1, $this->messages);
        self::assertInstanceOf(ProcessPendingOperationsMessage::class, $this->messages[0]);
        self::assertSame($this->pendingOperations->enqueued[0]->batchGroupId, $this->messages[0]->batchGroupId);
    }

    public function testSeveralSerialsFallBackToPerSerialLookups(): void
    {
        $repository = new BasicRegistrationRepository(['pass.com.example' => [
            'S1' => ['t1', 't2'],
            'S2' => ['t2', 't3'],
        ]]);

        $count = (new ThrottledPushDispatcher($this->bus, $this->pendingOperations, $repository))
            ->dispatchUpdateNotificationsForSerialNumbers('pass.com.example', ['S1', 'S2']);

        self::assertSame(3, $count);
        self::assertSame(['t1', 't2', 't3'], $this->enqueuedTokens());
    }

    public function testNoDeviceNoMessage(): void
    {
        $repository = new BulkRegistrationRepository(['pass.com.example' => ['S1' => []]]);
        $dispatcher = new ThrottledPushDispatcher($this->bus, $this->pendingOperations, $repository);

        self::assertSame(0, $dispatcher->dispatchUpdateNotificationsForSerialNumbers('pass.com.example', ['S1', 'S2']));
        self::assertSame(0, $dispatcher->dispatchUpdateNotificationsForSerialNumbers('pass.com.example', []));
        self::assertSame(0, $dispatcher->dispatchUpdateNotificationsForPassType('pass.com.unknown'));
        self::assertSame([], $this->pendingOperations->enqueued);
        self::assertSame([], $this->messages);
    }

    public function testPassTypeIsEnqueuedInChunksOfOneThrottledBatchGroup(): void
    {
        $tokens = array_map(static fn (int $i): string => \sprintf('t%03d', $i), range(1, 7));
        $repository = new BulkRegistrationRepository([
            'pass.com.example' => ['S1' => \array_slice($tokens, 0, 5), 'S2' => \array_slice($tokens, 3)],
            'pass.com.other' => ['S9' => ['other-token']],
        ]);

        $pendingOperations = $this->pendingOperations;

        $count = (new ThrottledPushDispatcher($this->bus, $pendingOperations, $repository, enqueueChunkSize: 3))
            ->dispatchUpdateNotificationsForPassType('pass.com.example');

        self::assertSame(7, $count);
        self::assertSame([3, 3, 1], $pendingOperations->enqueueCallSizes, 'tokens are read and enqueued chunk by chunk');
        self::assertSame([3], $repository->passTypeBatchSizes);
        self::assertSame($tokens, array_map(static fn (PendingOperation $o): string => $o->payload['pushToken'], $pendingOperations->enqueued));
        self::assertCount(1, array_unique(array_map(static fn (PendingOperation $o): string => $o->batchGroupId, $pendingOperations->enqueued)), 'one batch group: the handler throttles the whole dispatch');
        self::assertCount(1, $this->messages);

        foreach ($pendingOperations->enqueued as $operation) {
            self::assertSame('pass.com.example', $operation->payload['passTypeId']);
            self::assertArrayNotHasKey('serialNumber', $operation->payload);
        }
    }

    public function testPassTypeRequiresTheBulkLookupRepository(): void
    {
        $dispatcher = new ThrottledPushDispatcher($this->bus, $this->pendingOperations, new BasicRegistrationRepository([]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(PushTokenLookupRepositoryInterface::class);

        $dispatcher->dispatchUpdateNotificationsForPassType('pass.com.example');
    }

    public function testDispatchForTokensDeduplicatesAndChunks(): void
    {
        $count = (new ThrottledPushDispatcher($this->bus, $this->pendingOperations, new BasicRegistrationRepository([]), enqueueChunkSize: 2))
            ->dispatchForTokens(['a', 'b', 'a', 'c'], 'pass.com.example');

        self::assertSame(3, $count);
        self::assertSame(['a', 'b', 'c'], $this->enqueuedTokens());
        self::assertCount(1, $this->messages);
    }

    public function testPushOptionsAreStoredInEveryOperationPayload(): void
    {
        $repository = new BulkRegistrationRepository(['pass.com.example' => ['S1' => ['t1'], 'S2' => ['t2']]]);
        $dispatcher = new ThrottledPushDispatcher($this->bus, $this->pendingOperations, $repository);
        $options = new ApnsPushOptions(new \DateTimeImmutable('@1765400000'), 'balance');

        $dispatcher->dispatchUpdateNotifications('pass.com.example', 'S1', $options);
        $dispatcher->dispatchUpdateNotificationsForSerialNumbers('pass.com.example', ['S1', 'S2'], ApnsPushOptions::deliverOnce());
        $dispatcher->dispatchUpdateNotificationsForPassType('pass.com.example', $options);
        $dispatcher->dispatchForTokens(['t3'], 'pass.com.example', null, $options);
        $dispatcher->dispatchForTokens(['t4'], 'pass.com.example');

        self::assertSame(
            [
                ['expiration' => 1765400000, 'collapseId' => 'balance'],
                ['expiration' => 0],
                ['expiration' => 0],
                ['expiration' => 1765400000, 'collapseId' => 'balance'],
                ['expiration' => 1765400000, 'collapseId' => 'balance'],
                ['expiration' => 1765400000, 'collapseId' => 'balance'],
                null,
            ],
            array_map(static fn (PendingOperation $o): ?array => $o->payload['apnsOptions'] ?? null, $this->pendingOperations->enqueued),
        );
        self::assertArrayNotHasKey('apnsOptions', $this->pendingOperations->enqueued[6]->payload, 'no options, no key');
    }

    public function testChunkSizeMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ThrottledPushDispatcher($this->bus, $this->pendingOperations, new BasicRegistrationRepository([]), enqueueChunkSize: 0);
    }

    /**
     * @return list<string>
     */
    private function enqueuedTokens(): array
    {
        return array_map(static fn (PendingOperation $o): string => $o->payload['pushToken'], $this->pendingOperations->enqueued);
    }
}

/**
 * Registrations as passTypeId => serialNumber => push tokens.
 */
class BasicRegistrationRepository implements PassRegistrationRepositoryInterface
{
    /**
     * @param array<string, array<string, list<string>>> $registrations
     */
    public function __construct(protected array $registrations)
    {
    }

    public function register(string $deviceId, string $passTypeId, string $serialNumber, string $pushToken): RegistrationResult
    {
        return RegistrationResult::created();
    }

    public function unregister(string $deviceId, string $passTypeId, string $serialNumber): bool
    {
        return false;
    }

    public function findPushTokens(string $passTypeId, string $serialNumber): array
    {
        return $this->registrations[$passTypeId][$serialNumber] ?? [];
    }

    public function findSerialNumbers(string $deviceId, string $passTypeId): array
    {
        return [];
    }

    public function unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int
    {
        return 0;
    }
}

final class BulkRegistrationRepository extends BasicRegistrationRepository implements PushTokenLookupRepositoryInterface
{
    public int $bulkLookups = 0;

    /** @var list<int> */
    public array $passTypeBatchSizes = [];

    public function findPushTokensForSerialNumbers(string $passTypeId, array $serialNumbers): array
    {
        ++$this->bulkLookups;

        $tokens = [];
        foreach ($serialNumbers as $serialNumber) {
            foreach ($this->findPushTokens($passTypeId, $serialNumber) as $token) {
                $tokens[$token] = true;
            }
        }

        return array_keys($tokens);
    }

    public function iteratePushTokensForPassType(string $passTypeId, int $batchSize = 1000): iterable
    {
        $this->passTypeBatchSizes[] = $batchSize;

        $tokens = [];
        foreach ($this->registrations[$passTypeId] ?? [] as $serialTokens) {
            foreach ($serialTokens as $token) {
                $tokens[$token] = true;
            }
        }

        $tokens = array_keys($tokens);
        sort($tokens);

        yield from array_chunk($tokens, $batchSize);
    }
}
