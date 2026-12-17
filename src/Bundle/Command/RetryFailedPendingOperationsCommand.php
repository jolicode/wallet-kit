<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Command;

use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Puts "failed" operations back to "pending" (attempts reset) and dispatches one
 * processing message per batch group that got operations back, unless a
 * processing loop is still driving that group (it picks them up by itself).
 */
#[AsCommand(name: self::NAME, description: 'Re-queues failed wallet-kit pending operations.')]
final class RetryFailedPendingOperationsCommand extends Command
{
    public const NAME = 'wallet-kit:pending-operations:retry';

    /**
     * @param ContainerInterface|null $processors processors keyed by platform value; null retries every platform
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
            ->addOption('platform', null, InputOption::VALUE_REQUIRED, 'Only this platform (apple, google, samsung)')
            ->addOption('batch-group', null, InputOption::VALUE_REQUIRED, 'Only this batch group')
            ->addOption('id', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only these operation ids')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $platform = PendingOperationCommandInput::platform($input->getOption('platform'));
            $batchGroupId = PendingOperationCommandInput::batchGroup($input->getOption('batch-group'));
            $ids = PendingOperationCommandInput::ids($input->getOption('id'));
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $platforms = [$platform];

        if (null !== $this->processors) {
            // Retrying operations nothing can process would only fail them again.
            if (null !== $platform && !$this->processors->has($platform->value)) {
                $io->error(\sprintf('No processor is registered for platform "%s": configure wallet_kit.%s first.', $platform->value, $platform->value));

                return Command::FAILURE;
            }

            $configured = array_values(array_filter(WalletPlatformEnum::cases(), fn (WalletPlatformEnum $case): bool => $this->processors->has($case->value)));

            if (null === $platform && \count($configured) < \count(WalletPlatformEnum::cases())) {
                $io->note('Failed operations of platforms with no processor are left as they are.');
                $platforms = $configured;
            }
        }

        $operationCount = 0;
        $groupCount = 0;

        /** @var list<array{platform: WalletPlatformEnum, batchGroupId: string, count: int}> $retried */
        $retried = [];

        foreach ($platforms as $retriedPlatform) {
            array_push($retried, ...$this->repository->retryFailed($retriedPlatform, $batchGroupId, $ids));
        }

        // A group whose processing loop is still running (unexpired loop lease)
        // picks its operations back up by itself: a second loop would double its
        // throughput.
        $withoutActiveLoop = [];

        if ([] !== $retried) {
            foreach ($this->repository->findPendingBatchGroups(onlyWithoutActiveLoop: true) as $group) {
                $withoutActiveLoop[$group['batchGroupId']] = true;
            }
        }

        foreach ($retried as $group) {
            if (\array_key_exists($group['batchGroupId'], $withoutActiveLoop)) {
                $this->messageBus->dispatch(new ProcessPendingOperationsMessage($group['platform'], $group['batchGroupId']));
            }

            $io->writeln(\sprintf('Re-queued %d %s operation(s) of batch group %s.', $group['count'], $group['platform']->value, $group['batchGroupId']), OutputInterface::VERBOSITY_VERBOSE);

            $operationCount += $group['count'];
            ++$groupCount;
        }

        $io->success(\sprintf('%d failed operation(s) re-queued in %d batch group(s).', $operationCount, $groupCount));

        return Command::SUCCESS;
    }
}
