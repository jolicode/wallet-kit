<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\Clip\ClipAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

/**
 * Samsung Wallet clip ("clip"): a trip or business trip summary.
 * Requires appLinkLogo / appLinkName / appLinkData in the Samsung context and a notice.
 * "endDate.zoneId" defaults to the start date time zone.
 */
final class ClipWalletBuilder extends AbstractSamsungOnlyWalletBuilder
{
    private ?int $endDate = null;

    private ?string $endDateZoneId = null;

    private ?string $country = null;

    private ?string $city = null;

    /**
     * @param string $zoneId IANA time zone of the start date, e.g. "Europe/Paris"
     */
    public function __construct(
        WalletPlatformContext $context,
        private readonly string $title,
        private readonly string $mainImg,
        private readonly \DateTimeInterface|int $startDate,
        private readonly string $zoneId,
    ) {
        parent::__construct($context);
    }

    protected static function cardType(): CardTypeEnum
    {
        return CardTypeEnum::CLIP;
    }

    protected static function allowedSubTypes(): array
    {
        return [CardSubTypeEnum::BUSINESS_TRIPS, CardSubTypeEnum::TRIPS, CardSubTypeEnum::OTHERS];
    }

    /**
     * @param string $zoneId IANA time zone of the end date (Samsung requires it with an end date)
     */
    public function withEndDate(\DateTimeInterface|int $endDate, string $zoneId): static
    {
        $this->endDate = self::millis($endDate);
        $this->endDateZoneId = $zoneId;

        return $this;
    }

    public function withDestination(?string $country, ?string $city = null): static
    {
        $this->country = $country;
        $this->city = $city;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $appLink = $this->samsungAppLink();

        return $this->buildSamsungOnly(new ClipAttributes(
            title: $this->title,
            appLinkLogo: $appLink['appLinkLogo'] ?? '',
            appLinkName: $appLink['appLinkName'] ?? '',
            appLinkData: $appLink['appLinkData'] ?? '',
            mainImg: $this->mainImg,
            providerName: $this->resolvedSamsungProviderName(),
            startDate: (int) self::millis($this->startDate),
            startDateZoneId: $this->zoneId,
            noticeDesc: $this->resolvedSamsungNotice() ?? '',
            logoImage: $this->resolvedSamsungLogo(),
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            endDate: $this->endDate,
            // Samsung marks "endDate.zoneId" as required, even without an end date.
            endDateZoneId: $this->endDateZoneId ?? $this->zoneId,
            country: $this->country,
            city: $this->city,
        ));
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['title', 'appLinkLogo', 'appLinkName', 'appLinkData', 'mainImg', 'providerName', 'startDate', 'startDateZoneId', 'endDateZoneId', 'noticeDesc']);
    }
}
