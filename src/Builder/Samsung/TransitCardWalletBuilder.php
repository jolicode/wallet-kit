<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\PtSubFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SerialTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\TransitCard\TransitCardAttributes;

/**
 * Samsung Wallet transit card ("transitcard"), with optional trip counters,
 * balance and a TOTP barcode generated on the device.
 * Requires appLinkLogo / appLinkName / appLinkData in the Samsung context.
 */
final class TransitCardWalletBuilder extends AbstractSamsungOnlyWalletBuilder
{
    private ?string $totalTrips = null;

    private ?string $remainingTrips = null;

    private ?string $balance = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $title,
    ) {
        parent::__construct($context);
    }

    protected static function cardType(): CardTypeEnum
    {
        return CardTypeEnum::TRANSIT_CARD;
    }

    protected static function allowedSubTypes(): array
    {
        return [CardSubTypeEnum::OTHERS];
    }

    public function withTrips(int|string|null $totalTrips, int|string|null $remainingTrips = null): static
    {
        $this->totalTrips = null !== $totalTrips ? (string) $totalTrips : null;
        $this->remainingTrips = null !== $remainingTrips ? (string) $remainingTrips : null;

        return $this;
    }

    /**
     * Balance, displayed as supplied (e.g. "$ 1,000").
     */
    public function withBalance(?string $balance): static
    {
        $this->balance = $balance;

        return $this;
    }

    /**
     * QR code the device regenerates with TOTP. The secret is credential material:
     * never log it.
     *
     * @param string      $secretKeyEncoding encoding of $secretKey, e.g. BASE32
     * @param string|null $algorithm         TOTP algorithm; Samsung defaults to TOTP_SHA1
     * @param int|null    $digits            Samsung defaults to 6
     * @param int|null    $periodMillis      time step; Samsung defaults to 30000
     */
    public function withTotpBarcode(
        #[\SensitiveParameter]
        string $secretKey,
        string $secretKeyEncoding = 'BASE32',
        ?string $algorithm = null,
        ?int $digits = null,
        ?int $periodMillis = null,
    ): static {
        return $this->withSamsungBarcode(new SamsungBarcode(
            serialType: SerialTypeEnum::QRCODE,
            ptFormat: PtFormatEnum::QRCODE,
            ptSubFormat: PtSubFormatEnum::QR_CODE,
            generationType: 'TOTP',
            secretKeyEncoding: $secretKeyEncoding,
            secretKey: $secretKey,
            totpAlgorithm: $algorithm,
            totpDigits: $digits,
            totpPeriodMillis: $periodMillis,
        ));
    }

    public function build(): BuiltWalletPass
    {
        $appLink = $this->samsungAppLink();

        return $this->buildSamsungOnly(new TransitCardAttributes(
            title: $this->title,
            providerName: $this->resolvedSamsungProviderName(),
            appLinkLogo: $appLink['appLinkLogo'] ?? '',
            appLinkName: $appLink['appLinkName'] ?? '',
            appLinkData: $appLink['appLinkData'] ?? '',
            logoImage: $this->resolvedSamsungLogo(),
            totalTrips: $this->totalTrips,
            remainingTrips: $this->remainingTrips,
            noticeDesc: $this->resolvedSamsungNotice(),
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            barcode: $this->resolvedSamsungBarcode(),
            balance: $this->balance,
        ));
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['title', 'providerName', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }
}
