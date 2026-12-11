<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Jolicode\WalletKit\Bundle\Entity\PassRegistration;

final class DoctrinePassRegistrationRepository implements PassRegistrationRepositoryInterface
{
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

        $connection->beginTransaction();

        try {
            $connection->insert($metadata->getTableName(), [
                $metadata->getColumnName('deviceId') => $deviceId,
                $metadata->getColumnName('passTypeId') => $passTypeId,
                $metadata->getColumnName('serialNumber') => $serialNumber,
                $metadata->getColumnName('pushToken') => $pushToken,
                $metadata->getColumnName('registeredAt') => new \DateTimeImmutable(),
            ], [
                Types::STRING,
                Types::STRING,
                Types::STRING,
                Types::STRING,
                Types::DATETIME_IMMUTABLE,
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

    private function updateExistingRegistration(PassRegistration $registration, string $pushToken): RegistrationResult
    {
        if ($registration->getPushToken() === $pushToken) {
            // Nothing changed: a true no-op — no UPDATE, no flush.
            return RegistrationResult::unchanged();
        }

        $result = RegistrationResult::rotated($registration->getPushToken());
        $registration->updatePushToken($pushToken);
        $this->entityManager->flush();

        return $result;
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
            ->setParameter('passTypeId', $passTypeId)
            ->setParameter('serialNumber', $serialNumber);

        $results = $qb->getQuery()->getSingleColumnResult();

        return array_values($results);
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

    public function unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->delete(PassRegistration::class, 'r')
            ->where('r.pushToken = :pushToken')
            ->andWhere('r.passTypeId = :passTypeId')
            ->andWhere('r.registeredAt < :inactiveSince')
            ->setParameter('pushToken', $pushToken)
            ->setParameter('passTypeId', $passTypeId)
            ->setParameter('inactiveSince', $inactiveSince, Types::DATETIME_IMMUTABLE);

        return (int) $qb->getQuery()->execute();
    }
}
