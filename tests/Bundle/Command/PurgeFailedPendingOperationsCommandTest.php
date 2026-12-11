<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Command;

use Jolicode\WalletKit\Bundle\Command\PurgeFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeFailedPendingOperationsCommandTest extends TestCase
{
    /**
     * @return list<list<mixed>>
     */
    private function purgeCalls(FailedOperationsRepositorySpy $repository): array
    {
        return array_values(array_filter($repository->calls, static fn (array $call): bool => 'purgeFailed' === $call[0]));
    }

    public function testDeletesWithForce(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->failedCount = 4;
        $tester = new CommandTester(new PurgeFailedPendingOperationsCommand($repository));

        self::assertSame(Command::SUCCESS, $tester->execute(['--platform' => 'apple', '--older-than' => '30', '--id' => ['7'], '--force' => true]));

        [$call] = $this->purgeCalls($repository);
        self::assertSame(WalletPlatformEnum::APPLE, $call[1]);
        self::assertNull($call[2]);
        self::assertInstanceOf(\DateTimeImmutable::class, $call[3]);
        self::assertEqualsWithDelta((new \DateTimeImmutable('-30 days'))->getTimestamp(), $call[3]->getTimestamp(), 5);
        self::assertSame([7], $call[4]);
        self::assertStringContainsString('4 failed operation(s) deleted.', $tester->getDisplay());
    }

    public function testAsksForConfirmation(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->failedCount = 2;
        $tester = new CommandTester(new PurgeFailedPendingOperationsCommand($repository));

        $tester->setInputs(['no']);
        self::assertSame(Command::SUCCESS, $tester->execute([], ['interactive' => true]));
        self::assertSame([], $this->purgeCalls($repository));

        $tester->setInputs(['yes']);
        self::assertSame(Command::SUCCESS, $tester->execute([], ['interactive' => true]));
        self::assertCount(1, $this->purgeCalls($repository));
    }

    public function testNonInteractiveRunDeletesWithoutAsking(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->failedCount = 1;

        self::assertSame(Command::SUCCESS, (new CommandTester(new PurgeFailedPendingOperationsCommand($repository)))->execute([], ['interactive' => false]));
        self::assertCount(1, $this->purgeCalls($repository));
    }

    public function testDryRunOnlyCounts(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->failedCount = 5;
        $tester = new CommandTester(new PurgeFailedPendingOperationsCommand($repository));

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true, '--force' => true]));
        self::assertSame([], $this->purgeCalls($repository));
        self::assertStringContainsString('5 failed operation(s) would be deleted', $tester->getDisplay());
    }

    public function testRejectsInvalidOlderThan(): void
    {
        $tester = new CommandTester(new PurgeFailedPendingOperationsCommand(new FailedOperationsRepositorySpy()));

        self::assertSame(Command::INVALID, $tester->execute(['--older-than' => 'last week']));
    }
}
