<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDB1060Platform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Entity\PendingOperationStatusEnum;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

final class DoctrinePendingOperationRepository implements PendingOperationRepositoryInterface
{
    private const TABLE = 'wallet_kit_pending_operation';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Inserts the rows with DBAL: an EntityManager::flush() would also write
     * every other pending change of the caller's unit of work.
     */
    public function enqueue(array $operations): void
    {
        if ([] === $operations) {
            return;
        }

        $connection = $this->entityManager->getConnection();

        $connection->transactional(static function () use ($connection, $operations): void {
            foreach ($operations as $operation) {
                $connection->insert(self::TABLE, [
                    'platform' => $operation->platform->value,
                    'batch_group_id' => $operation->batchGroupId,
                    'payload' => $operation->payload,
                    'created_at' => $operation->createdAt,
                    'status' => $operation->status->value,
                    'attempts' => $operation->attempts,
                    'last_error' => $operation->lastError,
                    'processing_started_at' => $operation->processingStartedAt,
                ], [
                    'payload' => Types::JSON,
                    'created_at' => Types::DATETIME_IMMUTABLE,
                    'attempts' => ParameterType::INTEGER,
                    'processing_started_at' => Types::DATETIME_IMMUTABLE,
                ]);

                $operation->id = (int) $connection->lastInsertId();
            }
        });
    }

    public function dequeue(string $batchGroupId, int $limit): array
    {
        $connection = $this->entityManager->getConnection();
        $claimSql = self::buildClaimSql($connection->getDatabasePlatform());

        return $connection->transactional(function () use ($connection, $claimSql, $batchGroupId, $limit): array {
            $ids = $connection->fetchFirstColumn($claimSql, [
                'batchGroupId' => $batchGroupId,
                'pending' => PendingOperationStatusEnum::PENDING->value,
                'limit' => $limit,
            ], [
                'limit' => ParameterType::INTEGER,
            ]);

            if (0 === \count($ids)) {
                return [];
            }

            $connection->executeStatement(
                'UPDATE ' . self::TABLE
                . ' SET status = :processing, attempts = attempts + 1, processing_started_at = :now'
                . ' WHERE id IN (:ids)',
                [
                    'processing' => PendingOperationStatusEnum::PROCESSING->value,
                    'now' => new \DateTimeImmutable(),
                    'ids' => $ids,
                ],
                [
                    'now' => 'datetime_immutable',
                    'ids' => ArrayParameterType::INTEGER,
                ],
            );

            // The rows were changed behind the ORM's back: refresh the instances the
            // entity manager may already hold (e.g. enqueued in this same process),
            // without clearing the unrelated entities the application still manages.
            /** @var PendingOperation[] $operations */
            $operations = $this->entityManager->createQueryBuilder()
                ->select('o')
                ->from(PendingOperation::class, 'o')
                ->where('o.id IN (:ids)')
                ->orderBy('o.id', 'ASC')
                ->setParameter('ids', array_map('intval', $ids), ArrayParameterType::INTEGER)
                ->getQuery()
                ->setHint(Query::HINT_REFRESH, true)
                ->getResult();

            return $operations;
        });
    }

    /**
     * Claims rows with "FOR UPDATE SKIP LOCKED" where the database supports it
     * (PostgreSQL, MySQL 8.0+, MariaDB 10.6+), "FOR UPDATE" on older MySQL-family
     * servers (concurrent workers wait instead of skipping) and no row lock
     * elsewhere (SQLite serializes write transactions).
     */
    private static function buildClaimSql(AbstractPlatform $platform): string
    {
        $sql = 'SELECT id FROM ' . self::TABLE
            . ' WHERE batch_group_id = :batchGroupId AND status = :pending'
            . ' ORDER BY id ASC LIMIT :limit';

        if ($platform instanceof PostgreSQLPlatform
            || $platform instanceof MySQL80Platform
            || $platform instanceof MariaDB1060Platform
        ) {
            return $sql . ' FOR UPDATE SKIP LOCKED';
        }

        if ($platform instanceof AbstractMySQLPlatform) {
            return $sql . ' FOR UPDATE';
        }

        return $sql;
    }

