<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Repository;

/**
 * Optional companion of {@see PassRegistrationRepositoryInterface}: registrations whose push
 * token APNs rejected for good (BadDeviceToken, DeviceTokenNotForTopic) are disabled, not
 * deleted. A disabled registration is no longer pushed, but stays in storage so it can be
 * restored (for example after fixing a misconfigured pass type certificate), and a new
 * registration of the same device and pass enables it again. Implement it on the same
 * service; DoctrinePassRegistrationRepository does. Without it, the push processor only
 * fails those operations and leaves the registrations alone.
 */
interface DisabledRegistrationRepositoryInterface
{
    /**
     * Disables the enabled registrations of this push token for this pass type (the APNs topic).
     *
     * @param string $reason the APNs reason, e.g. "BadDeviceToken"
     *
     * @return int the number of registrations disabled
     */
    public function disablePushToken(string $pushToken, string $passTypeId, string $reason): int;

    /**
     * @return int the number of disabled registrations, of this pass type and with this reason when given
     */
    public function countDisabled(?string $passTypeId = null, ?string $reason = null): int;

    /**
     * Enables the disabled registrations again, of this pass type and with this reason when given.
     *
     * @return int the number of registrations restored
     */
    public function restoreDisabled(?string $passTypeId = null, ?string $reason = null): int;
}
