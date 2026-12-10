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

    private function tester(): CommandTester
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        return new CommandTester(new RecoverPendingOperationsCommand($this->repository, $bus));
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

    public function testDryRunChangesNothing(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));

        self::assertNull($this->repository->resetOlderThan);
        self::assertSame([], $this->dispatched);
        self::assertStringContainsString('Would dispatch apple batch group group-a', $tester->getDisplay());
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

    public function findPendingBatchGroups(): array
    {
        return $this->groups;
    }
}
