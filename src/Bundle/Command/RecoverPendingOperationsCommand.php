<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Command;

use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsHandler;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Psr\Container\ContainerInterface;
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
 * Meant to run periodically (cron, Symfony Scheduler). Groups a processing loop
 * is still driving (unexpired loop lease) are not re-dispatched, so running it
 * often never starts a second loop for a group.
 * Groups of a platform with no processor (no longer configured) are skipped and
 * reported: they are left untouched until the platform is configured again or
 * the operations are purged.
 */
#[AsCommand(name: self::NAME, description: 'Re-queues stale wallet-kit pending operations and re-dispatches the pending batch groups.')]
final class RecoverPendingOperationsCommand extends Command
{
    public const NAME = 'wallet-kit:pending-operations:recover';

    /**
     * @param ContainerInterface|null $processors processors keyed by platform value; null dispatches every group
     */
    public function __construct(
        private readonly PendingOperationRepositoryInterface $repository,
        private readonly MessageBusInterface $messageBus,
        private readonly ?ContainerInterface $processors = null,
    ) {
        parent::__construct(self::NAME);
    }

    protected function configure(): void
    {
        $this
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Minutes after which an operation still "processing" is considered stale', '10')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List the pending batch groups without changing or dispatching anything')
            ->addOption('fail-unconfigured', null, InputOption::VALUE_NONE, 'Mark the operations of platforms with no processor as "failed" (then list, retry or purge them) instead of skipping them')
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

        $failUnconfigured = (bool) $input->getOption('fail-unconfigured');
        $groups = [];
        /** @var array<string, list<string>> $unconfigured platform => batch group ids */
        $unconfigured = [];

        foreach ($this->repository->findPendingBatchGroups(onlyWithoutActiveLoop: true) as $group) {
            if (null !== $this->processors && !$this->processors->has($group['platform']->value)) {
                $unconfigured[$group['platform']->value][] = $group['batchGroupId'];

                continue;
            }

            $groups[] = $group;
        }

        foreach ($unconfigured as $platform => $batchGroupIds) {
            if ($failUnconfigured && !$dryRun) {
                $failed = 0;
                foreach ($batchGroupIds as $batchGroupId) {
                    $failed += $this->repository->failPendingBatchGroup($batchGroupId, ProcessPendingOperationsHandler::missingProcessorError($platform));
                }

                $io->warning(\sprintf('Marked %d operation(s) of platform "%s" as failed: no processor is registered for it. See "%s --platform=%s".', $failed, $platform, ListFailedPendingOperationsCommand::NAME, $platform));

                continue;
            }

            $io->warning(\sprintf('Skipped %d batch group(s) of platform "%s": no processor is registered for it. Configure wallet_kit.%s, or run with --fail-unconfigured to mark them failed, then "%s --platform=%s".', \count($batchGroupIds), $platform, $platform, ListFailedPendingOperationsCommand::NAME, $platform));
        }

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
