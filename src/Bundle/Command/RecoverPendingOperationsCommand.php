<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Command;

use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Recovers the pending-operation queue after a worker crash or a lost message:
 * operations stuck in "processing" go back to "pending", then one processing
 * message is dispatched per batch group that still has pending operations.
 *
 * Meant to run periodically (cron, Symfony Scheduler). Re-dispatching a group
 * that is already being processed is harmless: rows are claimed atomically.
 */
#[AsCommand(name: self::NAME, description: 'Re-queues stale wallet-kit pending operations and re-dispatches the pending batch groups.')]
final class RecoverPendingOperationsCommand extends Command
{
    public const NAME = 'wallet-kit:pending-operations:recover';

    public function __construct(
        private readonly PendingOperationRepositoryInterface $repository,
        private readonly MessageBusInterface $messageBus,
    ) {
        parent::__construct(self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Minutes after which an operation still "processing" is considered stale', '10')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List the pending batch groups without changing or dispatching anything')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $olderThan = (string) $input->getOption('older-than');

        if (!ctype_digit($olderThan) || 0 === (int) $olderThan) {
            $io->error('The --older-than option must be a positive number of minutes.');

            return Command::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');

        if ($dryRun) {
            $io->note('Dry run: stale "processing" operations are not reset, nothing is dispatched.');
        } else {
            $reset = $this->repository->resetStaleProcessing(new \DateTimeImmutable(\sprintf('-%d minutes', (int) $olderThan)));
            $io->writeln(\sprintf('Reset %d stale "processing" operation(s) to "pending".', $reset));
        }

        $groups = $this->repository->findPendingBatchGroups();

        foreach ($groups as ['platform' => $platform, 'batchGroupId' => $batchGroupId]) {
            if (!$dryRun) {
                $this->messageBus->dispatch(new ProcessPendingOperationsMessage($platform, $batchGroupId));
            }

            $io->writeln(\sprintf('%s %s batch group %s.', $dryRun ? 'Would dispatch' : 'Dispatched', $platform->value, $batchGroupId), $dryRun ? OutputInterface::VERBOSITY_NORMAL : OutputInterface::VERBOSITY_VERBOSE);
        }

        $io->success(\sprintf('%d pending batch group(s) %s.', \count($groups), $dryRun ? 'found' : 're-dispatched'));

        return Command::SUCCESS;
    }
}
