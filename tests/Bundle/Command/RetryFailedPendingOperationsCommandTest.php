<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Command;

use Jolicode\WalletKit\Bundle\Command\RetryFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class RetryFailedPendingOperationsCommandTest extends TestCase
{
    /** @var list<object> */
    private array $dispatched = [];

    /**
     * @param list<string>|null $configuredPlatforms null: no processor locator
     */
    private function tester(FailedOperationsRepositorySpy $repository, ?array $configuredPlatforms = null): CommandTester
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        $processors = null === $configuredPlatforms ? null : new ServiceLocator(array_fill_keys($configuredPlatforms, static fn (): never => throw new \LogicException('Commands must not build processors.')));

        return new CommandTester(new RetryFailedPendingOperationsCommand($repository, $bus, $processors));
    }

    public function testRequeuesAndDispatchesEveryAffectedGroup(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->retryGroups[''] = [
            ['platform' => WalletPlatformEnum::GOOGLE, 'batchGroupId' => 'g1', 'count' => 2],
            ['platform' => WalletPlatformEnum::SAMSUNG, 'batchGroupId' => 's1', 'count' => 1],
        ];

        $tester = $this->tester($repository);

        self::assertSame(Command::SUCCESS, $tester->execute(['--id' => ['3', '4'], '--batch-group' => 'g1']));
        self::assertSame([['retryFailed', null, 'g1', [3, 4]]], $repository->calls);
        self::assertEquals([
            new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'g1'),
            new ProcessPendingOperationsMessage(WalletPlatformEnum::SAMSUNG, 's1'),
        ], $this->dispatched);
        self::assertStringContainsString('3 failed operation(s) re-queued in 2 batch group(s).', $tester->getDisplay());
    }

    public function testDoesNotDispatchGroupsAProcessingLoopIsDriving(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->retryGroups[''] = [
            ['platform' => WalletPlatformEnum::GOOGLE, 'batchGroupId' => 'g1', 'count' => 2],
            ['platform' => WalletPlatformEnum::SAMSUNG, 'batchGroupId' => 's1', 'count' => 1],
        ];
        $repository->activeLoops = ['g1'];

        $tester = $this->tester($repository);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertEquals([new ProcessPendingOperationsMessage(WalletPlatformEnum::SAMSUNG, 's1')], $this->dispatched);
        self::assertStringContainsString('3 failed operation(s) re-queued in 2 batch group(s).', $tester->getDisplay());
    }

    public function testOnlyRetriesPlatformsThatHaveAProcessor(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $repository->retryGroups['google'] = [['platform' => WalletPlatformEnum::GOOGLE, 'batchGroupId' => 'g1', 'count' => 1]];

        $tester = $this->tester($repository, ['google']);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame([['retryFailed', WalletPlatformEnum::GOOGLE, null, null]], $repository->calls);
        self::assertEquals([new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'g1')], $this->dispatched);
    }

    public function testRefusesAPlatformWithoutProcessor(): void
    {
        $repository = new FailedOperationsRepositorySpy();

        self::assertSame(Command::FAILURE, $this->tester($repository, ['google'])->execute(['--platform' => 'samsung']));
        self::assertSame([], $repository->calls);
    }

    public function testRejectsInvalidIds(): void
    {
        self::assertSame(Command::INVALID, $this->tester(new FailedOperationsRepositorySpy())->execute(['--id' => ['abc']]));
    }
}
