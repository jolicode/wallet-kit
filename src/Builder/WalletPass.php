<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Builder\EventTicket\EventTicketWalletBuilder;
use Jolicode\WalletKit\Builder\Flight\FlightWalletBuilder;
use Jolicode\WalletKit\Builder\Generic\GenericWalletBuilder;
use Jolicode\WalletKit\Builder\GiftCard\GiftCardWalletBuilder;
use Jolicode\WalletKit\Builder\Loyalty\LoyaltyWalletBuilder;
use Jolicode\WalletKit\Builder\Offer\OfferWalletBuilder;
use Jolicode\WalletKit\Builder\Samsung\ClipWalletBuilder;
use Jolicode\WalletKit\Builder\Samsung\DigitalKeyWalletBuilder;
use Jolicode\WalletKit\Builder\Samsung\IdCardWalletBuilder;
use Jolicode\WalletKit\Builder\Samsung\PayAsYouGoWalletBuilder;
use Jolicode\WalletKit\Builder\Samsung\ReservationWalletBuilder;
use Jolicode\WalletKit\Builder\Samsung\TransitCardWalletBuilder;
use Jolicode\WalletKit\Builder\Transit\TransitWalletBuilder;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;

/**
 * Entry point for fluent wallet builders: cross-platform verticals, and the
 * Samsung-only card types (samsung*()).
 */
final class WalletPass
{
    public static function generic(WalletPlatformContext $context): GenericWalletBuilder
    {
        return new GenericWalletBuilder($context);
    }

    public static function offer(
        WalletPlatformContext $context,
        string $title,
        string $provider,
        RedemptionChannelEnum $redemptionChannel,
    ): OfferWalletBuilder {
        return new OfferWalletBuilder($context, $title, $provider, $redemptionChannel);
    }

    public static function loyalty(WalletPlatformContext $context, ?string $programName = null): LoyaltyWalletBuilder
    {
        return new LoyaltyWalletBuilder($context, $programName);
    }

    public static function eventTicket(WalletPlatformContext $context, string $eventName): EventTicketWalletBuilder
    {
        return new EventTicketWalletBuilder($context, $eventName);
    }

    public static function flight(
        WalletPlatformContext $context,
        string $passengerName,
        ReservationInfo $reservationInfo,
        FlightHeader $flightHeader,
        AirportInfo $origin,
        AirportInfo $destination,
    ): FlightWalletBuilder {
        return new FlightWalletBuilder($context, $passengerName, $reservationInfo, $flightHeader, $origin, $destination);
    }

    public static function transit(
        WalletPlatformContext $context,
        TransitTypeEnum $transitType,
        TripTypeEnum $tripType,
    ): TransitWalletBuilder {
        return new TransitWalletBuilder($context, $transitType, $tripType);
    }

    public static function giftCard(WalletPlatformContext $context, string $cardNumber): GiftCardWalletBuilder
    {
        return new GiftCardWalletBuilder($context, $cardNumber);
    }

    /**
     * Samsung-only ID card ("idcard"). Requires a Samsung context.
     *
     * @param string $csInfo provider customer service information, as an escaped JSON string
     */
    public static function samsungIdCard(
        WalletPlatformContext $context,
        string $title,
        string $holderName,
        string $identifier,
        \DateTimeInterface|int $issueDate,
        string $csInfo,
    ): IdCardWalletBuilder {
        return new IdCardWalletBuilder($context, $title, $holderName, $identifier, $issueDate, $csInfo);
    }

    /**
     * Samsung-only pay-as-you-go card ("payasyougo"). Requires a Samsung context.
     */
    public static function samsungPayAsYouGo(WalletPlatformContext $context, string $title, SamsungBarcode $barcode): PayAsYouGoWalletBuilder
    {
        return new PayAsYouGoWalletBuilder($context, $title, $barcode);
    }

    /**
     * Samsung-only digital key ("digitalkey"). Requires a Samsung context.
     *
     * @param string $csInfo provider customer service information, as an escaped JSON string
     */
    public static function samsungDigitalKey(WalletPlatformContext $context, string $title, \DateTimeInterface|int $issueDate, string $csInfo): DigitalKeyWalletBuilder
    {
        return new DigitalKeyWalletBuilder($context, $title, $issueDate, $csInfo);
    }

    /**
     * Samsung-only reservation ("reservation"). Requires a Samsung context.
     */
    public static function samsungReservation(
        WalletPlatformContext $context,
        string $title,
        string $reservationNumber,
        string $fullName,
        string $firstName,
        string $lastName,
        string $phoneNumber,
        string $mainImg,
    ): ReservationWalletBuilder {
        return new ReservationWalletBuilder($context, $title, $reservationNumber, $fullName, $firstName, $lastName, $phoneNumber, $mainImg);
    }

    /**
     * Samsung-only transit card ("transitcard"). Requires a Samsung context.
     */
    public static function samsungTransitCard(WalletPlatformContext $context, string $title): TransitCardWalletBuilder
    {
        return new TransitCardWalletBuilder($context, $title);
    }

    /**
     * Samsung-only clip ("clip"). Requires a Samsung context.
     *
     * @param string $zoneId IANA time zone of the start date, e.g. "Europe/Paris"
     */
    public static function samsungClip(WalletPlatformContext $context, string $title, string $mainImg, \DateTimeInterface|int $startDate, string $zoneId): ClipWalletBuilder
    {
        return new ClipWalletBuilder($context, $title, $mainImg, $startDate, $zoneId);
    }
}
