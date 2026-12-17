<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Jolicode\WalletKit\Bundle\Entity\PassRegistration;

final class DoctrinePassRegistrationRepository implements PassRegistrationRepositoryInterface, PushTokenLookupRepositoryInterface, DisabledRegistrationRepositoryInterface
{
    /** Keeps "IN (…)" lists below the bound-parameter limits of every platform. */
    private const SERIAL_NUMBERS_CHUNK_SIZE = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function register(
        string $deviceId,
        string $passTypeId,
        string $serialNumber,
        string $pushToken,
    ): RegistrationResult {
        $repository = $this->entityManager->getRepository(PassRegistration::class);
        $existing = $repository->findOneBy([
            'deviceId' => $deviceId,
            'passTypeId' => $passTypeId,
            'serialNumber' => $serialNumber,
        ]);

        if (null !== $existing) {
            return $this->updateExistingRegistration($existing, $pushToken);
        }

        if ($this->insertRow($deviceId, $passTypeId, $serialNumber, $pushToken)) {
            return RegistrationResult::created();
        }

        // Concurrent duplicate: treat as already-registered and still refresh the token.
        $existing = $repository->findOneBy([
            'deviceId' => $deviceId,
            'passTypeId' => $passTypeId,
            'serialNumber' => $serialNumber,
        ]);

        if (null !== $existing) {
            return $this->updateExistingRegistration($existing, $pushToken);
        }

        // The other transaction deleted its row between our failed insert and re-read.
        return $this->insertRow($deviceId, $passTypeId, $serialNumber, $pushToken)
            ? RegistrationResult::created()
            : RegistrationResult::unchanged();
    }

    /**
     * Inserts through DBAL rather than persist() + flush(): a unique constraint
     * violation during an ORM flush closes the EntityManager, and the race
     * fallback (and the caller) still need it. The insert runs in its own
     * (nested, savepoint-backed) transaction so a caller's transaction survives
     * the violation.
     *
     * @return bool false when a concurrent request already inserted the row
     *
     * @phpstan-impure
     */
    private function insertRow(string $deviceId, string $passTypeId, string $serialNumber, string $pushToken): bool
    {
        $metadata = $this->entityManager->getClassMetadata(PassRegistration::class);
        $connection = $this->entityManager->getConnection();

        // A SEQUENCE (or other pre-insert) generator gives the id before the
        // INSERT, whose column then has no default.
        $id = $metadata->idGenerator->isPostInsertGenerator()
            ? []
            : [$metadata->getSingleIdentifierColumnName() => $metadata->idGenerator->generateId($this->entityManager, null)];

        $connection->beginTransaction();

        try {
            $connection->insert($metadata->getTableName(), $id + [
                $metadata->getColumnName('deviceId') => $deviceId,
                $metadata->getColumnName('passTypeId') => $passTypeId,
                $metadata->getColumnName('serialNumber') => $serialNumber,
                $metadata->getColumnName('pushToken') => $pushToken,
                $metadata->getColumnName('registeredAt') => new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            ], [
                $metadata->getColumnName('deviceId') => Types::STRING,
                $metadata->getColumnName('passTypeId') => Types::STRING,
                $metadata->getColumnName('serialNumber') => Types::STRING,
                $metadata->getColumnName('pushToken') => Types::STRING,
                $metadata->getColumnName('registeredAt') => Types::DATETIME_IMMUTABLE,
            ]);
            $connection->commit();
        } catch (UniqueConstraintViolationException) {
            $connection->rollBack();

            return false;
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }

        return true;
    }

    /**
     * A disabled registration is enabled again: the device registered anew.
     */
    private function updateExistingRegistration(PassRegistration $registration, string $pushToken): RegistrationResult
    {
        $previousPushToken = $registration->getPushToken();

        if ($previousPushToken === $pushToken && !$registration->isDisabled()) {
            // Nothing changed: a true no-op — no UPDATE, no flush.
            return RegistrationResult::unchanged();
        }

        $registration->enable();
        $registration->updatePushToken($pushToken);
        $this->entityManager->flush();

        return $previousPushToken === $pushToken ? RegistrationResult::unchanged() : RegistrationResult::rotated($previousPushToken);
    }

    public function unregister(string $deviceId, string $passTypeId, string $serialNumber): bool
    {
        $registration = $this->entityManager->getRepository(PassRegistration::class)->findOneBy([
            'deviceId' => $deviceId,
            'passTypeId' => $passTypeId,
            'serialNumber' => $serialNumber,
        ]);

        if (null === $registration) {
            return false;
        }

        $this->entityManager->remove($registration);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @return string[]
     */
    public function findPushTokens(string $passTypeId, string $serialNumber): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('DISTINCT r.pushToken')
            ->from(PassRegistration::class, 'r')
            ->where('r.passTypeId = :passTypeId')
            ->andWhere('r.serialNumber = :serialNumber')
            ->andWhere('r.disabledAt IS NULL')
            ->setParameter('passTypeId', $passTypeId)
            ->setParameter('serialNumber', $serialNumber);

        $results = $qb->getQuery()->getSingleColumnResult();

        return array_values($results);
    }

