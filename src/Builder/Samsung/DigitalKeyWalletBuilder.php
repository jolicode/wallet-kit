<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;

/**
 * Samsung Wallet digital key ("digitalkey"): doors, hotel rooms, cars.
 */
final class DigitalKeyWalletBuilder extends AbstractSamsungOnlyWalletBuilder
{
    private ?string $keyId = null;

    private ?string $keyStatus = null;

    private ?string $holderName = null;

    private ?SamsungProvision $provision = null;

    private ?int $expiry = null;

    /**
     * @param string $csInfo provider customer service information, as an escaped JSON string
     */
    public function __construct(
        WalletPlatformContext $context,
        private readonly string $title,
        private readonly \DateTimeInterface|int $issueDate,
        private readonly string $csInfo,
    ) {
        parent::__construct($context);
    }

    protected static function cardType(): CardTypeEnum
    {
        return CardTypeEnum::DIGITAL_KEY;
    }

    protected static function allowedSubTypes(): array
    {
        return [CardSubTypeEnum::DOORS, CardSubTypeEnum::HOTELS, CardSubTypeEnum::CARS, CardSubTypeEnum::OTHERS];
    }

    public function withKeyId(?string $keyId): static
    {
        $this->keyId = $keyId;

        return $this;
    }

    /**
     * Key status, e.g. LOCKED.
     */
    public function withKeyStatus(?string $keyStatus): static
    {
        $this->keyStatus = $keyStatus;

        return $this;
    }

    public function withHolderName(?string $holderName): static
    {
        $this->holderName = $holderName;

        return $this;
    }

    public function withProvision(?SamsungProvision $provision): static
    {
        $this->provision = $provision;

        return $this;
    }

    public function withExpiry(\DateTimeInterface|int|null $expiry): static
    {
        $this->expiry = self::millis($expiry);

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $appLink = $this->samsungAppLink();

        return $this->buildSamsungOnly(new DigitalKeyAttributes(
            title: $this->title,
            issueDate: (int) self::millis($this->issueDate),
            providerName: $this->resolvedSamsungProviderName(),
            csInfo: $this->csInfo,
            holderName: $this->holderName,
            keyId: $this->keyId,
            keyStatus: $this->keyStatus,
            expiry: $this->expiry,
            noticeDesc: $this->resolvedSamsungNotice(),
            appLinkLogo: $appLink['appLinkLogo'],
            appLinkName: $appLink['appLinkName'],
            appLinkData: $appLink['appLinkData'],
            logoImage: $this->resolvedSamsungLogo(),
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            barcode: $this->resolvedSamsungBarcode(),
            provision: $this->provision,
        ));
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['title', 'issueDate', 'providerName', 'csInfo']);
    }
}
