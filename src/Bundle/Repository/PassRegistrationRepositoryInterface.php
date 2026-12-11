<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

interface PassRegistrationRepositoryInterface
{
    /**
     * @return RegistrationResult whether a new registration was created,
     *                            an existing one saw its push token rotated (with the previous
     *                            token), or nothing changed
     */
    public function register(
        string $deviceId,
        string $passTypeId,
        string $serialNumber,
        string $pushToken,
    ): RegistrationResult;

    public function unregister(string $deviceId, string $passTypeId, string $serialNumber): bool;

    /**
     * @return string[] Push tokens
     */
    public function findPushTokens(string $passTypeId, string $serialNumber): array;

    /**
     * @return string[] Serial numbers
     */
    public function findSerialNumbers(string $deviceId, string $passTypeId): array;

    /**
     * Drops the registrations APNs reported inactive (HTTP 410): those of this
     * push token for this pass type (the APNs topic) only, registered — or whose
     * token was last updated — strictly before $inactiveSince. Registrations of
     * other pass types, or made after APNs saw the token go inactive, are kept.
     * $inactiveSince is an instant (usually in UTC): compare it with registration
     * dates in the same timezone.
     *
     * @return int the number of registrations removed
     */
    public function unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int;
}
