<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\Reservation\ReservationAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;

/**
 * Samsung Wallet reservation ("reservation"): rental cars, restaurants,
 * accommodations, e-tickets, taxis, activities.
 * Requires appLinkLogo / appLinkName / appLinkData in the Samsung context; the
 * provider name is required for rental cars and accommodations.
 */
final class ReservationWalletBuilder extends AbstractSamsungOnlyWalletBuilder
{
    private ?int $startDate = null;

    private ?SamsungDateDetails $startDateDetails = null;

    private ?int $endDate = null;

    private ?SamsungDateDetails $endDateDetails = null;

    private ?SamsungDateDetails $arrival = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $title,
        private readonly string $reservationNumber,
        private readonly string $fullName,
        private readonly string $firstName,
        private readonly string $lastName,
        private readonly string $phoneNumber,
        private readonly string $mainImg,
    ) {
        parent::__construct($context);
    }

    protected static function cardType(): CardTypeEnum
    {
        return CardTypeEnum::RESERVATION;
    }

    protected static function allowedSubTypes(): array
    {
        return [
            CardSubTypeEnum::RENTAL_CARS,
            CardSubTypeEnum::RESTAURANTS,
            CardSubTypeEnum::ACCOMMODATIONS,
            CardSubTypeEnum::E_TICKETS,
            CardSubTypeEnum::TAXIS,
            CardSubTypeEnum::ACTIVITIES,
            CardSubTypeEnum::OTHERS,
        ];
    }

    /**
     * Start date, with its zone / literal value / address ("startDate.*").
     */
    public function withStartDateDetails(\DateTimeInterface|int|null $startDate, ?SamsungDateDetails $details = null): static
    {
        $this->startDate = self::millis($startDate);
        $this->startDateDetails = $details;

        return $this;
    }

    /**
     * End date, with its zone / literal value / address ("endDate.*").
     */
    public function withEndDateDetails(\DateTimeInterface|int|null $endDate, ?SamsungDateDetails $details = null): static
    {
        $this->endDate = self::millis($endDate);
        $this->endDateDetails = $details;

        return $this;
    }

    /**
     * Arrival ("arrival.time", "arrival.zoneId", "arrival.literalValue", "arrival.address").
     */
    public function withArrival(?SamsungDateDetails $arrival): static
    {
        $this->arrival = $arrival;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $appLink = $this->samsungAppLink();
        $providerName = $this->resolvedSamsungProviderName();

        return $this->buildSamsungOnly(new ReservationAttributes(
            title: $this->title,
            appLinkLogo: $appLink['appLinkLogo'] ?? '',
            appLinkName: $appLink['appLinkName'] ?? '',
            appLinkData: $appLink['appLinkData'] ?? '',
            mainImg: $this->mainImg,
            reservationNumber: $this->reservationNumber,
            fullName: $this->fullName,
            firstName: $this->firstName,
            lastName: $this->lastName,
            phoneNumber: $this->phoneNumber,
            logoImage: $this->resolvedSamsungLogo(),
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            providerName: '' !== $providerName ? $providerName : null,
            startDate: $this->startDate,
            endDate: $this->endDate,
            noticeDesc: $this->resolvedSamsungNotice(),
            barcode: $this->resolvedSamsungBarcode(),
            startDateDetails: $this->startDateDetails,
            endDateDetails: $this->endDateDetails,
            arrival: $this->arrival,
        ));
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        $required = ['title', 'appLinkLogo', 'appLinkName', 'appLinkData', 'mainImg', 'reservationNumber', 'fullName', 'firstName', 'lastName', 'phoneNumber'];

        if (\in_array($this->subType(), [CardSubTypeEnum::RENTAL_CARS, CardSubTypeEnum::ACCOMMODATIONS], true)) {
            $required[] = 'providerName';
        }

        self::requireSamsungFields($attributes, $required);
    }
}
