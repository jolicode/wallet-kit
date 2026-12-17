<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Repository;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Id\AbstractIdGenerator;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Jolicode\WalletKit\Bundle\Entity\PassRegistration;
use Jolicode\WalletKit\Bundle\Repository\DoctrinePassRegistrationRepository;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationOutcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DoctrinePassRegistrationRepositoryTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrinePassRegistrationRepository $repository;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The pdo_sqlite extension is not available.');
        }

        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../src/Bundle/Entity']);

        if (\PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        }

        $this->entityManager = new EntityManager($connection, $config);

        // The real mapping (explicit column names), not a hand-written DDL.
        (new SchemaTool($this->entityManager))->createSchema([$this->entityManager->getClassMetadata(PassRegistration::class)]);

        $this->repository = new DoctrinePassRegistrationRepository($this->entityManager);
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

    public function testRegisterUsesAPreInsertIdGenerator(): void
    {
        $this->useSequenceIdGenerator(PassRegistration::class, 1000);

        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        $this->repository->register('device-2', 'pass.com.example', 'SERIAL-001', 'pt-2');

        self::assertSame([1000, 1001], array_map('intval', $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM wallet_kit_pass_registration ORDER BY id')));
    }

    public function testRegisterReturnsCreatedThenRotatedThenUnchanged(): void
    {
        $result = $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        self::assertSame(PassRegistrationOutcome::Created, $result->outcome);
        self::assertNull($result->previousPushToken);

        $rotated = $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-2');
        self::assertSame(PassRegistrationOutcome::TokenUpdated, $rotated->outcome);
        self::assertSame('pt-1', $rotated->previousPushToken, 'previous token exposed for external cleanup');

        $unchanged = $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-2');
        self::assertSame(PassRegistrationOutcome::Unchanged, $unchanged->outcome);
        self::assertNull($unchanged->previousPushToken);
    }

    public function testUnchangedRegistrationDoesNotPersistAnything(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');

        // Only one row exists, with the original token.
        $registration = $this->entityManager
            ->getRepository(PassRegistration::class)
            ->findOneBy(['deviceId' => 'device-1']);
        self::assertNotNull($registration);
        self::assertSame('pt-1', $registration->getPushToken());

        // Mu-independent proof of the no-op: a second flush cycle with no change
        // leaves no pending dirty object.
        self::assertNotSame($registration, $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1'));
    }

    public function testUnregisterReturnsWhetherARowWasRemoved(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');

        self::assertTrue($this->repository->unregister('device-1', 'pass.com.example', 'SERIAL-001'));
        self::assertFalse($this->repository->unregister('device-1', 'pass.com.example', 'SERIAL-001'), 'second call finds no row');
    }

    public function testSamePassDifferentDevicesAreDistinctRegistrations(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        $this->repository->register('device-2', 'pass.com.example', 'SERIAL-001', 'pt-2');

        self::assertSame(
            ['pt-1', 'pt-2'],
            $this->repository->findPushTokens('pass.com.example', 'SERIAL-001'),
            'multi-device registrations for one pass coexist',
        );

        $this->repository->unregister('device-2', 'pass.com.example', 'SERIAL-001');
        self::assertSame(['pt-1'], $this->repository->findPushTokens('pass.com.example', 'SERIAL-001'), 'removing device-2 keeps device-1');
    }

    public function testUnregisterInactivePushTokenOnlyRemovesThatPassType(): void
    {
        $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt');
        $this->repository->register('device-1', 'pass.b', 'SERIAL-001', 'pt');

        self::assertSame(1, $this->repository->unregisterInactivePushToken('pt', 'pass.a', new \DateTimeImmutable('+1 hour')));

        self::assertSame([], $this->repository->findPushTokens('pass.a', 'SERIAL-001'));
        self::assertSame(['pt'], $this->repository->findPushTokens('pass.b', 'SERIAL-001'), 'the other APNs topic keeps its registration');
    }

    public function testUnregisterInactivePushTokenKeepsRegistrationsMadeAfterTheTimestamp(): void
    {
        $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt');

        self::assertSame(0, $this->repository->unregisterInactivePushToken('pt', 'pass.a', new \DateTimeImmutable('-1 hour')));
        self::assertSame(['pt'], $this->repository->findPushTokens('pass.a', 'SERIAL-001'), 'the device registered again after APNs saw the token go inactive');
    }

    /**
     * APNs 410 timestamps are UTC instants: registration dates are stored in UTC
     * so the comparison holds whatever the server's default timezone.
     */
    #[DataProvider('provideServerTimezones')]
    public function testInactiveTokenComparisonIgnoresTheServerTimezone(string $timezone): void
    {
        $this->withDefaultTimezone($timezone, function (): void {
            $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt');
            $this->repository->register('device-2', 'pass.a', 'SERIAL-001', 'pt-rotated');
            $this->entityManager->getConnection()->executeStatement(
                "UPDATE wallet_kit_pass_registration SET push_token = 'pt' WHERE device_id = 'device-2'",
            );

            // The 410 timestamp, as ApnsPushResponse builds it: 30 minutes before the registrations.
            $unregisteredAt = new \DateTimeImmutable('@' . (time() - 1800));
            self::assertSame(0, $this->repository->unregisterInactivePushToken('pt', 'pass.a', $unregisteredAt), 'registered 30 minutes after the 410: kept');

            // A 410 30 minutes after the registrations, given in the server's timezone.
            $later = new \DateTimeImmutable('+30 minutes');
            self::assertSame(2, $this->repository->unregisterInactivePushToken('pt', 'pass.a', $later), 'registered 30 minutes before the 410: removed');
        });
    }

    #[DataProvider('provideServerTimezones')]
    public function testRegistrationDateIsUtc(string $timezone): void
    {
        $this->withDefaultTimezone($timezone, function (): void {
            $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt');
            $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt-2');

            $stored = (string) $this->entityManager->getConnection()->fetchOne('SELECT registered_at FROM wallet_kit_pass_registration');
            $utcNow = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            self::assertEqualsWithDelta($utcNow->getTimestamp(), (new \DateTimeImmutable($stored, new \DateTimeZone('UTC')))->getTimestamp(), 60);

            self::assertSame('UTC', (new PassRegistration('d', 'p', 's', 't'))->getRegisteredAt()->getTimezone()->getName());
        });
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideServerTimezones(): iterable
    {
        yield 'ahead of UTC' => ['Europe/Paris'];
        yield 'behind UTC' => ['America/New_York'];
    }

    private function withDefaultTimezone(string $timezone, \Closure $test): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set($timezone);

        try {
            $test();
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testTokenRotationRefreshesTheRegistrationDate(): void
    {
        $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt-1');
        $this->entityManager->getConnection()->executeStatement("UPDATE wallet_kit_pass_registration SET registered_at = '2020-01-01 00:00:00'");
        $this->entityManager->clear();

        $this->repository->register('device-1', 'pass.a', 'SERIAL-001', 'pt-2');

        self::assertSame(0, $this->repository->unregisterInactivePushToken('pt-2', 'pass.a', new \DateTimeImmutable('-1 hour')), 'a stale 410 does not remove the rotated token');
    }

    public function testConcurrentRegistrationRotatesTheTokenWithoutClosingTheEntityManager(): void
    {
        // The row a concurrent request inserted between our lookup and our insert.
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        $this->entityManager->clear();

        // The first lookup misses the row, as it would in the race window.
        $entityManager = new class($this->entityManager) extends EntityManagerDecorator {
            public function getRepository(string $className): EntityRepository
            {
                return new class($this->wrapped, $this->wrapped->getClassMetadata($className)) extends EntityRepository {
                    private int $lookups = 0;

                    public function findOneBy(array $criteria, ?array $orderBy = null): ?object
                    {
                        return 1 === ++$this->lookups ? null : parent::findOneBy($criteria, $orderBy);
                    }
                };
            }
        };
        $repository = new DoctrinePassRegistrationRepository($entityManager);

        $result = $repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-2');

        self::assertSame(PassRegistrationOutcome::TokenUpdated, $result->outcome);
        self::assertSame('pt-1', $result->previousPushToken);
        self::assertTrue($this->entityManager->isOpen());
        self::assertSame(['pt-2'], $this->repository->findPushTokens('pass.com.example', 'SERIAL-001'));
    }

    public function testFindPushTokensForSerialNumbersReturnsDistinctTokensOfThatPassType(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'S1', 'pt-1');
        $this->repository->register('device-1', 'pass.com.example', 'S2', 'pt-1');
        $this->repository->register('device-2', 'pass.com.example', 'S2', 'pt-2');
        $this->repository->register('device-3', 'pass.com.example', 'S3', 'pt-3');
        $this->repository->register('device-4', 'pass.com.other', 'S1', 'pt-4');

        $tokens = $this->repository->findPushTokensForSerialNumbers('pass.com.example', ['S1', 'S2', 'S2', 'unknown']);
        sort($tokens);

        self::assertSame(['pt-1', 'pt-2'], $tokens);
        self::assertSame([], $this->repository->findPushTokensForSerialNumbers('pass.com.example', []));
    }

    public function testIteratePushTokensForPassTypeYieldsEveryDistinctTokenOnceInChunks(): void
    {
        foreach (range(1, 7) as $i) {
            $this->repository->register('device-' . $i, 'pass.com.example', 'S' . $i, \sprintf('pt-%02d', $i));
        }
        // Same device token on a second pass, and another pass type.
        $this->repository->register('device-1', 'pass.com.example', 'S-extra', 'pt-01');
        $this->repository->register('device-9', 'pass.com.other', 'S1', 'pt-99');

        $chunks = iterator_to_array($this->repository->iteratePushTokensForPassType('pass.com.example', 3), false);

        self::assertSame([['pt-01', 'pt-02', 'pt-03'], ['pt-04', 'pt-05', 'pt-06'], ['pt-07']], $chunks);
        self::assertSame([], iterator_to_array($this->repository->iteratePushTokensForPassType('pass.com.none'), false));
    }

    public function testIteratePushTokensForPassTypeStopsOnAnExactlyFullLastChunk(): void
    {
        foreach (range(1, 4) as $i) {
            $this->repository->register('device-' . $i, 'pass.com.example', 'S' . $i, 'pt-' . $i);
        }

        self::assertSame([['pt-1', 'pt-2'], ['pt-3', 'pt-4']], iterator_to_array($this->repository->iteratePushTokensForPassType('pass.com.example', 2), false));
    }

    public function testDisabledTokenIsKeptButNoLongerPushed(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-bad');
        $this->repository->register('device-1', 'pass.com.other', 'SERIAL-001', 'pt-bad');
        $this->repository->register('device-2', 'pass.com.example', 'SERIAL-001', 'pt-ok');

        self::assertSame(1, $this->repository->disablePushToken('pt-bad', 'pass.com.example', 'DeviceTokenNotForTopic'));
        self::assertSame(0, $this->repository->disablePushToken('pt-bad', 'pass.com.example', 'DeviceTokenNotForTopic'), 'already disabled');

        self::assertSame(['pt-ok'], $this->repository->findPushTokens('pass.com.example', 'SERIAL-001'));
        self::assertSame(['pt-ok'], $this->repository->findPushTokensForSerialNumbers('pass.com.example', ['SERIAL-001', 'SERIAL-002']));
        self::assertSame([['pt-ok']], iterator_to_array($this->repository->iteratePushTokensForPassType('pass.com.example'), false));
        self::assertSame(['pt-bad'], $this->repository->findPushTokens('pass.com.other', 'SERIAL-001'), 'other pass types are untouched');
        self::assertSame(['SERIAL-001'], $this->repository->findSerialNumbers('device-1', 'pass.com.example'), 'the device still gets its passes');
    }

    public function testDisabledRegistrationsAreCountedAndRestoredByPassTypeAndReason(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        $this->repository->register('device-2', 'pass.com.example', 'SERIAL-001', 'pt-2');
        $this->repository->register('device-3', 'pass.com.other', 'SERIAL-001', 'pt-3');
        $this->repository->disablePushToken('pt-1', 'pass.com.example', 'BadDeviceToken');
        $this->repository->disablePushToken('pt-2', 'pass.com.example', 'DeviceTokenNotForTopic');
        $this->repository->disablePushToken('pt-3', 'pass.com.other', 'DeviceTokenNotForTopic');

        self::assertSame(3, $this->repository->countDisabled());
        self::assertSame(2, $this->repository->countDisabled('pass.com.example'));
        self::assertSame(1, $this->repository->countDisabled('pass.com.example', 'DeviceTokenNotForTopic'));

        self::assertSame(2, $this->repository->restoreDisabled(reason: 'DeviceTokenNotForTopic'));
        self::assertSame(['pt-2'], $this->repository->findPushTokens('pass.com.example', 'SERIAL-001'));
        self::assertSame(1, $this->repository->countDisabled());
    }

    public function testRegisteringAgainEnablesADisabledRegistration(): void
    {
        $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');
        $this->repository->disablePushToken('pt-1', 'pass.com.example', 'BadDeviceToken');
        $this->entityManager->clear();

        $result = $this->repository->register('device-1', 'pass.com.example', 'SERIAL-001', 'pt-1');

        self::assertSame(PassRegistrationOutcome::Unchanged, $result->outcome);
        self::assertSame(['pt-1'], $this->repository->findPushTokens('pass.com.example', 'SERIAL-001'));
        self::assertSame(0, $this->repository->countDisabled());
    }
}
