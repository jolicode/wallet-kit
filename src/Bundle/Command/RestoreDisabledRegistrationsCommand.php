<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Command;

use Jolicode\WalletKit\Bundle\Repository\DisabledRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Enables again the Apple registrations disabled after APNs rejected their push token
 * (BadDeviceToken, DeviceTokenNotForTopic), e.g. once a misconfigured pass type is fixed.
 */
#[AsCommand(name: self::NAME, description: 'Restores the Apple registrations disabled after APNs rejected their push token.')]
final class RestoreDisabledRegistrationsCommand extends Command
{
    public const NAME = 'wallet-kit:registrations:restore';

    public function __construct(
        private readonly PassRegistrationRepositoryInterface $repository,
    ) {
        parent::__construct(self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->addOption('pass-type', null, InputOption::VALUE_REQUIRED, 'Only this pass type identifier')
            ->addOption('reason', null, InputOption::VALUE_REQUIRED, 'Only this APNs reason (BadDeviceToken, DeviceTokenNotForTopic)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count the matching registrations without restoring them')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->repository instanceof DisabledRegistrationRepositoryInterface) {
            $io->error(\sprintf('The registration repository (%s) does not implement %s: it never disables registrations.', $this->repository::class, DisabledRegistrationRepositoryInterface::class));

            return Command::FAILURE;
        }

        $passTypeId = self::stringOption($input, 'pass-type');
        $reason = self::stringOption($input, 'reason');

        if (true === $input->getOption('dry-run')) {
            $io->success(\sprintf('%d disabled registration(s) would be restored.', $this->repository->countDisabled($passTypeId, $reason)));

            return Command::SUCCESS;
        }

        $io->success(\sprintf('%d registration(s) restored.', $this->repository->restoreDisabled($passTypeId, $reason)));

        return Command::SUCCESS;
    }

    private static function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