    public function findPushTokensForSerialNumbers(string $passTypeId, array $serialNumbers): array
    {
        $tokens = [];

        foreach (array_chunk(array_values(array_unique($serialNumbers)), self::SERIAL_NUMBERS_CHUNK_SIZE) as $chunk) {
            $qb = $this->entityManager->createQueryBuilder();
            $qb->select('DISTINCT r.pushToken')
                ->from(PassRegistration::class, 'r')
                ->where('r.passTypeId = :passTypeId')
                ->andWhere('r.serialNumber IN (:serialNumbers)')
                ->andWhere('r.disabledAt IS NULL')
                ->setParameter('passTypeId', $passTypeId)
                ->setParameter('serialNumbers', $chunk);

            foreach ($qb->getQuery()->getSingleColumnResult() as $token) {
                $tokens[(string) $token] = true;
            }
        }

        return array_map(strval(...), array_keys($tokens));
    }

    public function iteratePushTokensForPassType(string $passTypeId, int $batchSize = 1000): iterable
    {
        if ($batchSize < 1) {
            throw new \InvalidArgumentException(\sprintf('The batch size must be positive, %d given.', $batchSize));
        }

        // Keyset pagination on the token itself: stable while rows are added or
        // removed, and every distinct token is returned once.
        $after = null;

        do {
            $qb = $this->entityManager->createQueryBuilder();
            $qb->select('DISTINCT r.pushToken')
                ->from(PassRegistration::class, 'r')
                ->where('r.passTypeId = :passTypeId')
                ->andWhere('r.disabledAt IS NULL')
                ->setParameter('passTypeId', $passTypeId)
                ->orderBy('r.pushToken', 'ASC')
                ->setMaxResults($batchSize);

            if (null !== $after) {
                $qb->andWhere('r.pushToken > :after')->setParameter('after', $after);
            }

            $tokens = array_map(strval(...), $qb->getQuery()->getSingleColumnResult());

            if ([] === $tokens) {
                return;
            }

            yield $tokens;

            $after = $tokens[\count($tokens) - 1];
        } while (\count($tokens) === $batchSize);
    }

    /**
     * @return string[]
     */
    public function findSerialNumbers(string $deviceId, string $passTypeId): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('r.serialNumber')
            ->from(PassRegistration::class, 'r')
            ->where('r.deviceId = :deviceId')
            ->andWhere('r.passTypeId = :passTypeId')
            ->setParameter('deviceId', $deviceId)
            ->setParameter('passTypeId', $passTypeId);

        $results = $qb->getQuery()->getSingleColumnResult();

        return array_values($results);
    }

    /**
     * Registration dates are stored in UTC; the APNs 410 timestamp is converted
     * to UTC too, so the comparison never depends on the server's timezone.
     */
    public function unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->delete(PassRegistration::class, 'r')
            ->where('r.pushToken = :pushToken')
            ->andWhere('r.passTypeId = :passTypeId')
            ->andWhere('r.registeredAt < :inactiveSince')
            ->setParameter('pushToken', $pushToken)
            ->setParameter('passTypeId', $passTypeId)
            ->setParameter('inactiveSince', $inactiveSince->setTimezone(new \DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE);

        return (int) $qb->getQuery()->execute();
    }

    public function disablePushToken(string $pushToken, string $passTypeId, string $reason): int
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->update(PassRegistration::class, 'r')
            ->set('r.disabledAt', ':now')
            ->set('r.disabledReason', ':reason')
            ->where('r.pushToken = :pushToken')
            ->andWhere('r.passTypeId = :passTypeId')
            ->andWhere('r.disabledAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')), Types::DATETIME_IMMUTABLE)
            ->setParameter('reason', $reason)
            ->setParameter('pushToken', $pushToken)
            ->setParameter('passTypeId', $passTypeId);

        return (int) $qb->getQuery()->execute();
    }

    public function countDisabled(?string $passTypeId = null, ?string $reason = null): int
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(r.id)')->from(PassRegistration::class, 'r');

        return (int) $this->whereDisabled($qb, $passTypeId, $reason)->getQuery()->getSingleScalarResult();
    }

    public function restoreDisabled(?string $passTypeId = null, ?string $reason = null): int
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->update(PassRegistration::class, 'r')
            ->set('r.disabledAt', 'NULL')
            ->set('r.disabledReason', 'NULL');

        return (int) $this->whereDisabled($qb, $passTypeId, $reason)->getQuery()->execute();
    }

    private function whereDisabled(QueryBuilder $qb, ?string $passTypeId, ?string $reason): QueryBuilder
    {
        $qb->where('r.disabledAt IS NOT NULL');

        if (null !== $passTypeId) {
            $qb->andWhere('r.passTypeId = :passTypeId')->setParameter('passTypeId', $passTypeId);
        }
        if (null !== $reason) {
            $qb->andWhere('r.disabledReason = :reason')->setParameter('reason', $reason);
        }

        return $qb;
    }
}
