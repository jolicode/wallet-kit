<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Command;

use Jolicode\WalletKit\Bundle\Command\RecoverPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class RecoverPendingOperationsCommandTest extends TestCase
{
    /** @var list<object> */
    private array $dispatched = [];

    private RecoveryRepositorySpy $repository;

    protected function setUp(): void
    {
        $this->dispatched = [];
        $this->repository = new RecoveryRepositorySpy();
        $this->repository->groups = [
            ['platform' => WalletPlatformEnum::APPLE, 'batchGroupId' => 'group-a'],
            ['platform' => WalletPlatformEnum::SAMSUNG, 'batchGroupId' => 'group-b'],
        ];
    }

    /**
     * @param list<string>|null $configuredPlatforms null: no processor locator
     */
    private function tester(?array $configuredPlatforms = null): CommandTester
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        $processors = null === $configuredPlatforms ? null : new ServiceLocator(array_fill_keys($configuredPlatforms, static fn (): never => throw new \LogicException('Commands must not build processors.')));

        return new CommandTester(new RecoverPendingOperationsCommand($this->repository, $bus, $processors));
    }

    public function testResetsStaleOperationsAndRedispatchesEveryPendingGroup(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--older-than' => '15']));

        self::assertNotNull($this->repository->resetOlderThan);
        self::assertEqualsWithDelta((new \DateTimeImmutable('-15 minutes'))->getTimestamp(), $this->repository->resetOlderThan->getTimestamp(), 5);

        self::assertEquals([
            new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'group-a'),
            new ProcessPendingOperationsMessage(WalletPlatformEnum::SAMSUNG, 'group-b'),
        ], $this->dispatched);
        self::assertStringContainsString('Reset 3 stale', $tester->getDisplay());
    }

    public function testOnlyDispatchesGroupsNoProcessingLoopIsDriving(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute([]));

        self::assertTrue($this->repository->onlyWithoutActiveLoop);
    }

    public function testDryRunChangesNothing(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));

        self::assertNull($this->repository->resetOlderThan);
        self::assertSame([], $this->dispatched);
        self::assertStringContainsString('Would dispatch apple batch group group-a', $tester->getDisplay());
    }

    public function testSkipsGroupsOfPlatformsWithoutProcessor(): void
    {
        $tester = $this->tester(['apple', 'google']);

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        self::assertEquals([new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'group-a')], $this->dispatched);
        self::assertSame([], $this->repository->failedGroups, 'skipped, not failed: a configuration gap must not lose operations');
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertStringContainsString('Skipped 1 batch group(s) of platform "samsung"', $display);
        self::assertStringContainsString('1 pending batch group(s) re-dispatched.', $display);
    }

    public function testFailUnconfiguredFailsTheSkippedGroups(): void
    {
        $tester = $this->tester(['apple']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--fail-unconfigured' => true]));

        self::assertEquals([new ProcessPendingOperationsMessage(WalletPlatformEnum::APPLE, 'group-a')], $this->dispatched);
        self::assertSame(['group-b' => 'No processor is registered for platform "samsung": configure wallet_kit.samsung or purge these operations.'], $this->repository->failedGroups);
        self::assertStringContainsString('Marked 2 operation(s) of platform "samsung" as failed', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function testDryRunNeverFailsUnconfiguredGroups(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester(['apple'])->execute(['--fail-unconfigured' => true, '--dry-run' => true]));
        self::assertSame([], $this->repository->failedGroups);
    }

    public function testRejectsInvalidOlderThan(): void
    {
        self::assertSame(Command::INVALID, $this->tester()->execute(['--older-than' => 'soon']));
        self::assertNull($this->repository->resetOlderThan);
    }
}

/**
 * @internal
 */
final class RecoveryRepositorySpy implements PendingOperationRepositoryInterface
{
    /** @var list<array{platform: WalletPlatformEnum, batchGroupId: string}> */
    public array $groups = [];

    public ?\DateTimeImmutable $resetOlderThan = null;

    public ?bool $onlyWithoutActiveLoop = null;

    /** @var array<string, string> batch group id => error */
    public array $failedGroups = [];

    public function enqueue(array $operations): void
    {
    }

    /** @return PendingOperation[] */
    public function dequeue(string $batchGroupId, int $limit): array
    {
        return [];
    }

    public function markSuccess(array $operations): void
    {
    }

    public function markFailed(array $operations, string $error, int $maxAttempts): void
    {
    }

    public function release(array $operations): void
    {
    }

    public function resetStaleProcessing(\DateTimeImmutable $olderThan): int
    {
        $this->resetOlderThan = $olderThan;

        return 3;
    }

    public function countPending(string $batchGroupId): int
    {
        return 0;
    }

    public function findPendingBatchGroups(bool $onlyWithoutActiveLoop = false): array
    {
        $this->onlyWithoutActiveLoop = $onlyWithoutActiveLoop;

        return $this->groups;
    }

    public function acquireLoopLease(string $batchGroupId, string $token, \DateTimeImmutable $until): bool
    {
        return true;
    }

    public function releaseLoopLease(string $batchGroupId, string $token): void
    {
    }

    public function failPendingBatchGroup(string $batchGroupId, string $error): int
    {
        $this->failedGroups[$batchGroupId] = $error;

        return 2;
    }

    public function findFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, int $limit = 50, int $offset = 0): array
    {
        return [];
    }

    public function countFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        return 0;
    }

    public function retryFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?array $ids = null): array
    {
        return [];
    }

    public function purgeFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        return 0;
    }
}
