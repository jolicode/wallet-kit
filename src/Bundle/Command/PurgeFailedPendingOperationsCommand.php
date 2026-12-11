<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Command;

use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes "failed" operations for good.
 */
#[AsCommand(name: self::NAME, description: 'Deletes failed wallet-kit pending operations.')]
final class PurgeFailedPendingOperationsCommand extends Command
{
    public const NAME = 'wallet-kit:pending-operations:purge';

    public function __construct(
        private readonly PendingOperationRepositoryInterface $repository,
    ) {
        parent::__construct(self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->addOption('platform', null, InputOption::VALUE_REQUIRED, 'Only this platform (apple, google, samsung)')
            ->addOption('batch-group', null, InputOption::VALUE_REQUIRED, 'Only this batch group')
            ->addOption('id', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only these operation ids')
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Only operations created more than this many days ago')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count the matching operations without deleting them')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Delete without asking for confirmation')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $platform = PendingOperationCommandInput::platform($input->getOption('platform'));
            $batchGroupId = PendingOperationCommandInput::batchGroup($input->getOption('batch-group'));
            $ids = PendingOperationCommandInput::ids($input->getOption('id'));
            $olderThanOption = $input->getOption('older-than');
            $olderThan = null === $olderThanOption
                ? null
                : new \DateTimeImmutable(\sprintf('-%d days', PendingOperationCommandInput::positiveInt($olderThanOption, 'older-than')));
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $count = $this->repository->countFailed($platform, $batchGroupId, $olderThan, $ids);

        if (0 === $count) {
            $io->success('No failed operation matches.');

            return Command::SUCCESS;
        }

        if ((bool) $input->getOption('dry-run')) {
            $io->note(\sprintf('Dry run: %d failed operation(s) would be deleted.', $count));

            return Command::SUCCESS;
        }

        if (!(bool) $input->getOption('force')
            && $input->isInteractive()
            && !$io->confirm(\sprintf('Delete %d failed operation(s) for good?', $count), false)
        ) {
            $io->note('Nothing deleted.');

            return Command::SUCCESS;
        }

        $deleted = $this->repository->purgeFailed($platform, $batchGroupId, $olderThan, $ids);

        $io->success(\sprintf('%d failed operation(s) deleted.', $deleted));

        return Command::SUCCESS;
    }
}
