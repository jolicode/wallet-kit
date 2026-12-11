<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Flight;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightObject;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Apple\Model\DateStyleEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\Seat;
use Jolicode\WalletKit\Pass\Apple\Model\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class FlightWalletBuilder extends AbstractWalletBuilder
{
    /** Google flight times are local airport times, without offset. */
    private const string LOCAL_DATE_TIME_FORMAT = 'Y-m-d\\TH:i:s';

    private ?BoardingAndSeatingInfo $boardingAndSeatingInfo = null;

    private ?string $localScheduledDepartureDateTime = null;

    private ?\DateTimeImmutable $scheduledDeparture = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $passengerName,
        private readonly ReservationInfo $reservationInfo,
        private readonly FlightHeader $flightHeader,
        private readonly AirportInfo $origin,
        private readonly AirportInfo $destination,
    ) {
        parent::__construct($context);
    }

    public function withBoardingAndSeatingInfo(?BoardingAndSeatingInfo $info): self
    {
        $this->boardingAndSeatingInfo = $info;

        return $this;
    }

    /**
     * Scheduled departure in the origin airport's local time (Google requires it without offset).
     * Defaults to the start of the Google validity window when not set.
     *
     * Apple dates (departure field, relevant date, semantic tags) keep the offset, so pass a date in the
     * origin airport's time zone (e.g. new \DateTimeImmutable('2026-06-01 10:30', new \DateTimeZone('Europe/Paris')));
     * a named time zone also fills the departureLocationTimeZone semantic tag.
     */
    public function withLocalScheduledDepartureDateTime(?\DateTimeInterface $departure): self
    {
        $this->localScheduledDepartureDateTime = $departure?->format(self::LOCAL_DATE_TIME_FORMAT);
        $this->scheduledDeparture = null !== $departure ? \DateTimeImmutable::createFromInterface($departure) : null;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $applePass = $this->context->hasApple()
            ? $this->createApplePass(
                PassTypeEnum::BOARDING_PASS,
                $this->applePassStructure(),
                $this->appleSemantics(),
                null !== $this->scheduledDeparture ? [RelevantDate::at($this->scheduledDeparture->format(\DateTimeInterface::ATOM))] : [],
            )
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;
            $flightClass = new FlightClass(
                id: $g->classId,
                issuerName: $this->context->googleIssuerName(),
                reviewStatus: $this->resolvedGoogleReviewStatus(),
                origin: $this->origin,
                destination: $this->destination,
                flightHeader: $this->flightHeader,
                localScheduledDepartureDateTime: $this->resolvedLocalScheduledDepartureDateTime(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
            );

            $flightObject = new FlightObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                passengerName: $this->passengerName,
                reservationInfo: $this->reservationInfo,
                boardingAndSeatingInfo: $this->boardingAndSeatingInfo,
                barcode: $this->primaryGoogleBarcode(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::FLIGHT, $flightClass, $flightObject));
        }

        $samsungCard = null;
        if ($this->context->hasSamsung()) {
            $s = $this->samsungContext();
            $seating = $this->boardingAndSeatingInfo;
            $attributes = new BoardingPassAttributes(
                title: 'Flight ' . ($this->flightHeader->flightNumber ?? ''),
                providerName: $this->resolvedSamsungProviderName(),
                bgColor: $this->resolvedBackgroundColor() ?? Color::fromHex('#000000'),
                appLinkLogo: $s->appLinkLogo ?? '',
                appLinkName: $s->appLinkName ?? '',
                appLinkData: $s->appLinkData ?? '',
                providerLogo: $this->resolvedSamsungLogo(),
                user: $this->passengerName,
                vehicleNumber: $this->flightHeader->flightNumber,
                seatClass: $seating?->seatClass,
                seatNumber: $seating?->seatNumber,
                reservationNumber: $this->reservationInfo->confirmationCode,
                departName: self::airportName($this->origin),
                departCode: $this->origin->airportIataCode,
                departTerminal: $this->origin->terminal,
                arriveName: self::airportName($this->destination),
                arriveCode: $this->destination->airportIataCode,
                arriveTerminal: $this->destination->terminal,
                departGate: $this->origin->gate,
                boardingGroup: $seating?->boardingGroup,
                boardingSeqNo: $seating?->sequenceNumber,
                barcode: $this->primarySamsungBarcode(),
                noticeDesc: $this->resolvedSamsungNotice(),
                arriveGate: $this->destination->gate,
                fontColor: $this->resolvedSamsungFontColor(),
            );
            $samsungCard = $this->createSamsungCard(CardTypeEnum::BOARDING_PASS, CardSubTypeEnum::AIRLINES, $attributes);
        }

        return new BuiltWalletPass($applePass, $googlePair, $samsungCard);
    }

    protected function validateGooglePair(GoogleWalletPair $pair): void
    {
        \assert($pair->issuerClass instanceof FlightClass);
        self::requireGoogleField(
            $pair->issuerClass->localScheduledDepartureDateTime,
            'FlightClass',
            'localScheduledDepartureDateTime',
            'Call withLocalScheduledDepartureDateTime() or set a validity window start.',
        );
    }

    private function resolvedLocalScheduledDepartureDateTime(): ?string
    {
        if (null !== $this->localScheduledDepartureDateTime) {
            return $this->localScheduledDepartureDateTime;
        }

        $start = $this->common->validTimeInterval?->start?->date;
        if (null === $start || '' === $start) {
            return null;
        }

        // Keep the wall-clock time as given and drop the offset: Google expects local airport time.
        return (new \DateTimeImmutable($start))->format(self::LOCAL_DATE_TIME_FORMAT);
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        // user, vehicleNumber, seatClass, depart*/arrive* are "conditional" (required for airlines) in the Card Specifications.
        self::requireSamsungFields($attributes, ['providerName', 'title', 'providerLogo', 'seatNumber', 'reservationNumber', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }

    private function applePassStructure(): PassStructure
    {
        $headerFields = [];
        $flightNumber = $this->flightHeader->flightNumber;
        if (null !== $flightNumber && '' !== $flightNumber) {
            $headerFields[] = new Field(key: 'flight', value: $flightNumber, label: 'Flight');
        }
        if (null !== $this->scheduledDeparture) {
            $headerFields[] = new Field(
                key: 'depart',
                value: $this->scheduledDeparture->format(\DateTimeInterface::ATOM),
                label: 'Departs',
                dateStyle: DateStyleEnum::NONE,
                timeStyle: DateStyleEnum::SHORT,
                // Show the origin airport's local time, not the device's.
                ignoresTimeZone: true,
            );
        }

        // A field with an empty value is invalid: skip the airport when neither its code nor its name is known.
        $primaryFields = [];
        foreach (['origin' => [$this->origin, 'From'], 'destination' => [$this->destination, 'To']] as $key => [$airport, $label]) {
            $value = $airport->airportIataCode ?? self::airportName($airport);
            if (null !== $value && '' !== $value) {
                $primaryFields[] = new Field(key: $key, value: $value, label: $label);
            }
        }

        $seating = $this->boardingAndSeatingInfo;
        $auxiliaryFields = [];
        foreach ([
            'gate' => [$this->origin->gate, 'Gate'],
            'group' => [$seating?->boardingGroup, 'Group'],
            'seat' => [$seating?->seatNumber, 'Seat'],
            'class' => [$seating?->seatClass, 'Class'],
        ] as $key => [$value, $label]) {
            if (null !== $value && '' !== $value) {
                $auxiliaryFields[] = new Field(key: $key, value: $value, label: $label);
            }
        }

        return new PassStructure(
            headerFields: $headerFields,
            primaryFields: $primaryFields,
            secondaryFields: [
                new Field(key: 'passenger', value: $this->passengerName, label: 'Passenger'),
            ],
            auxiliaryFields: $auxiliaryFields,
            transitType: TransitTypeEnum::AIR,
        );
    }

    private function appleSemantics(): SemanticTags
    {
        $seating = $this->boardingAndSeatingInfo;
        $airlineCode = self::nonEmpty($this->flightHeader->carrier?->carrierIataCode);
        $flightNumber = self::nonEmpty($this->flightHeader->flightNumber);

        $seatNumber = self::nonEmpty($seating?->seatNumber);
        $seatClass = self::nonEmpty($seating?->seatClass);

        $departureTimeZone = null;
        if (null !== $this->scheduledDeparture && false !== $this->scheduledDeparture->getTimezone()->getLocation()) {
            $departureTimeZone = $this->scheduledDeparture->getTimezone()->getName();
        }

        return new SemanticTags(
            seats: null !== $seatNumber || null !== $seatClass ? [new Seat(seatNumber: $seatNumber, seatType: $seatClass)] : null,
            airlineCode: $airlineCode,
            flightNumber: null !== $flightNumber && ctype_digit($flightNumber) ? (int) $flightNumber : null,
            departureAirportCode: self::nonEmpty($this->origin->airportIataCode),
            departureAirportName: self::nonEmpty($this->origin->airportNameOverride?->defaultValue?->value),
            departureLocationTimeZone: $departureTimeZone,
            departureGate: self::nonEmpty($this->origin->gate),
            departureTerminal: self::nonEmpty($this->origin->terminal),
            destinationAirportCode: self::nonEmpty($this->destination->airportIataCode),
            destinationAirportName: self::nonEmpty($this->destination->airportNameOverride?->defaultValue?->value),
            destinationGate: self::nonEmpty($this->destination->gate),
            destinationTerminal: self::nonEmpty($this->destination->terminal),
            originalDepartureDate: $this->scheduledDeparture?->format(\DateTimeInterface::ATOM),
            boardingGroup: self::nonEmpty($seating?->boardingGroup),
            boardingSequenceNumber: self::nonEmpty($seating?->sequenceNumber),
            confirmationNumber: self::nonEmpty($this->reservationInfo->confirmationCode),
            flightCode: null !== $airlineCode && null !== $flightNumber ? $airlineCode . $flightNumber : null,
        );
    }

    private static function airportName(AirportInfo $airport): ?string
    {
        return $airport->airportNameOverride->defaultValue->value ?? $airport->airportIataCode;
    }
}
