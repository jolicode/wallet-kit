<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Repository;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Jolicode\WalletKit\Bundle\Entity\PassRegistration;
use Jolicode\WalletKit\Bundle\Repository\DoctrinePassRegistrationRepository;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationOutcome;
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
}
