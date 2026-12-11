<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Command;

use Jolicode\WalletKit\Bundle\Command\ListFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Entity\PendingOperationStatusEnum;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ListFailedPendingOperationsCommandTest extends TestCase
{
    public function testListsFailedOperationsWithTheirError(): void
    {
        $repository = new FailedOperationsRepositorySpy();
        $operation = new PendingOperation(WalletPlatformEnum::GOOGLE, 'group-1', ['operationType' => 'patch_object']);
        $operation->id = 42;
        $operation->status = PendingOperationStatusEnum::FAILED;
        $operation->attempts = 1;
        $operation->lastError = 'Google Wallet API rejected the "patch_object" operation (HTTP 404). ' . str_repeat('x', 200);
        $repository->failed = [$operation];
        $repository->failedCount = 3;

        $tester = new CommandTester(new ListFailedPendingOperationsCommand($repository));

        self::assertSame(Command::SUCCESS, $tester->execute(['--platform' => 'google', '--batch-group' => 'group-1', '--limit' => '10']));

        $display = $tester->getDisplay();
        self::assertStringContainsString('42', $display);
        self::assertStringContainsString('patch_object', $display);
        self::assertStringContainsString('(HTTP 404)', $display);
        self::assertStringContainsString('…', $display, 'long errors are truncated');
        self::assertStringContainsString('Showing 1 of 3 failed operation(s).', $display);
        self::assertSame(['findFailed', WalletPlatformEnum::GOOGLE, 'group-1', 10, 0], $repository->calls[1]);
    }

    public function testNothingFailed(): void
    {
        $tester = new CommandTester(new ListFailedPendingOperationsCommand(new FailedOperationsRepositorySpy()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('No failed operation.', $tester->getDisplay());
    }

    public function testRejectsUnknownPlatform(): void
    {
        $tester = new CommandTester(new ListFailedPendingOperationsCommand(new FailedOperationsRepositorySpy()));

        self::assertSame(Command::INVALID, $tester->execute(['--platform' => 'nokia']));
    }
}