    public function markSuccess(array $operations): void
    {
        if (0 === \count($operations)) {
            return;
        }

        $ids = self::ids($operations);

        if ([] === $ids) {
            return;
        }

        $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $this->detach($operations);
    }

    public function markFailed(array $operations, string $error, int $maxAttempts): void
    {
        if (0 === \count($operations)) {
            return;
        }

        $connection = $this->entityManager->getConnection();

        foreach ($operations as $operation) {
            if (null === $operation->id) {
                continue;
            }

            $status = $operation->attempts >= $maxAttempts
                ? PendingOperationStatusEnum::FAILED
                : PendingOperationStatusEnum::PENDING;

            $connection->executeStatement(
                'UPDATE ' . self::TABLE
                . ' SET status = :status, last_error = :error, processing_started_at = NULL'
                . ' WHERE id = :id',
                [
                    'status' => $status->value,
                    'error' => $error,
                    'id' => $operation->id,
                ],
            );
        }

        $this->detach($operations);
    }

    public function release(array $operations): void
    {
        $ids = self::ids($operations);

        if ([] !== $ids) {
            $this->entityManager->getConnection()->executeStatement(
                'UPDATE ' . self::TABLE
                . ' SET status = :pending, processing_started_at = NULL,'
                . ' attempts = CASE WHEN attempts > 0 THEN attempts - 1 ELSE 0 END'
                . ' WHERE id IN (:ids)',
                [
                    'pending' => PendingOperationStatusEnum::PENDING->value,
                    'ids' => $ids,
                ],
                ['ids' => ArrayParameterType::INTEGER],
            );
        }

        $this->detach($operations);
    }

