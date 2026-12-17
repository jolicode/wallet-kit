<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Repository;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDB1060Platform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Id\AbstractIdGenerator;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Jolicode\WalletKit\Bundle\Entity\PassRegistration;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Entity\PendingOperationLoopLease;
use Jolicode\WalletKit\Bundle\Entity\PendingOperationStatusEnum;
use Jolicode\WalletKit\Bundle\Repository\DoctrinePendingOperationRepository;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DoctrinePendingOperationRepositoryTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrinePendingOperationRepository $repository;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The pdo_sqlite extension is not available.');
        }

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../src/Bundle/Entity']);

        if (\PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        }

        $this->entityManager = new EntityManager($connection, $config);

        // The real mapping: the repository's raw SQL must match the generated columns.
        (new SchemaTool($this->entityManager))->createSchema([
            $this->entityManager->getClassMetadata(PendingOperation::class),
            $this->entityManager->getClassMetadata(PendingOperationLoopLease::class),
            $this->entityManager->getClassMetadata(PassRegistration::class),
        ]);

        $this->repository = new DoctrinePendingOperationRepository($this->entityManager);
    }

    /**
     * @return list<PendingOperation>
     */
    private function enqueue(int $count, string $batchGroupId = 'batch-a', WalletPlatformEnum $platform = WalletPlatformEnum::APPLE): array
    {
        $operations = [];
        for ($i = 0; $i < $count; ++$i) {
            $operations[] = new PendingOperation($platform, $batchGroupId, ['n' => $i]);
        }

        $this->repository->enqueue($operations);

        return $operations;
    }

    /**
     * @return array{status: string, attempts: int, last_error: ?string, processing_started_at: ?string}
     */
    private function row(int $id): array
    {
        $row = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT status, attempts, last_error, processing_started_at FROM wallet_kit_pending_operation WHERE id = ?',
            [$id],
        );
        self::assertIsArray($row, \sprintf('row %d exists', $id));

        return [
            'status' => (string) $row['status'],
            'attempts' => (int) $row['attempts'],
            'last_error' => null === $row['last_error'] ? null : (string) $row['last_error'],
            'processing_started_at' => null === $row['processing_started_at'] ? null : (string) $row['processing_started_at'],
        ];
    }

    public function testDequeueClaimsInIdOrderWithinTheBatchGroupAndCountsTheAttempt(): void
    {
        $operations = $this->enqueue(3);
        $this->enqueue(2, 'batch-b');

        $claimed = $this->repository->dequeue('batch-a', 2);

        self::assertSame([$operations[0]->id, $operations[1]->id], array_map(static fn (PendingOperation $op): ?int => $op->id, $claimed));

        foreach ($claimed as $operation) {
            // The returned instances reflect the claim (refreshed, not stale).
            self::assertSame(PendingOperationStatusEnum::PROCESSING, $operation->status);
            self::assertSame(1, $operation->attempts);
            self::assertNotNull($operation->processingStartedAt);
        }

        self::assertSame('pending', $this->row((int) $operations[2]->id)['status']);
        self::assertSame(1, $this->repository->countPending('batch-a'));
        self::assertSame(2, $this->repository->countPending('batch-b'));

        self::assertSame([$operations[2]->id], array_map(static fn (PendingOperation $op): ?int => $op->id, $this->repository->dequeue('batch-a', 10)));
        self::assertSame([], $this->repository->dequeue('batch-a', 10));
    }

    /**
     * Stands in for a SEQUENCE (or other pre-insert) id generator, as on PostgreSQL or Oracle.
     */
    private function useSequenceIdGenerator(string $class, int $firstId): void
    {
        $this->entityManager->getClassMetadata($class)->setIdGenerator(new class($firstId) extends AbstractIdGenerator {
            public function __construct(private int $next)
            {
            }

            public function generateId(EntityManagerInterface $em, ?object $entity): int
            {
                return $this->next++;
            }
        });
    }

    public function testEnqueueUsesAPreInsertIdGenerator(): void
    {
        $this->useSequenceIdGenerator(PendingOperation::class, 1000);

        $operations = $this->enqueue(2);

        self::assertSame([1000, 1001], [$operations[0]->id, $operations[1]->id]);
        self::assertSame([1000, 1001], array_map('intval', $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM wallet_kit_pending_operation ORDER BY id')));
    }

    public function testDequeueKeepsUnrelatedEntitiesManaged(): void
    {
        $registration = new PassRegistration('device', 'pass.com.example', 'SERIAL', 'token');
        $this->entityManager->persist($registration);
        $this->entityManager->flush();

        $this->enqueue(1);
        $this->repository->dequeue('batch-a', 10);

        // The application's unit of work must survive a dequeue (no clear()).
        self::assertTrue($this->entityManager->contains($registration));

        $registration->updatePushToken('rotated');
        $this->entityManager->flush();

        self::assertSame('rotated', $this->entityManager->getConnection()->fetchOne('SELECT push_token FROM wallet_kit_pass_registration'));
    }

    public function testMarkSuccessDeletesTheRows(): void
    {
        $this->enqueue(2);
        $claimed = $this->repository->dequeue('batch-a', 10);

        $this->repository->markSuccess([$claimed[0]]);

        self::assertSame(1, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM wallet_kit_pending_operation'));
        self::assertFalse($this->entityManager->contains($claimed[0]), 'handled operations are detached');
    }

    public function testMarkFailedRequeuesUntilTheAttemptsCap(): void
    {
        [$operation] = $this->enqueue(1);
        $id = (int) $operation->id;

        [$claimed] = $this->repository->dequeue('batch-a', 1);
        $this->repository->markFailed([$claimed], 'boom', 2);

        self::assertSame(['status' => 'pending', 'attempts' => 1, 'last_error' => 'boom', 'processing_started_at' => null], $this->row($id));

        [$claimed] = $this->repository->dequeue('batch-a', 1);
        self::assertSame(2, $claimed->attempts);
        $this->repository->markFailed([$claimed], 'boom again', 2);

        self::assertSame('failed', $this->row($id)['status']);
        self::assertSame(0, $this->repository->countPending('batch-a'));
    }

    public function testReleaseRequeuesWithoutBurningAnAttempt(): void
    {
        [$operation] = $this->enqueue(1);
        $id = (int) $operation->id;

        for ($i = 0; $i < 3; ++$i) {
            $claimed = $this->repository->dequeue('batch-a', 1);
            self::assertCount(1, $claimed);
            $this->repository->release($claimed);
        }

        self::assertSame(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'processing_started_at' => null], $this->row($id));
    }

    public function testResetStaleProcessingOnlyResetsOldClaims(): void
    {
        [$stale, $fresh] = $this->enqueue(2);
        $this->repository->dequeue('batch-a', 2);

        $this->entityManager->getConnection()->executeStatement(
            'UPDATE wallet_kit_pending_operation SET processing_started_at = ? WHERE id = ?',
            [(new \DateTimeImmutable('-1 hour'))->format('Y-m-d H:i:s'), $stale->id],
        );

        self::assertSame(1, $this->repository->resetStaleProcessing(new \DateTimeImmutable('-10 minutes')));
        self::assertSame('pending', $this->row((int) $stale->id)['status']);
        self::assertSame('processing', $this->row((int) $fresh->id)['status']);
    }

    public function testEnqueueWritesOnlyTheOperationsNotTheCallersUnitOfWork(): void
    {
        $registration = new PassRegistration('device', 'pass.com.example', 'SERIAL', 'token');
        $this->entityManager->persist($registration);
        $this->entityManager->flush();

        // Pending changes of the application, not meant to be written yet.
        $registration->updatePushToken('not-yet');
        $unflushed = new PassRegistration('device-2', 'pass.com.example', 'SERIAL-2', 'token-2');
        $this->entityManager->persist($unflushed);

        [$operation] = $this->enqueue(1);

        self::assertNotNull($operation->id);
        self::assertSame(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'processing_started_at' => null], $this->row($operation->id));
        self::assertSame(['n' => 0], json_decode((string) $this->entityManager->getConnection()->fetchOne('SELECT payload FROM wallet_kit_pending_operation WHERE id = ?', [$operation->id]), true));

        $connection = $this->entityManager->getConnection();
        self::assertSame('token', $connection->fetchOne('SELECT push_token FROM wallet_kit_pass_registration WHERE device_id = ?', ['device']));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM wallet_kit_pass_registration'));
        self::assertFalse($this->entityManager->contains($operation), 'the operations are not added to the unit of work');

        // The enqueued rows are claimable as usual.
        self::assertSame([$operation->id], array_map(static fn (PendingOperation $op): ?int => $op->id, $this->repository->dequeue('batch-a', 10)));
    }

    public function testEnqueueGivesEachOperationItsOwnId(): void
    {
        $operations = $this->enqueue(3);

        $ids = array_map(static fn (PendingOperation $op): ?int => $op->id, $operations);
        self::assertSame($ids, array_map('intval', $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM wallet_kit_pending_operation ORDER BY id')));
        self::assertCount(3, array_unique($ids));
    }

    /**
     * @param list<PendingOperation> $operations
     */
    private function markFailedNow(array $operations, string $error = 'boom'): void
    {
        foreach ($operations as $operation) {
            $this->entityManager->getConnection()->executeStatement(
                'UPDATE wallet_kit_pending_operation SET status = ?, attempts = 5, last_error = ? WHERE id = ?',
                ['failed', $error, $operation->id],
            );
        }
    }

    public function testFailPendingBatchGroupFailsPendingAndProcessingRowsOfThatGroupOnly(): void
    {
        [$claimed, $pending] = $this->enqueue(2);
        [$other] = $this->enqueue(1, 'batch-b');
        $this->repository->dequeue('batch-a', 1);

        self::assertSame(2, $this->repository->failPendingBatchGroup('batch-a', 'No processor.'));

        self::assertSame(['status' => 'failed', 'attempts' => 1, 'last_error' => 'No processor.', 'processing_started_at' => null], $this->row((int) $claimed->id));
        self::assertSame('failed', $this->row((int) $pending->id)['status']);
        self::assertSame('pending', $this->row((int) $other->id)['status']);
    }

    public function testFindAndCountFailedFilterByPlatformAndBatchGroup(): void
    {
        $appleA = $this->enqueue(2, 'batch-a', WalletPlatformEnum::APPLE);
        $googleB = $this->enqueue(1, 'batch-b', WalletPlatformEnum::GOOGLE);
        $this->enqueue(1, 'batch-c', WalletPlatformEnum::GOOGLE); // still pending
        $this->markFailedNow([...$appleA, ...$googleB]);

        $ids = static fn (array $operations): array => array_map(static fn (PendingOperation $op): ?int => $op->id, $operations);

        self::assertSame($ids([...$appleA, ...$googleB]), $ids($this->repository->findFailed()));
        self::assertSame($ids($googleB), $ids($this->repository->findFailed(WalletPlatformEnum::GOOGLE)));
        self::assertSame($ids([$appleA[1]]), $ids($this->repository->findFailed(null, 'batch-a', 1, 1)));

        $failed = $this->repository->findFailed(WalletPlatformEnum::GOOGLE)[0];
        self::assertSame(PendingOperationStatusEnum::FAILED, $failed->status);
        self::assertSame('boom', $failed->lastError);

        self::assertSame(3, $this->repository->countFailed());
        self::assertSame(2, $this->repository->countFailed(WalletPlatformEnum::APPLE));
        self::assertSame(0, $this->repository->countFailed(WalletPlatformEnum::GOOGLE, 'batch-a'));
        self::assertSame(1, $this->repository->countFailed(ids: [(int) $appleA[0]->id, (int) $appleA[0]->id + 1000]));
        self::assertSame(0, $this->repository->countFailed(ids: []));
    }

    public function testRetryFailedRequeuesMatchingRowsAndReportsTheirGroups(): void
    {
        $appleA = $this->enqueue(2, 'batch-a', WalletPlatformEnum::APPLE);
        $googleB = $this->enqueue(1, 'batch-b', WalletPlatformEnum::GOOGLE);
        $this->markFailedNow([...$appleA, ...$googleB]);

        self::assertSame(
            [['platform' => WalletPlatformEnum::APPLE, 'batchGroupId' => 'batch-a', 'count' => 1]],
            $this->repository->retryFailed(ids: [(int) $appleA[1]->id]),
        );
        self::assertSame(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'processing_started_at' => null], $this->row((int) $appleA[1]->id));
        self::assertSame('failed', $this->row((int) $appleA[0]->id)['status']);

        self::assertSame(
            [
                ['platform' => WalletPlatformEnum::APPLE, 'batchGroupId' => 'batch-a', 'count' => 1],
                ['platform' => WalletPlatformEnum::GOOGLE, 'batchGroupId' => 'batch-b', 'count' => 1],
            ],
            $this->repository->retryFailed(),
        );
        self::assertSame(0, $this->repository->countFailed());
        self::assertSame([], $this->repository->retryFailed());
    }

    public function testRetryFailedLeavesPendingRowsAlone(): void
    {
        $this->enqueue(1, 'batch-a', WalletPlatformEnum::GOOGLE);

        self::assertSame([], $this->repository->retryFailed(WalletPlatformEnum::GOOGLE));
    }

    public function testPurgeFailedDeletesOnlyMatchingFailedRows(): void
    {
        [$old, $recent] = $this->enqueue(2, 'batch-a', WalletPlatformEnum::SAMSUNG);
        [$pending] = $this->enqueue(1, 'batch-a', WalletPlatformEnum::SAMSUNG);
        $this->markFailedNow([$old, $recent]);
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE wallet_kit_pending_operation SET created_at = ? WHERE id = ?',
            [(new \DateTimeImmutable('-40 days'))->format('Y-m-d H:i:s'), $old->id],
        );

        self::assertSame(0, $this->repository->purgeFailed(WalletPlatformEnum::APPLE));
        self::assertSame(1, $this->repository->purgeFailed(olderThan: new \DateTimeImmutable('-30 days')));
        self::assertSame(1, $this->repository->countFailed());
        self::assertSame(1, $this->repository->purgeFailed(WalletPlatformEnum::SAMSUNG, 'batch-a', null, [(int) $recent->id, (int) $pending->id]));

        self::assertSame(0, $this->repository->countFailed());
        self::assertSame('pending', $this->row((int) $pending->id)['status'], 'pending rows are never purged');
    }

    public function testFindPendingBatchGroups(): void
    {
        $this->enqueue(2, 'batch-a', WalletPlatformEnum::APPLE);
        $this->enqueue(1, 'batch-b', WalletPlatformEnum::GOOGLE);
        $this->enqueue(1, 'batch-c', WalletPlatformEnum::SAMSUNG);

        // batch-c is fully claimed: nothing pending there.
        $this->repository->dequeue('batch-c', 10);

        self::assertSame([
            ['platform' => WalletPlatformEnum::APPLE, 'batchGroupId' => 'batch-a'],
            ['platform' => WalletPlatformEnum::GOOGLE, 'batchGroupId' => 'batch-b'],
        ], $this->repository->findPendingBatchGroups());
    }

    public function testFindPendingBatchGroupsCanSkipGroupsWithAnActiveLoop(): void
    {
        $this->enqueue(1, 'batch-a', WalletPlatformEnum::APPLE);
        $this->enqueue(1, 'batch-b', WalletPlatformEnum::GOOGLE);
        $this->enqueue(1, 'batch-c', WalletPlatformEnum::SAMSUNG);

        self::assertTrue($this->repository->acquireLoopLease('batch-a', 'loop-a', new \DateTimeImmutable('+1 minute')));
        self::assertTrue($this->repository->acquireLoopLease('batch-b', 'loop-b', new \DateTimeImmutable('-1 minute')));

        self::assertSame([
            ['platform' => WalletPlatformEnum::GOOGLE, 'batchGroupId' => 'batch-b'],
            ['platform' => WalletPlatformEnum::SAMSUNG, 'batchGroupId' => 'batch-c'],
        ], $this->repository->findPendingBatchGroups(onlyWithoutActiveLoop: true), 'batch-b\'s lease has expired');
        self::assertCount(3, $this->repository->findPendingBatchGroups());
    }

    public function testLoopLeaseIsExclusiveUntilItExpiresOrIsReleased(): void
    {
        $inAMinute = new \DateTimeImmutable('+1 minute');

        self::assertTrue($this->repository->acquireLoopLease('batch-a', 'loop-1', $inAMinute));
        self::assertTrue($this->repository->acquireLoopLease('batch-a', 'loop-1', $inAMinute), 'the holder extends it, even to the same date');
        self::assertTrue($this->repository->acquireLoopLease('batch-a', 'loop-1', new \DateTimeImmutable('+2 minutes')));
        self::assertFalse($this->repository->acquireLoopLease('batch-a', 'loop-2', $inAMinute));
        self::assertTrue($this->repository->acquireLoopLease('batch-b', 'loop-2', $inAMinute), 'leases are per batch group');

        $this->repository->releaseLoopLease('batch-a', 'loop-2');
        self::assertFalse($this->repository->acquireLoopLease('batch-a', 'loop-2', $inAMinute), 'only the holder releases it');

        $this->repository->releaseLoopLease('batch-a', 'loop-1');
        self::assertTrue($this->repository->acquireLoopLease('batch-a', 'loop-2', $inAMinute));

        // Expired: anyone takes it over, and the former holder can no longer extend it.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE wallet_kit_pending_operation_loop_lease SET lease_until = ? WHERE batch_group_id = ?',
            [(new \DateTimeImmutable('-1 second'))->format('Y-m-d H:i:s'), 'batch-a'],
        );
        self::assertTrue($this->repository->acquireLoopLease('batch-a', 'loop-3', $inAMinute));
        self::assertFalse($this->repository->acquireLoopLease('batch-a', 'loop-2', $inAMinute));
    }

    public function testLoopLeaseInsertConflictDoesNotAbortTheCallersTransaction(): void
    {
        $connection = $this->entityManager->getConnection();
        $this->repository->acquireLoopLease('batch-a', 'loop-1', new \DateTimeImmutable('+1 minute'));

        $connection->beginTransaction();
        self::assertFalse($this->repository->acquireLoopLease('batch-a', 'loop-2', new \DateTimeImmutable('+1 minute')));
        self::assertTrue($connection->isTransactionActive());
        self::assertFalse($connection->isRollbackOnly());
        $connection->commit();
    }

    #[DataProvider('provideClaimLocking')]
    public function testClaimLockingFollowsTheDatabasePlatform(AbstractPlatform $platform, string $expectedSuffix): void
    {
        $sql = (new \ReflectionMethod(DoctrinePendingOperationRepository::class, 'buildClaimSql'))->invoke(null, $platform);

        self::assertIsString($sql);
        self::assertStringEndsWith('ORDER BY id ASC LIMIT :limit' . $expectedSuffix, $sql);
    }

    /**
     * @return iterable<string, array{AbstractPlatform, string}>
     */
    public static function provideClaimLocking(): iterable
    {
        yield 'PostgreSQL' => [new PostgreSQLPlatform(), ' FOR UPDATE SKIP LOCKED'];
        yield 'MySQL 8.0' => [new MySQL80Platform(), ' FOR UPDATE SKIP LOCKED'];
        yield 'MySQL 8.4' => [new MySQL84Platform(), ' FOR UPDATE SKIP LOCKED'];
        yield 'MySQL 5.7 (no SKIP LOCKED)' => [new MySQLPlatform(), ' FOR UPDATE'];
        yield 'MariaDB 10.6' => [new MariaDB1060Platform(), ' FOR UPDATE SKIP LOCKED'];
        yield 'MariaDB < 10.6 (no SKIP LOCKED)' => [new MariaDBPlatform(), ' FOR UPDATE'];
        yield 'SQLite' => [new SQLitePlatform(), ''];
    }
}
