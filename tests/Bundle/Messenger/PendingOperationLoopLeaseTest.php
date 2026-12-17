<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Messenger;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Jolicode\WalletKit\Bundle\Command\RecoverPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\RetryFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Entity\PendingOperationLoopLease;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsHandler;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Bundle\Processor\PendingOperationProcessorInterface;
use Jolicode\WalletKit\Bundle\Processor\ProcessResult;
use Jolicode\WalletKit\Bundle\Repository\DoctrinePendingOperationRepository;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The recover and retry commands, run while a processing loop drives a batch
 * group, must not start a second loop: the group stays at one batch per interval.
 */
final class PendingOperationLoopLeaseTest extends TestCase
{
    private const BATCH_SIZE = 3;

    private EntityManager $entityManager;
    private DoctrinePendingOperationRepository $repository;

    /** @var list<ProcessPendingOperationsMessage> messages waiting in the transport */
    private array $transport = [];

    /** @var list<int> how many operations each process() call got */
    private array $processed = [];

    private bool $failEverything = false;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The pdo_sqlite extension is not available.');
        }

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../src/Bundle/Entity']);

        if (\PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        }

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        (new SchemaTool($this->entityManager))->createSchema([
            $this->entityManager->getClassMetadata(PendingOperation::class),
            $this->entityManager->getClassMetadata(PendingOperationLoopLease::class),
        ]);

        $this->repository = new DoctrinePendingOperationRepository($this->entityManager);
    }

    private function bus(): MessageBusInterface
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            self::assertInstanceOf(ProcessPendingOperationsMessage::class, $message);
            $this->transport[] = $message;

            return new Envelope($message);
        });

        return $bus;
    }

    private function processors(): ServiceLocator
    {
        $processor = new class($this) implements PendingOperationProcessorInterface {
            public function __construct(private readonly PendingOperationLoopLeaseTest $test)
            {
            }

            public function supports(): WalletPlatformEnum
            {
                return WalletPlatformEnum::GOOGLE;
            }

            public function process(array $operations): ProcessResult
            {
                return $this->test->process($operations);
            }
        };

        return new ServiceLocator(['google' => static fn (): PendingOperationProcessorInterface => $processor]);
    }

    /**
     * @param PendingOperation[] $operations
     */
    public function process(array $operations): ProcessResult
    {
        $this->processed[] = \count($operations);
        $result = new ProcessResult();

        foreach ($operations as $operation) {
            $this->failEverything ? $result->addFailure($operation, 'boom', permanent: true) : $result->addSuccess($operation);
        }

        return $result;
    }

    private function handler(): ProcessPendingOperationsHandler
    {
        return new ProcessPendingOperationsHandler($this->repository, $this->bus(), $this->processors(), [
            'google' => ['apiBatchSize' => self::BATCH_SIZE, 'apiBatchInterval' => 60],
        ]);
    }

    /**
     * One batch interval: every message waiting in the transport is due and handled.
     *
     * @return int operations processed during the interval
     */
    private function tick(): int
    {
        $handler = $this->handler();
        $before = array_sum($this->processed);
        $due = $this->transport;
        $this->transport = [];

        foreach ($due as $message) {
            $handler($message);
        }

        return array_sum($this->processed) - $before;
    }

    private function enqueue(int $count): void
    {
        $operations = [];
        for ($i = 0; $i < $count; ++$i) {
            $operations[] = new PendingOperation(WalletPlatformEnum::GOOGLE, 'group', ['n' => $i]);
        }

        $this->repository->enqueue($operations);
    }

    private function recover(): void
    {
        self::assertSame(Command::SUCCESS, (new CommandTester(new RecoverPendingOperationsCommand($this->repository, $this->bus(), $this->processors())))->execute([]));
    }

    private function retry(): void
    {
        self::assertSame(Command::SUCCESS, (new CommandTester(new RetryFailedPendingOperationsCommand($this->repository, $this->bus(), $this->processors())))->execute([]));
    }

    private function expireLease(): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE wallet_kit_pending_operation_loop_lease SET lease_until = ?',
            [(new \DateTimeImmutable('-1 second'))->format('Y-m-d H:i:s')],
        );
    }

    public function testRecoverDoesNotStartASecondLoopWhileOneIsActive(): void
    {
        $this->enqueue(20);
        $this->transport[] = new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group');

        self::assertSame(self::BATCH_SIZE, $this->tick());
        self::assertCount(1, $this->transport, 'the loop scheduled its next turn');

        for ($i = 0; $i < 5; ++$i) {
            $this->recover();
        }

        self::assertCount(1, $this->transport, 'no new dispatch while the loop holds the lease');
        self::assertLessThanOrEqual(self::BATCH_SIZE, $this->tick());

        // The worker died: its message is lost and the lease runs out.
        $this->transport = [];
        $this->expireLease();

        $this->recover();
        $this->recover();
        self::assertCount(2, $this->transport, 'both runs dispatch: the lease is only taken by the handler');

        self::assertSame(self::BATCH_SIZE, $this->tick(), 'only one of them becomes the loop');
        self::assertCount(1, $this->transport);

        while ([] !== $this->transport) {
            self::assertLessThanOrEqual(self::BATCH_SIZE, $this->tick());
            $this->recover();
        }

        self::assertSame(20, array_sum($this->processed));
        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM wallet_kit_pending_operation_loop_lease'), 'drained: the lease is released');
    }

    public function testRecoverDispatchesOnceTheLeaseHasExpired(): void
    {
        $this->enqueue(5);
        $this->transport[] = new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group');
        $this->tick();
        $this->transport = [];

        for ($i = 0; $i < 5; ++$i) {
            $this->recover();
        }
        self::assertSame([], $this->transport);

        $this->expireLease();
        $this->recover();

        self::assertEquals([new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group')], $this->transport);
    }

    public function testRetryDoesNotStartASecondLoopWhileOneIsActive(): void
    {
        $this->enqueue(3);
        $this->failEverything = true;
        $this->transport[] = new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group');
        $this->tick();
        self::assertSame(3, $this->repository->countFailed());
        $this->failEverything = false;

        // The group's loop goes on with other operations.
        $this->enqueue(10);
        $this->transport[] = new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group');
        self::assertSame(self::BATCH_SIZE, $this->tick());
        self::assertCount(1, $this->transport);

        for ($i = 0; $i < 5; ++$i) {
            $this->retry();
            $this->repository->purgeFailed(); // nothing to purge after the first run
        }

        self::assertCount(1, $this->transport, 'no new dispatch while the loop holds the lease');
        self::assertSame(0, $this->repository->countFailed(), 'the operations are back to pending all the same');

        $this->transport = [];
        $this->expireLease();
        $this->failEverything = true;
        // Fail the 10 remaining operations to have something to retry.
        $this->transport[] = new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group');

        while ([] !== $this->transport) {
            $this->tick();
        }

        self::assertSame(10, $this->repository->countFailed());

        // The loop is over (lease released): retry starts one, once.
        $this->retry();
        self::assertCount(1, $this->transport);
        $this->failEverything = false;
        $this->retry(); // nothing failed anymore
        self::assertCount(1, $this->transport);

        while ([] !== $this->transport) {
            self::assertLessThanOrEqual(self::BATCH_SIZE, $this->tick());
        }

        self::assertSame(0, $this->repository->countPending('group'));
    }

    public function testRetryDispatchesOnceTheLeaseHasExpired(): void
    {
        $this->enqueue(5);
        $this->transport[] = new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group');
        $this->tick();
        $this->transport = []; // the worker dies, the lease is still active

        $this->entityManager->getConnection()->executeStatement("UPDATE wallet_kit_pending_operation SET status = 'failed'");

        $this->retry();
        self::assertSame([], $this->transport);

        $this->entityManager->getConnection()->executeStatement("UPDATE wallet_kit_pending_operation SET status = 'failed'");
        $this->expireLease();
        $this->retry();

        self::assertEquals([new ProcessPendingOperationsMessage(WalletPlatformEnum::GOOGLE, 'group')], $this->transport);
    }
}
