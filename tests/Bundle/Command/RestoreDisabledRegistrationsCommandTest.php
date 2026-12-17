<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Command;

use Jolicode\WalletKit\Bundle\Command\RestoreDisabledRegistrationsCommand;
use Jolicode\WalletKit\Bundle\Repository\DisabledRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class RestoreDisabledRegistrationsCommandTest extends TestCase
{
    public function testRestoresTheMatchingRegistrations(): void
    {
        /** @var PassRegistrationRepositoryInterface&DisabledRegistrationRepositoryInterface&MockObject $repository */
        $repository = $this->createMockForIntersectionOfInterfaces([PassRegistrationRepositoryInterface::class, DisabledRegistrationRepositoryInterface::class]);
        $repository->expects(self::once())->method('restoreDisabled')->with('pass.com.example', 'DeviceTokenNotForTopic')->willReturn(3);
        $tester = new CommandTester(new RestoreDisabledRegistrationsCommand($repository));

        self::assertSame(Command::SUCCESS, $tester->execute(['--pass-type' => 'pass.com.example', '--reason' => 'DeviceTokenNotForTopic']));
        self::assertStringContainsString('3 registration(s) restored', $tester->getDisplay());
    }

    public function testDryRunOnlyCounts(): void
    {
        /** @var PassRegistrationRepositoryInterface&DisabledRegistrationRepositoryInterface&MockObject $repository */
        $repository = $this->createMockForIntersectionOfInterfaces([PassRegistrationRepositoryInterface::class, DisabledRegistrationRepositoryInterface::class]);
        $repository->expects(self::once())->method('countDisabled')->with(null, null)->willReturn(5);
        $repository->expects(self::never())->method('restoreDisabled');
        $tester = new CommandTester(new RestoreDisabledRegistrationsCommand($repository));

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));
        self::assertStringContainsString('5 disabled registration(s) would be restored', $tester->getDisplay());
    }

    public function testFailsWithARepositoryThatNeverDisables(): void
    {
        $tester = new CommandTester(new RestoreDisabledRegistrationsCommand($this->createStub(PassRegistrationRepositoryInterface::class)));

        self::assertSame(Command::FAILURE, $tester->execute([]));
    }
}