    public function resetStaleProcessing(\DateTimeImmutable $olderThan): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement(
            'UPDATE ' . self::TABLE
            . ' SET status = :pending, processing_started_at = NULL'
            . ' WHERE status = :processing AND processing_started_at < :olderThan',
            [
                'pending' => PendingOperationStatusEnum::PENDING->value,
                'processing' => PendingOperationStatusEnum::PROCESSING->value,
                'olderThan' => $olderThan,
            ],
            ['olderThan' => 'datetime_immutable'],
        );
    }

    public function countPending(string $batchGroupId): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(id) FROM ' . self::TABLE
            . ' WHERE batch_group_id = :batchGroupId AND status = :pending',
            [
                'batchGroupId' => $batchGroupId,
                'pending' => PendingOperationStatusEnum::PENDING->value,
            ],
        );
    }

    public function findPendingBatchGroups(): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT DISTINCT platform, batch_group_id FROM ' . self::TABLE
            . ' WHERE status = :pending ORDER BY batch_group_id ASC',
            ['pending' => PendingOperationStatusEnum::PENDING->value],
        );

        $groups = [];
        foreach ($rows as $row) {
            $platform = WalletPlatformEnum::tryFrom((string) $row['platform']);

            if (null !== $platform) {
                $groups[] = ['platform' => $platform, 'batchGroupId' => (string) $row['batch_group_id']];
            }
        }

        return $groups;
    }

    public function failPendingBatchGroup(string $batchGroupId, string $error): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement(
            'UPDATE ' . self::TABLE
            . ' SET status = :failed, last_error = :error, processing_started_at = NULL'
            . ' WHERE batch_group_id = :batchGroupId AND status IN (:statuses)',
            [
                'failed' => PendingOperationStatusEnum::FAILED->value,
                'error' => $error,
                'batchGroupId' => $batchGroupId,
                'statuses' => [PendingOperationStatusEnum::PENDING->value, PendingOperationStatusEnum::PROCESSING->value],
            ],
            ['statuses' => ArrayParameterType::STRING],
        );
    }

    public function findFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, int $limit = 50, int $offset = 0): array
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from(PendingOperation::class, 'o')
            ->where('o.status = :failed')
            ->setParameter('failed', PendingOperationStatusEnum::FAILED)
            ->orderBy('o.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        if (null !== $platform) {
            $queryBuilder->andWhere('o.platform = :platform')->setParameter('platform', $platform);
        }

        if (null !== $batchGroupId) {
            $queryBuilder->andWhere('o.batchGroupId = :batchGroupId')->setParameter('batchGroupId', $batchGroupId);
        }

        /** @var list<PendingOperation> $operations */
        $operations = $queryBuilder->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();

        return $operations;
    }

    public function countFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        [$where, $params, $types] = self::failedFilter($platform, $batchGroupId, $olderThan, $ids);

        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(id) FROM ' . self::TABLE . ' WHERE ' . $where,
            $params,
            $types,
        );
    }

    public function retryFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?array $ids = null): array
    {
        [$where, $params, $types] = self::failedFilter($platform, $batchGroupId, null, $ids);
        $connection = $this->entityManager->getConnection();

        return $connection->transactional(static function () use ($connection, $where, $params, $types): array {
            $rows = $connection->fetchAllAssociative(
                'SELECT platform, batch_group_id, COUNT(id) AS operation_count FROM ' . self::TABLE
                . ' WHERE ' . $where . ' GROUP BY platform, batch_group_id ORDER BY batch_group_id ASC',
                $params,
                $types,
            );

            if ([] === $rows) {
                return [];
            }

            $connection->executeStatement(
                'UPDATE ' . self::TABLE
                . ' SET status = :pending, attempts = 0, last_error = NULL, processing_started_at = NULL'
                . ' WHERE ' . $where,
                ['pending' => PendingOperationStatusEnum::PENDING->value] + $params,
                $types,
            );

            $groups = [];
            foreach ($rows as $row) {
                $rowPlatform = WalletPlatformEnum::tryFrom((string) $row['platform']);

                if (null !== $rowPlatform) {
                    $groups[] = [
                        'platform' => $rowPlatform,
                        'batchGroupId' => (string) $row['batch_group_id'],
                        'count' => (int) $row['operation_count'],
                    ];
                }
            }

            return $groups;
        });
    }

    public function purgeFailed(?WalletPlatformEnum $platform = null, ?string $batchGroupId = null, ?\DateTimeImmutable $olderThan = null, ?array $ids = null): int
    {
        [$where, $params, $types] = self::failedFilter($platform, $batchGroupId, $olderThan, $ids);

        return (int) $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE ' . $where,
            $params,
            $types,
        );
    }

    /**
     * WHERE clause (and its parameters) selecting the "failed" rows matching every given filter.
     *
     * @param list<int>|null $ids
     *
     * @return array{string, array<string, mixed>, array<string, mixed>}
     */
    private static function failedFilter(?WalletPlatformEnum $platform, ?string $batchGroupId, ?\DateTimeImmutable $olderThan, ?array $ids): array
    {
        $conditions = ['status = :failed'];
        $params = ['failed' => PendingOperationStatusEnum::FAILED->value];
        $types = [];

        if (null !== $platform) {
            $conditions[] = 'platform = :platform';
            $params['platform'] = $platform->value;
        }

        if (null !== $batchGroupId) {
            $conditions[] = 'batch_group_id = :batchGroupId';
            $params['batchGroupId'] = $batchGroupId;
        }

        if (null !== $olderThan) {
            $conditions[] = 'created_at < :olderThan';
            $params['olderThan'] = $olderThan;
            $types['olderThan'] = Types::DATETIME_IMMUTABLE;
        }

        if (null !== $ids) {
            // An empty id list matches nothing (IN () is not valid SQL everywhere).
            $conditions[] = [] === $ids ? '1 = 0' : 'id IN (:ids)';

            if ([] !== $ids) {
                $params['ids'] = array_map('intval', $ids);
                $types['ids'] = ArrayParameterType::INTEGER;
            }
        }

        return [implode(' AND ', $conditions), $params, $types];
    }

    /**
     * @param PendingOperation[] $operations
     *
     * @return list<int>
     */
    private static function ids(array $operations): array
    {
        return array_values(array_filter(
            array_map(static fn (PendingOperation $op): ?int => $op->id, $operations),
            static fn (?int $id): bool => null !== $id,
        ));
    }

    /**
     * The rows were updated or deleted with plain SQL: stop tracking the stale
     * instances so long-running workers do not accumulate them.
     *
     * @param PendingOperation[] $operations
     */
    private function detach(array $operations): void
    {
        foreach ($operations as $operation) {
            if ($this->entityManager->contains($operation)) {
                $this->entityManager->detach($operation);
            }
        }
    }
}
