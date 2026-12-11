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
 * Lists the operations that ended up "failed" (attempts exhausted, permanent
 * platform error, no processor for their platform), with their last error.
 */
#[AsCommand(name: self::NAME, description: 'Lists the wallet-kit pending operations that failed.')]
final class ListFailedPendingOperationsCommand extends Command
{
    public const NAME = 'wallet-kit:pending-operations:list';

    private const ERROR_MAX_LENGTH = 120;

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
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of operations to show', '50')
            ->addOption('offset', null, InputOption::VALUE_REQUIRED, 'Number of operations to skip', '0')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $platform = PendingOperationCommandInput::platform($input->getOption('platform'));
            $batchGroupId = PendingOperationCommandInput::batchGroup($input->getOption('batch-group'));
            $limit = PendingOperationCommandInput::positiveInt($input->getOption('limit'), 'limit');
            $offset = (string) $input->getOption('offset');

            if (!ctype_digit($offset)) {
                throw new \InvalidArgumentException('The --offset option must be zero or a positive integer.');
            }
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $total = $this->repository->countFailed($platform, $batchGroupId);
        $operations = $this->repository->findFailed($platform, $batchGroupId, $limit, (int) $offset);

        if ([] === $operations) {
            $io->success(0 === $total ? 'No failed operation.' : \sprintf('No failed operation at offset %d (%d in total).', (int) $offset, $total));

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($operations as $operation) {
            $operationType = \array_key_exists('operationType', $operation->payload) ? (string) $operation->payload['operationType'] : 'push';
            $error = (string) $operation->lastError;

            $rows[] = [
                $operation->id,
                $operation->platform->value,
                $operation->batchGroupId,
                $operationType,
                $operation->attempts,
                $operation->createdAt->format('Y-m-d H:i:s'),
                mb_strlen($error) > self::ERROR_MAX_LENGTH ? mb_substr($error, 0, self::ERROR_MAX_LENGTH - 1) . '…' : $error,
            ];
        }

        $io->table(['Id', 'Platform', 'Batch group', 'Type', 'Attempts', 'Created at', 'Last error'], $rows);
        $io->writeln(\sprintf('Showing %d of %d failed operation(s).', \count($operations), $total));

        return Command::SUCCESS;
    }
}
