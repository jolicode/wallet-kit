<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Entity;

use Doctrine\ORM\Mapping as ORM;

// Column names are explicit: indexes and queries rely on them, whatever naming
// strategy the application configures.
#[ORM\Entity]
#[ORM\Table(name: 'wallet_kit_pass_registration')]
#[ORM\UniqueConstraint(name: 'unique_device_pass', columns: ['device_id', 'pass_type_id', 'serial_number'])]
#[ORM\Index(name: 'push_token_idx', columns: ['push_token'])]
#[ORM\Index(name: 'pass_type_serial_idx', columns: ['pass_type_id', 'serial_number'])]
final class PassRegistration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    public ?int $id = null;

    #[ORM\Column(name: 'device_id', type: 'string', length: 255)]
    private string $deviceId;

    #[ORM\Column(name: 'pass_type_id', type: 'string', length: 255)]
    private string $passTypeId;

    #[ORM\Column(name: 'serial_number', type: 'string', length: 255)]
    private string $serialNumber;

    #[ORM\Column(name: 'push_token', type: 'string', length: 255)]
    private string $pushToken;

    #[ORM\Column(name: 'registered_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $registeredAt;

    /** Set when APNs rejected the push token for good: the registration is kept, but no longer pushed. */
    #[ORM\Column(name: 'disabled_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    #[ORM\Column(name: 'disabled_reason', type: 'string', length: 64, nullable: true)]
    private ?string $disabledReason = null;

    public function __construct(
        string $deviceId,
        string $passTypeId,
        string $serialNumber,
        string $pushToken,
    ) {
        $this->deviceId = $deviceId;
        $this->passTypeId = $passTypeId;
        $this->serialNumber = $serialNumber;
        $this->pushToken = $pushToken;
        $this->registeredAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    public function getPassTypeId(): string
    {
        return $this->passTypeId;
    }

    public function getSerialNumber(): string
    {
        return $this->serialNumber;
    }

    public function getPushToken(): string
    {
        return $this->pushToken;
    }

    /**
     * iOS may re-register with a rotated push token; registrations are unique
     * per (device, pass type, serial) so the token is updatable in place.
     *
     * A new token also refreshes the registration date: it is compared with the
     * APNs 410 timestamp, so a stale 410 never removes a freshly rotated token.
     */
    public function updatePushToken(string $pushToken): void
    {
        if ($pushToken !== $this->pushToken) {
            $this->pushToken = $pushToken;
            $this->registeredAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        }
    }

    public function isDisabled(): bool
    {
        return null !== $this->disabledAt;
    }

    /**
     * When APNs rejected the push token for good (UTC), null for an enabled registration.
     */
    public function getDisabledAt(): ?\DateTimeImmutable
    {
        return $this->disabledAt;
    }

    /**
     * The APNs reason, e.g. "BadDeviceToken", null for an enabled registration.
     */
    public function getDisabledReason(): ?string
    {
        return $this->disabledReason;
    }

    /**
     * Keeps the registration, but no push reaches it anymore.
     *
     * @param string $reason the APNs reason, e.g. "BadDeviceToken"
     */
    public function disable(string $reason): void
    {
        $this->disabledAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->disabledReason = $reason;
    }

    public function enable(): void
    {
        $this->disabledAt = null;
        $this->disabledReason = null;
    }

    /**
     * Stored as a UTC date and time (the column has no timezone). Read back from the
     * database, the date carries PHP's default timezone: when the server does not run
     * in UTC, callers must read its wall-clock time as UTC.
     */
    public function getRegisteredAt(): \DateTimeImmutable
    {
        return $this->registeredAt;
    }
}
